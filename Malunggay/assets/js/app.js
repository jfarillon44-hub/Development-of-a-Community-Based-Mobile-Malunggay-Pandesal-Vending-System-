/**
 * Community-Based Mobile Malunggay Pandesal Vending System
 * Frontend Interactive Controller (GPS Map, Cart/Orders, Audio Announcements)
 */

(function () {
    'use strict';

    const appBase = (document.querySelector('meta[name="app-base"]')?.content || '').replace(/\/$/, '');
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';

    function appUrl(path) {
        return appBase + '/' + String(path || '').replace(/^\/+/, '');
    }

    function escapeHtml(str) {
        const div = document.createElement('div');
        div.textContent = str == null ? '' : String(str);
        return div.innerHTML;
    }

    function formatPeso(val) {
        return '₱' + Number(val || 0).toFixed(2);
    }

    function showToast(message, variant = 'success') {
        const container = document.getElementById('toastContainer');
        if (!container) return;
        const el = document.createElement('div');
        el.className = 'toast' + (variant === 'error' ? ' toast-error' : variant === 'amber' ? ' toast-amber' : '');
        el.textContent = message;
        container.appendChild(el);
        setTimeout(() => el.remove(), 4200);
    }

    async function apiFetch(path, options = {}) {
        const opts = Object.assign({ headers: {} }, options);
        if (!(opts.body instanceof FormData)) {
            opts.headers['Content-Type'] = 'application/json';
        }
        opts.headers['X-CSRF-Token'] = csrfToken;

        const res = await fetch(appUrl(path), opts);
        const data = await res.json();
        if (!res.ok || data.success === false) {
            throw new Error(data.message || 'Request failed');
        }
        return data;
    }

    // Mobile Nav Toggle
    const navToggle = document.getElementById('navToggle');
    const mainNav = document.getElementById('mainNav');
    if (navToggle && mainNav) {
        navToggle.addEventListener('click', () => mainNav.classList.toggle('open'));
    }

    // Login Demo Fill Buttons
    document.querySelectorAll('.demo-fill-btn').forEach((btn) => {
        btn.addEventListener('click', () => {
            const emailEl = document.getElementById('email');
            const passEl = document.getElementById('password');
            if (emailEl && passEl) {
                emailEl.value = btn.dataset.email || '';
                passEl.value = btn.dataset.pass || '';
                showToast('Demo credentials filled. Click Sign In.');
            }
        });
    });

    // =========================================================================
    // Audio Announcement & Chime Engine
    // =========================================================================
    const AudioEngine = {
        enabled: false,
        audioCtx: null,
        lastAnnId: 0,

        unlock() {
            this.enabled = true;
            try {
                const Ctx = window.AudioContext || window.webkitAudioContext;
                if (Ctx && !this.audioCtx) {
                    this.audioCtx = new Ctx();
                }
                if (this.audioCtx && this.audioCtx.state === 'suspended') {
                    this.audioCtx.resume();
                }
            } catch (_) {}
            this.playChime();
            this.speak('Audio announcements enabled. Init nga Pandesal, Duol sa Imong Panimalay!');
            const btn = document.getElementById('enableAudioBtn');
            if (btn) {
                btn.textContent = '🔊 Audio Alerts Active';
                btn.classList.remove('btn-accent');
                btn.classList.add('btn-primary');
            }
            showToast('Live audio announcements are now active!');
        },

        playChime() {
            try {
                const Ctx = window.AudioContext || window.webkitAudioContext;
                if (!Ctx) return;
                if (!this.audioCtx) this.audioCtx = new Ctx();
                const ctx = this.audioCtx;
                if (ctx.state === 'suspended') ctx.resume();

                const notes = [523.25, 659.25, 783.99];
                notes.forEach((freq, idx) => {
                    const osc = ctx.createOscillator();
                    const gain = ctx.createGain();
                    osc.type = 'sine';
                    osc.frequency.value = freq;
                    const t0 = ctx.currentTime + idx * 0.12;
                    gain.gain.setValueAtTime(0.14, t0);
                    gain.gain.exponentialRampToValueAtTime(0.001, t0 + 0.3);
                    osc.connect(gain);
                    gain.connect(ctx.destination);
                    osc.start(t0);
                    osc.stop(t0 + 0.32);
                });
            } catch (_) {}
        },

        speak(text, audioUrl = '') {
            if (audioUrl) {
                const audio = new Audio(audioUrl);
                audio.play().catch(() => {
                    this.speakTts(text);
                });
                return;
            }
            this.speakTts(text);
        },

        speakTts(text) {
            if (!('speechSynthesis' in window) || !text) return;
            try {
                window.speechSynthesis.cancel();
                const utter = new SpeechSynthesisUtterance(text);
                utter.rate = 0.98;
                utter.pitch = 1.05;
                window.speechSynthesis.speak(utter);
            } catch (_) {}
        }
    };

    document.getElementById('enableAudioBtn')?.addEventListener('click', () => AudioEngine.unlock());
    document.getElementById('testAudioBtn')?.addEventListener('click', () => {
        AudioEngine.playChime();
        AudioEngine.speak('Test announcement: Fresh Malunggay Pandesal is now in your barangay!');
    });

    document.addEventListener('click', (ev) => {
        const btn = ev.target.closest('.play-ann-btn');
        if (!btn) return;
        AudioEngine.playChime();
        AudioEngine.speak(btn.dataset.text || '', btn.dataset.audioUrl || '');
    });

    // =========================================================================
    // GPS & Map Controller (Leaflet + Graceful Offline Canvas Fallback)
    // =========================================================================
    function haversineMeters(lat1, lon1, lat2, lon2) {
        const R = 6371000;
        const toRad = (deg) => (deg * Math.PI) / 180;
        const dLat = toRad(lat2 - lat1);
        const dLon = toRad(lon2 - lon1);
        const a = Math.sin(dLat / 2) ** 2 +
            Math.cos(toRad(lat1)) * Math.cos(toRad(lat2)) * Math.sin(dLon / 2) ** 2;
        return R * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
    }

    function createMapController(containerId, options = {}) {
        const el = document.getElementById(containerId);
        if (!el) return null;

        let map = null;
        let marker = null;
        let polyline = null;
        let customerMarker = null;
        let latestCoords = null;
        const useLeaflet = typeof window.L !== 'undefined';

        if (useLeaflet) {
            map = window.L.map(el).setView([8.0419, 126.0634], 16);
            window.L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                maxZoom: 19,
                attribution: '&copy; OpenStreetMap'
            }).addTo(map);

            if (options.onMapClick) {
                map.on('click', (e) => options.onMapClick(e.latlng.lat, e.latlng.lng));
            }
        } else {
            el.innerHTML = '<canvas style="width:100%;height:100%;display:block;"></canvas>';
            if (options.onMapClick) {
                el.addEventListener('click', () => {
                    showToast('Map offline preview mode: use Stop Presets or Latitude/Longitude fields.', 'amber');
                });
            }
        }

        function drawFallback(trail, latest) {
            const canvas = el.querySelector('canvas');
            if (!canvas) return;
            canvas.width = el.clientWidth || 400;
            canvas.height = el.clientHeight || 240;
            const ctx = canvas.getContext('2d');
            ctx.fillStyle = '#ECFDF5';
            ctx.fillRect(0, 0, canvas.width, canvas.height);

            // Grid lines
            ctx.strokeStyle = '#D1FAE5';
            ctx.lineWidth = 1;
            for (let x = 0; x < canvas.width; x += 36) {
                ctx.beginPath(); ctx.moveTo(x, 0); ctx.lineTo(x, canvas.height); ctx.stroke();
            }
            for (let y = 0; y < canvas.height; y += 36) {
                ctx.beginPath(); ctx.moveTo(0, y); ctx.lineTo(canvas.width, y); ctx.stroke();
            }

            if (latest) {
                const points = trail.length ? trail : [latest];
                const lats = points.map((p) => Number(p.latitude));
                const lngs = points.map((p) => Number(p.longitude));
                const minLat = Math.min(...lats) - 0.002;
                const maxLat = Math.max(...lats) + 0.002;
                const minLng = Math.min(...lngs) - 0.002;
                const maxLng = Math.max(...lngs) + 0.002;

                const toXY = (lat, lng) => ({
                    x: 30 + ((lng - minLng) / (maxLng - minLng || 0.004)) * (canvas.width - 60),
                    y: canvas.height - 30 - ((lat - minLat) / (maxLat - minLat || 0.004)) * (canvas.height - 60)
                });

                ctx.strokeStyle = '#2D6A4F';
                ctx.lineWidth = 3;
                ctx.beginPath();
                points.forEach((p, idx) => {
                    const pt = toXY(Number(p.latitude), Number(p.longitude));
                    if (idx === 0) ctx.moveTo(pt.x, pt.y);
                    else ctx.lineTo(pt.x, pt.y);
                });
                ctx.stroke();

                const cur = toXY(Number(latest.latitude), Number(latest.longitude));
                ctx.fillStyle = '#D97706';
                ctx.beginPath();
                ctx.arc(cur.x, cur.y, 9, 0, Math.PI * 2);
                ctx.fill();
                ctx.fillStyle = '#1F2937';
                ctx.font = 'bold 12px sans-serif';
                ctx.fillText(latest.location_label || 'Vendor', Math.min(canvas.width - 140, cur.x + 12), cur.y + 4);
            }
        }

        return {
            update(data) {
                const { vendor, latest, trail } = data;
                if (!latest) return;
                const lat = Number(latest.latitude);
                const lng = Number(latest.longitude);
                latestCoords = { lat, lng };

                const labelEl = document.getElementById('vendorLocationLabel');
                const timeEl = document.getElementById('vendorLocationTime');
                const noteEl = document.getElementById('vendorLocationNote');
                const statusBadge = document.getElementById('vendorStatusBadge');

                if (labelEl) labelEl.textContent = latest.location_label || `${lat.toFixed(5)}, ${lng.toFixed(5)}`;
                if (timeEl) timeEl.textContent = `(${latest.time_ago || 'Just now'})`;
                if (noteEl && latest.status_note) noteEl.textContent = `“${latest.status_note}”`;
                if (statusBadge && vendor) {
                    statusBadge.textContent = (vendor.current_status || 'offline').replace('_', ' ').replace(/\b\w/g, (c) => c.toUpperCase());
                }

                if (useLeaflet && map) {
                    const coords = (trail || []).map((p) => [Number(p.latitude), Number(p.longitude)]);
                    if (polyline) map.removeLayer(polyline);
                    if (coords.length > 1) {
                        polyline = window.L.polyline(coords, { color: '#2D6A4F', weight: 4, dashArray: '6,6' }).addTo(map);
                    }
                    const popupHtml = `<strong>${escapeHtml(vendor?.business_name || 'Mobile Vendor')}</strong><br>${escapeHtml(latest.location_label || '')}<br><small>${escapeHtml(latest.time_ago || '')}</small>`;
                    if (!marker) {
                        marker = window.L.marker([lat, lng]).addTo(map).bindPopup(popupHtml).openPopup();
                        map.setView([lat, lng], 16);
                    } else {
                        marker.setLatLng([lat, lng]).setPopupContent(popupHtml);
                    }
                } else {
                    drawFallback(trail || [], latest);
                }
            },

            showCustomerDistance(cLat, cLng) {
                if (!latestCoords) return;
                const dist = haversineMeters(cLat, cLng, latestCoords.lat, latestCoords.lng);
                const formatted = dist < 1000 ? `${Math.round(dist)} meters away` : `${(dist / 1000).toFixed(2)} km away`;
                const distEl = document.getElementById('customerDistanceText');
                if (distEl) {
                    distEl.style.display = 'inline-block';
                    distEl.textContent = `📍 Vendor is approximately ${formatted} from your location`;
                }
                if (useLeaflet && map) {
                    if (customerMarker) map.removeLayer(customerMarker);
                    customerMarker = window.L.circleMarker([cLat, cLng], {
                        radius: 8,
                        color: '#2563EB',
                        fillColor: '#60A5FA',
                        fillOpacity: 0.9
                    }).addTo(map).bindPopup('Your Location');
                }
            }
        };
    }

    // =========================================================================
    // Announcement Polling & Rendering
    // =========================================================================
    async function pollAnnouncements(containerId, speakNew = false) {
        try {
            const data = await apiFetch('api/announcements.php?limit=8');
            const list = data.announcements || [];
            const bannerText = document.getElementById('latestAnnouncementText');
            if (bannerText && list.length > 0) {
                bannerText.textContent = `${list[0].title} — ${list[0].message_text}`;
            }

            if (list.length > 0) {
                const newestId = Number(list[0].id);
                if (AudioEngine.lastAnnId > 0 && newestId > AudioEngine.lastAnnId && speakNew && AudioEngine.enabled) {
                    AudioEngine.playChime();
                    AudioEngine.speak(`${list[0].title}. ${list[0].message_text}`, list[0].audio_url || '');
                    showToast(`🔊 New Announcement: ${list[0].title}`, 'amber');
                }
                AudioEngine.lastAnnId = Math.max(AudioEngine.lastAnnId, newestId);
            }

            const container = document.getElementById(containerId);
            if (!container) return;
            if (list.length === 0) {
                container.innerHTML = '<p class="muted">No announcements yet.</p>';
                return;
            }
            container.innerHTML = list.map((a) => `
                <div class="feed-item">
                    <div class="ann-top">
                        <strong>${escapeHtml(a.title)}</strong>
                        <span class="muted small-label">${escapeHtml(a.time_ago)}</span>
                    </div>
                    <p style="margin:6px 0;">${escapeHtml(a.message_text)}</p>
                    <button type="button" class="btn btn-xs btn-outline play-ann-btn"
                        data-text="${escapeHtml(a.title + '. ' + a.message_text)}"
                        data-audio-url="${escapeHtml(a.audio_url || '')}">
                        ▶ Play Voice
                    </button>
                </div>
            `).join('');
        } catch (_) {}
    }

    // =========================================================================
    // Page-Specific Initializers
    // =========================================================================
    const pageInit = window.PAGE_INIT || {};

    if (pageInit.type === 'public_home') {
        const pubMap = createMapController('publicMap');
        const refreshLoc = () => apiFetch(`api/location.php?vendor_id=${pageInit.vendorId}`).then((d) => pubMap?.update(d)).catch(() => {});
        refreshLoc();
        setInterval(refreshLoc, 6000);
        setInterval(() => pollAnnouncements('publicAnnouncementsList_unused', true), 8000);
    }

    if (pageInit.type === 'admin_dashboard') {
        const admMap = createMapController('adminMap');
        const refreshLoc = () => apiFetch(`api/location.php?vendor_id=${pageInit.vendorId}`).then((d) => admMap?.update(d)).catch(() => {});
        refreshLoc();
        setInterval(refreshLoc, 7000);
    }

    // =========================================================================
    // Customer Portal Logic
    // =========================================================================
    if (pageInit.type === 'customer_dashboard') {
        const custMap = createMapController('customerMap');
        const cart = new Map();

        function renderCart() {
            const box = document.getElementById('cartItemsContainer');
            const totalEl = document.getElementById('cartTotalDisplay');
            if (!box || !totalEl) return;

            if (cart.size === 0) {
                box.innerHTML = '<p class="muted">No items selected yet. Add Malunggay Pandesal from the menu.</p>';
                totalEl.textContent = '₱0.00';
                return;
            }

            let total = 0;
            const rows = [];
            cart.forEach((item) => {
                const sub = item.price * item.quantity;
                total += sub;
                rows.push(`
                    <div class="cart-row">
                        <div>
                            <strong>${escapeHtml(item.name)}</strong>
                            <div class="muted small-label">${formatPeso(item.price)} each</div>
                        </div>
                        <div class="cart-qty-btns">
                            <button type="button" class="btn btn-xs btn-outline cart-dec" data-id="${item.id}">-</button>
                            <strong>${item.quantity}</strong>
                            <button type="button" class="btn btn-xs btn-outline cart-inc" data-id="${item.id}">+</button>
                            <span>${formatPeso(sub)}</span>
                        </div>
                    </div>
                `);
            });
            box.innerHTML = rows.join('');
            totalEl.textContent = formatPeso(total);
        }

        document.getElementById('customerProductGrid')?.addEventListener('click', (ev) => {
            const btn = ev.target.closest('.add-to-cart-btn');
            if (!btn) return;
            const id = Number(btn.dataset.id);
            const max = Number(btn.dataset.max || 99);
            const existing = cart.get(id) || {
                id,
                name: btn.dataset.name,
                price: Number(btn.dataset.price),
                max,
                quantity: 0
            };
            if (existing.quantity >= max) {
                showToast(`Maximum available stock (${max}) reached.`, 'amber');
                return;
            }
            existing.quantity += 1;
            cart.set(id, existing);
            renderCart();
        });

        document.getElementById('cartItemsContainer')?.addEventListener('click', (ev) => {
            const dec = ev.target.closest('.cart-dec');
            const inc = ev.target.closest('.cart-inc');
            if (dec) {
                const id = Number(dec.dataset.id);
                const item = cart.get(id);
                if (!item) return;
                item.quantity -= 1;
                if (item.quantity <= 0) cart.delete(id);
                renderCart();
            } else if (inc) {
                const id = Number(inc.dataset.id);
                const item = cart.get(id);
                if (!item) return;
                if (item.quantity >= item.max) {
                    showToast(`Only ${item.max} available.`, 'amber');
                    return;
                }
                item.quantity += 1;
                renderCart();
            }
        });

        document.getElementById('clearCartBtn')?.addEventListener('click', () => {
            cart.clear();
            renderCart();
        });

        async function refreshMenuStock() {
            try {
                const data = await apiFetch(`api/inventory.php?vendor_id=${pageInit.vendorId}`);
                (data.products || []).forEach((p) => {
                    const box = document.querySelector(`[data-product-id="${p.id}"]`);
                    if (!box) return;
                    const inStock = Number(p.is_available) === 1 && Number(p.available_qty) > 0;
                    const badge = box.querySelector('.stock-badge');
                    const btn = box.querySelector('.add-to-cart-btn');
                    if (badge) {
                        badge.className = 'badge stock-badge ' + (inStock ? 'badge-green' : 'badge-red');
                        badge.textContent = inStock ? `${p.available_qty} left` : 'Out of Stock';
                    }
                    if (btn) {
                        btn.disabled = !inStock;
                        btn.dataset.max = p.available_qty;
                    }
                });
            } catch (_) {}
        }

        async function loadCustomerOrders() {
            const box = document.getElementById('customerOrdersList');
            if (!box) return;
            try {
                const data = await apiFetch('api/orders.php');
                const orders = data.orders || [];
                if (orders.length === 0) {
                    box.innerHTML = '<p class="muted">You have not placed any orders yet.</p>';
                    return;
                }
                const stages = ['pending', 'confirmed', 'preparing', 'ready', 'completed'];
                box.innerHTML = orders.map((o) => {
                    const curIdx = stages.indexOf(o.order_status);
                    const itemsText = (o.items || []).map((it) => `${it.quantity}x ${escapeHtml(it.product_name)}`).join(', ');
                    const stepperHtml = o.order_status === 'cancelled'
                        ? '<div class="alert alert-error" style="margin:8px 0 0;">This order was cancelled.</div>'
                        : `<div class="stepper">${stages.map((st, idx) => {
                            const cls = idx < curIdx ? 'done' : idx === curIdx ? 'current' : '';
                            return `<div class="step-item ${cls}">${st.toUpperCase()}</div>`;
                        }).join('')}</div>`;

                    const cancelBtn = o.order_status === 'pending'
                        ? `<button type="button" class="btn btn-xs btn-danger cancel-cust-order-btn" data-id="${o.id}">Cancel Order</button>`
                        : '';

                    return `
                        <div class="order-card">
                            <div class="order-card-head">
                                <div>
                                    <strong>${escapeHtml(o.order_code)}</strong>
                                    <span class="muted small-label">&bull; ${escapeHtml(o.time_ago)}</span>
                                </div>
                                <div class="inline-control">
                                    <span class="badge badge-blue">${escapeHtml(o.fulfillment_type.toUpperCase())}</span>
                                    <strong>${formatPeso(o.total_amount)}</strong>
                                    ${cancelBtn}
                                </div>
                            </div>
                            <div class="order-items-mini">${itemsText}</div>
                            <div class="small-label muted">Landmark: ${escapeHtml(o.delivery_address)}</div>
                            ${stepperHtml}
                        </div>
                    `;
                }).join('');
            } catch (_) {}
        }

        document.getElementById('customerOrdersList')?.addEventListener('click', async (ev) => {
            const btn = ev.target.closest('.cancel-cust-order-btn');
            if (!btn) return;
            if (!confirm('Cancel this pending order?')) return;
            try {
                await apiFetch('api/orders.php', {
                    method: 'POST',
                    body: JSON.stringify({ action: 'update_status', order_id: Number(btn.dataset.id), order_status: 'cancelled' })
                });
                showToast('Order cancelled.');
                loadCustomerOrders();
                refreshMenuStock();
            } catch (err) {
                showToast(err.message, 'error');
            }
        });

        document.getElementById('placeOrderForm')?.addEventListener('submit', async (ev) => {
            ev.preventDefault();
            if (cart.size === 0) {
                showToast('Please add at least one Malunggay Pandesal item to your cart.', 'error');
                return;
            }
            const form = ev.target;
            const items = Array.from(cart.values()).map((c) => ({ product_id: c.id, quantity: c.quantity }));
            try {
                const res = await apiFetch('api/orders.php', {
                    method: 'POST',
                    body: JSON.stringify({
                        action: 'place',
                        vendor_id: pageInit.vendorId,
                        fulfillment_type: form.fulfillment_type.value,
                        delivery_address: form.delivery_address.value,
                        contact_phone: form.contact_phone.value,
                        notes: form.notes.value,
                        items
                    })
                });
                showToast(res.message);
                cart.clear();
                renderCart();
                form.notes.value = '';
                loadCustomerOrders();
                refreshMenuStock();
            } catch (err) {
                showToast(err.message, 'error');
            }
        });

        async function loadNotifications() {
            try {
                const data = await apiFetch('api/notifications.php');
                const badge = document.getElementById('notifUnreadBadge');
                const box = document.getElementById('customerNotificationsList');
                if (badge) badge.textContent = String(data.unread_count || 0);
                if (!box) return;
                const list = data.notifications || [];
                if (list.length === 0) {
                    box.innerHTML = '<p class="muted">No notifications yet.</p>';
                    return;
                }
                box.innerHTML = list.map((n) => `
                    <div class="feed-item ${Number(n.is_read) === 0 ? 'unread' : ''}">
                        <div class="ann-top">
                            <strong>${escapeHtml(n.title)}</strong>
                            <span class="muted small-label">${escapeHtml(n.time_ago)}</span>
                        </div>
                        <div class="small-text">${escapeHtml(n.message)}</div>
                    </div>
                `).join('');
            } catch (_) {}
        }

        document.getElementById('markNotifsReadBtn')?.addEventListener('click', async () => {
            try {
                await apiFetch('api/notifications.php', { method: 'POST', body: JSON.stringify({}) });
                loadNotifications();
            } catch (_) {}
        });

        document.getElementById('locateCustomerBtn')?.addEventListener('click', () => {
            if (!navigator.geolocation) {
                showToast('Geolocation is not supported by your browser.', 'error');
                return;
            }
            navigator.geolocation.getCurrentPosition(
                (pos) => custMap?.showCustomerDistance(pos.coords.latitude, pos.coords.longitude),
                () => showToast('Unable to get your location. Please allow location permission.', 'amber')
            );
        });

        document.getElementById('refreshMenuBtn')?.addEventListener('click', refreshMenuStock);
        document.getElementById('refreshOrdersBtn')?.addEventListener('click', loadCustomerOrders);

        const refreshLoc = () => apiFetch(`api/location.php?vendor_id=${pageInit.vendorId}`).then((d) => custMap?.update(d)).catch(() => {});
        refreshLoc();
        loadCustomerOrders();
        loadNotifications();
        pollAnnouncements('customerAnnouncementsList', true);

        setInterval(refreshLoc, 5000);
        setInterval(loadCustomerOrders, 6000);
        setInterval(loadNotifications, 7000);
        setInterval(() => pollAnnouncements('customerAnnouncementsList', true), 6000);
    }

    // =========================================================================
    // Vendor Console Logic
    // =========================================================================
    if (pageInit.type === 'vendor_dashboard') {
        let vendorOrderFilter = 'active';
        let knownOrderIds = new Set();
        let vendorChimeEnabled = false;
        let gpsWatchId = null;
        let recordedBlob = null;
        let mediaRecorder = null;

        const vendorMap = createMapController('vendorMap', {
            onMapClick(lat, lng) {
                document.getElementById('gpsLat').value = lat.toFixed(6);
                document.getElementById('gpsLng').value = lng.toFixed(6);
                showToast('Map coordinates selected. Click "Update Vendor Position" to publish.');
            }
        });

        const refreshLoc = () => apiFetch(`api/location.php?vendor_id=${pageInit.vendorId}`).then((d) => {
            vendorMap?.update(d);
            const badge = document.getElementById('gpsSharingBadge');
            if (badge && d.vendor) {
                const sharing = Number(d.vendor.is_sharing_location) === 1;
                badge.className = 'badge ' + (sharing ? 'badge-green' : 'badge-gray');
                badge.textContent = sharing ? 'Sharing On' : 'Sharing Off';
            }
        }).catch(() => {});

        document.getElementById('saveVendorStatusBtn')?.addEventListener('click', async () => {
            const st = document.getElementById('vendorStatusSelect').value;
            try {
                await apiFetch('api/location.php', {
                    method: 'POST',
                    body: JSON.stringify({ current_status: st })
                });
                showToast('Vendor operating status updated!');
                refreshLoc();
            } catch (err) {
                showToast(err.message, 'error');
            }
        });

        document.querySelectorAll('.preset-stop-btn').forEach((btn) => {
            btn.addEventListener('click', () => {
                document.getElementById('gpsLat').value = btn.dataset.lat;
                document.getElementById('gpsLng').value = btn.dataset.lng;
                document.getElementById('gpsLabel').value = btn.dataset.label;
                showToast(`Preset "${btn.dataset.label}" loaded. Click Update Vendor Position.`);
            });
        });

        document.getElementById('manualLocationForm')?.addEventListener('submit', async (ev) => {
            ev.preventDefault();
            const f = ev.target;
            try {
                await apiFetch('api/location.php', {
                    method: 'POST',
                    body: JSON.stringify({
                        latitude: f.latitude.value,
                        longitude: f.longitude.value,
                        location_label: f.location_label.value,
                        status_note: f.status_note.value,
                        is_sharing_location: 1
                    })
                });
                showToast('Vendor GPS location published!');
                refreshLoc();
            } catch (err) {
                showToast(err.message, 'error');
            }
        });

        document.getElementById('toggleLiveGpsBtn')?.addEventListener('click', () => {
            if (!navigator.geolocation) {
                showToast('Device GPS is unavailable in this browser.', 'error');
                return;
            }
            if (gpsWatchId !== null) {
                navigator.geolocation.clearWatch(gpsWatchId);
                gpsWatchId = null;
                document.getElementById('toggleLiveGpsBtn').textContent = '📡 Start Live Device GPS';
                showToast('Live device GPS tracking stopped.');
                return;
            }
            let lastPush = 0;
            gpsWatchId = navigator.geolocation.watchPosition(async (pos) => {
                const now = Date.now();
                if (now - lastPush < 8000) return;
                lastPush = now;
                const lat = pos.coords.latitude;
                const lng = pos.coords.longitude;
                document.getElementById('gpsLat').value = lat.toFixed(6);
                document.getElementById('gpsLng').value = lng.toFixed(6);
                try {
                    await apiFetch('api/location.php', {
                        method: 'POST',
                        body: JSON.stringify({
                            latitude: lat,
                            longitude: lng,
                            accuracy_m: pos.coords.accuracy,
                            location_label: document.getElementById('gpsLabel').value || 'Live GPS Position',
                            is_sharing_location: 1
                        })
                    });
                    refreshLoc();
                } catch (_) {}
            }, () => {
                showToast('Location permission denied or GPS signal weak.', 'amber');
            }, { enableHighAccuracy: true });

            document.getElementById('toggleLiveGpsBtn').textContent = '⏹ Stop Live Device GPS';
            showToast('Live device GPS broadcasting started!');
        });

        document.getElementById('stopGpsSharingBtn')?.addEventListener('click', async () => {
            if (gpsWatchId !== null) {
                navigator.geolocation.clearWatch(gpsWatchId);
                gpsWatchId = null;
                document.getElementById('toggleLiveGpsBtn').textContent = '📡 Start Live Device GPS';
            }
            try {
                await apiFetch('api/location.php', {
                    method: 'POST',
                    body: JSON.stringify({ is_sharing_location: 0 })
                });
                showToast('Location sharing paused.');
                refreshLoc();
            } catch (err) {
                showToast(err.message, 'error');
            }
        });

        // Inventory Save
        document.querySelectorAll('.save-inv-btn').forEach((btn) => {
            btn.addEventListener('click', async () => {
                const pid = Number(btn.dataset.productId);
                const row = document.querySelector(`[data-inventory-row="${pid}"]`);
                const qty = Number(row.querySelector('.inv-qty-input').value || 0);
                const avail = row.querySelector('.inv-avail-check').checked ? 1 : 0;
                try {
                    await apiFetch('api/inventory.php', {
                        method: 'POST',
                        body: JSON.stringify({ product_id: pid, available_qty: qty, is_available: avail })
                    });
                    showToast('Stock updated!');
                } catch (err) {
                    showToast(err.message, 'error');
                }
            });
        });

        // Vendor Orders Queue
        document.getElementById('enableVendorChimeBtn')?.addEventListener('click', () => {
            vendorChimeEnabled = true;
            AudioEngine.playChime();
            showToast('New order chime alert enabled!');
        });

        document.querySelectorAll('#vendorOrderTabs .tab-btn').forEach((tab) => {
            tab.addEventListener('click', () => {
                document.querySelectorAll('#vendorOrderTabs .tab-btn').forEach((t) => t.classList.remove('active'));
                tab.classList.add('active');
                vendorOrderFilter = tab.dataset.filter;
                loadVendorOrders();
            });
        });

        async function loadVendorOrders() {
            const box = document.getElementById('vendorOrdersList');
            if (!box) return;
            try {
                const data = await apiFetch('api/orders.php');
                const all = data.orders || [];

                // Check for brand new pending order
                let hasNewPending = false;
                all.forEach((o) => {
                    if (!knownOrderIds.has(o.id)) {
                        if (knownOrderIds.size > 0 && o.order_status === 'pending') {
                            hasNewPending = true;
                        }
                        knownOrderIds.add(o.id);
                    }
                });
                if (hasNewPending && vendorChimeEnabled) {
                    AudioEngine.playChime();
                    AudioEngine.speak('New Malunggay Pandesal order received!');
                    showToast('🔔 New pending order received!', 'amber');
                }

                const filtered = all.filter((o) => {
                    if (vendorOrderFilter === 'active') return ['pending', 'confirmed', 'preparing', 'ready'].includes(o.order_status);
                    if (vendorOrderFilter === 'completed') return ['completed', 'cancelled'].includes(o.order_status);
                    return true;
                });

                if (filtered.length === 0) {
                    box.innerHTML = '<p class="muted">No orders in this queue.</p>';
                    return;
                }

                box.innerHTML = filtered.map((o) => {
                    const itemsText = (o.items || []).map((it) => `${it.quantity}x ${escapeHtml(it.product_name)}`).join(', ');
                    const actions = [];
                    if (o.order_status === 'pending') actions.push(`<button class="btn btn-xs btn-primary v-status-btn" data-id="${o.id}" data-status="confirmed">✓ Confirm</button>`);
                    if (o.order_status === 'confirmed') actions.push(`<button class="btn btn-xs btn-primary v-status-btn" data-id="${o.id}" data-status="preparing">🔥 Preparing</button>`);
                    if (o.order_status === 'preparing') actions.push(`<button class="btn btn-xs btn-accent v-status-btn" data-id="${o.id}" data-status="ready">📦 Ready</button>`);
                    if (['ready', 'preparing', 'confirmed'].includes(o.order_status)) {
                        actions.push(`<button class="btn btn-xs btn-primary v-status-btn" data-id="${o.id}" data-status="completed">✔ Complete &amp; Paid</button>`);
                    }
                    if (['pending', 'confirmed'].includes(o.order_status)) {
                        actions.push(`<button class="btn btn-xs btn-danger v-status-btn" data-id="${o.id}" data-status="cancelled">Cancel</button>`);
                    }

                    return `
                        <div class="order-card">
                            <div class="order-card-head">
                                <div>
                                    <strong>${escapeHtml(o.order_code)}</strong> &mdash; ${escapeHtml(o.customer_name)}
                                    <div class="muted small-label">${escapeHtml(o.contact_phone)} &bull; ${escapeHtml(o.time_ago)}</div>
                                </div>
                                <div class="inline-control">
                                    <span class="badge badge-amber">${escapeHtml(o.order_status.toUpperCase())}</span>
                                    <strong>${formatPeso(o.total_amount)}</strong>
                                </div>
                            </div>
                            <div class="order-items-mini">${itemsText}</div>
                            <div class="small-text" style="margin-bottom:8px;">
                                <strong>${escapeHtml(o.fulfillment_type.toUpperCase())}:</strong> ${escapeHtml(o.delivery_address)}
                                ${o.notes ? `<div class="muted small-label">Note: ${escapeHtml(o.notes)}</div>` : ''}
                            </div>
                            <div class="inline-control">${actions.join('')}</div>
                        </div>
                    `;
                }).join('');
            } catch (_) {}
        }

        document.getElementById('vendorOrdersList')?.addEventListener('click', async (ev) => {
            const btn = ev.target.closest('.v-status-btn');
            if (!btn) return;
            try {
                const res = await apiFetch('api/orders.php', {
                    method: 'POST',
                    body: JSON.stringify({
                        action: 'update_status',
                        order_id: Number(btn.dataset.id),
                        order_status: btn.dataset.status
                    })
                });
                showToast(res.message);
                loadVendorOrders();
            } catch (err) {
                showToast(err.message, 'error');
            }
        });

        document.getElementById('refreshVendorOrdersBtn')?.addEventListener('click', loadVendorOrders);

        // Announcement Presets & Voice Recorder
        document.querySelectorAll('.preset-ann-btn').forEach((btn) => {
            btn.addEventListener('click', () => {
                document.getElementById('annType').value = btn.dataset.type || 'general';
                document.getElementById('annTitle').value = btn.dataset.title || '';
                document.getElementById('annMessage').value = btn.dataset.msg || '';
            });
        });

        document.getElementById('previewTtsBtn')?.addEventListener('click', () => {
            const title = document.getElementById('annTitle').value;
            const msg = document.getElementById('annMessage').value;
            AudioEngine.playChime();
            AudioEngine.speak(`${title}. ${msg}`);
        });

        document.getElementById('recordVoiceBtn')?.addEventListener('click', async () => {
            const statusEl = document.getElementById('recordStatusText');
            const btn = document.getElementById('recordVoiceBtn');
            if (mediaRecorder && mediaRecorder.state === 'recording') {
                mediaRecorder.stop();
                btn.textContent = '🎙️ Record Voice';
                return;
            }
            if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
                showToast('Microphone recording is not supported in this browser.', 'amber');
                return;
            }
            try {
                const stream = await navigator.mediaDevices.getUserMedia({ audio: true });
                const chunks = [];
                mediaRecorder = new MediaRecorder(stream);
                mediaRecorder.ondataavailable = (e) => { if (e.data.size > 0) chunks.push(e.data); };
                mediaRecorder.onstop = () => {
                    recordedBlob = new Blob(chunks, { type: 'audio/webm' });
                    statusEl.textContent = `Recorded (${Math.round(recordedBlob.size / 1024)} KB) ready`;
                    stream.getTracks().forEach((t) => t.stop());
                };
                mediaRecorder.start();
                btn.textContent = '⏹ Stop Recording';
                statusEl.textContent = 'Recording...';
            } catch (_) {
                showToast('Microphone permission denied. Text-to-Speech will be used instead.', 'amber');
            }
        });

        document.getElementById('broadcastAnnForm')?.addEventListener('submit', async (ev) => {
            ev.preventDefault();
            const f = ev.target;
            const fd = new FormData();
            fd.append('csrf_token', csrfToken);
            fd.append('announcement_type', f.announcement_type.value);
            fd.append('title', f.title.value);
            fd.append('message_text', f.message_text.value);
            const fileInput = document.getElementById('annAudioFile');
            if (fileInput?.files?.length) {
                fd.append('audio_file', fileInput.files[0]);
            } else if (recordedBlob) {
                fd.append('audio_file', recordedBlob, 'vendor_voice.webm');
            }

            try {
                const res = await apiFetch('api/announcements.php', { method: 'POST', body: fd });
                showToast(res.message);
                AudioEngine.playChime();
                f.reset();
                recordedBlob = null;
                document.getElementById('recordStatusText').textContent = 'Ready';
            } catch (err) {
                showToast(err.message, 'error');
            }
        });

        refreshLoc();
        loadVendorOrders();
        setInterval(loadVendorOrders, 5000);
    }

    // =========================================================================
    // Admin Orders Status Select
    // =========================================================================
    document.querySelectorAll('.admin-order-status-select').forEach((sel) => {
        sel.addEventListener('change', async () => {
            try {
                const res = await apiFetch('api/orders.php', {
                    method: 'POST',
                    body: JSON.stringify({
                        action: 'update_status',
                        order_id: Number(sel.dataset.orderId),
                        order_status: sel.value
                    })
                });
                showToast(res.message);
                setTimeout(() => window.location.reload(), 650);
            } catch (err) {
                showToast(err.message, 'error');
            }
        });
    });
})();
