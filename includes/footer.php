<?php
/**
 * Shared HTML Footer & Scripts
 */
?>
</main>

<footer class="site-footer">
    <div class="container footer-inner">
        <div>
            <strong>Community-Based Mobile Malunggay Pandesal Vending System</strong>
            <p class="muted">“<?= e(APP_TAGLINE) ?>” — GPS Tracking, Online Ordering &amp; Audio Announcements</p>
        </div>
        <div class="footer-meta">
            <span>Native PHP &amp; MySQL</span>
            <span>&bull;</span>
            <span>Built for Barangay Community Service</span>
        </div>
    </div>
</footer>

<div id="toastContainer" class="toast-container" aria-live="polite"></div>

<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" crossorigin=""></script>
<script src="<?= e(url('assets/js/app.js')) ?>"></script>
</body>
</html>
