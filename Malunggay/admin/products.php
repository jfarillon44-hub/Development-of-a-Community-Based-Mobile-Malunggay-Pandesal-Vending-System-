<?php
/**
 * Admin - Malunggay Pandesal Product Management
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

require_role('admin');
$pdo = get_db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        set_flash('error', 'Invalid CSRF token.');
        redirect_to('admin/products.php');
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'create_product') {
        $name = trim((string) ($_POST['name'] ?? ''));
        $desc = trim((string) ($_POST['description'] ?? ''));
        $price = (float) ($_POST['unit_price'] ?? 0);
        $unitLabel = trim((string) ($_POST['unit_label'] ?? 'per piece'));
        $category = trim((string) ($_POST['category'] ?? 'Malunggay Pandesal'));
        $badge = trim((string) ($_POST['badge_text'] ?? ''));
        $initStock = max(0, (int) ($_POST['initial_stock'] ?? 50));

        if ($name === '' || $price <= 0) {
            set_flash('error', 'Product name and positive price are required.');
        } else {
            $pdo->beginTransaction();
            try {
                $ins = $pdo->prepare(
                    'INSERT INTO products (name, description, unit_price, unit_label, category, badge_text, is_active)
                     VALUES (?, ?, ?, ?, ?, ?, 1)'
                );
                $ins->execute([$name, $desc, $price, $unitLabel, $category, $badge !== '' ? $badge : null]);
                $pid = (int) $pdo->lastInsertId();

                // Initialize stock row for all existing vendors
                $vendors = $pdo->query('SELECT id FROM vendors')->fetchAll();
                $invIns = $pdo->prepare(
                    'INSERT INTO product_inventory (vendor_id, product_id, available_qty, is_available) VALUES (?, ?, ?, ?)'
                );
                foreach ($vendors as $v) {
                    $invIns->execute([(int) $v['id'], $pid, $initStock, $initStock > 0 ? 1 : 0]);
                }

                $pdo->commit();
                set_flash('success', "Product '{$name}' added to catalog.");
            } catch (Throwable $e) {
                $pdo->rollBack();
                set_flash('error', 'Could not save product.');
            }
        }
        redirect_to('admin/products.php');
    }

    if ($action === 'update_product') {
        $pid = (int) ($_POST['product_id'] ?? 0);
        $name = trim((string) ($_POST['name'] ?? ''));
        $price = (float) ($_POST['unit_price'] ?? 0);
        $unitLabel = trim((string) ($_POST['unit_label'] ?? 'per piece'));
        $isActive = isset($_POST['is_active']) ? 1 : 0;

        if ($pid > 0 && $name !== '' && $price > 0) {
            $pdo->prepare('UPDATE products SET name = ?, unit_price = ?, unit_label = ?, is_active = ? WHERE id = ?')
                ->execute([$name, $price, $unitLabel, $isActive, $pid]);
            set_flash('success', 'Product updated.');
        }
        redirect_to('admin/products.php');
    }
}

$products = $pdo->query(
    'SELECT p.*, COALESCE(SUM(pi.available_qty), 0) AS total_stock
     FROM products p
     LEFT JOIN product_inventory pi ON pi.product_id = p.id
     GROUP BY p.id
     ORDER BY p.id ASC'
)->fetchAll();

$pageTitle = 'Manage Products';
include __DIR__ . '/../includes/header.php';
?>

<div class="container portal-container">
    <div class="section-head">
        <div>
            <span class="muted small-label">Administrator Module</span>
            <h1>Malunggay Pandesal Catalog</h1>
        </div>
    </div>

    <div class="dashboard-grid">
        <div class="col-main">
            <section class="card">
                <h2>Product List</h2>
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Name</th>
                                <th>Price</th>
                                <th>Unit</th>
                                <th>Stock</th>
                                <th>Active</th>
                                <th>Save</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($products as $prod): ?>
                                <tr>
                                    <form method="post">
                                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                        <input type="hidden" name="action" value="update_product">
                                        <input type="hidden" name="product_id" value="<?= (int) $prod['id'] ?>">
                                        <td>
                                            <input type="text" name="name" value="<?= e($prod['name']) ?>" class="input-compact-wide" required>
                                            <div class="muted small-label"><?= e($prod['category']) ?></div>
                                        </td>
                                        <td>
                                            <input type="number" step="0.50" min="0.50" name="unit_price" value="<?= e((string) $prod['unit_price']) ?>" class="input-compact" required>
                                        </td>
                                        <td>
                                            <input type="text" name="unit_label" value="<?= e($prod['unit_label']) ?>" class="input-compact" required>
                                        </td>
                                        <td><?= (int) $prod['total_stock'] ?></td>
                                        <td>
                                            <input type="checkbox" name="is_active" <?= (int) $prod['is_active'] === 1 ? 'checked' : '' ?>>
                                        </td>
                                        <td>
                                            <button type="submit" class="btn btn-xs btn-primary">Save</button>
                                        </td>
                                    </form>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>

        <div class="col-side">
            <section class="card">
                <h3>Add New Product</h3>
                <form method="post" class="form-stack">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="create_product">
                    <div class="form-group">
                        <label>Product Name</label>
                        <input type="text" name="name" required placeholder="e.g. Malunggay Choco Pandesal">
                    </div>
                    <div class="form-group">
                        <label>Description</label>
                        <textarea name="description" rows="2" placeholder="Short description..."></textarea>
                    </div>
                    <div class="grid grid-2">
                        <div class="form-group">
                            <label>Price (₱)</label>
                            <input type="number" step="0.50" min="1" name="unit_price" required value="5.00">
                        </div>
                        <div class="form-group">
                            <label>Unit Label</label>
                            <input type="text" name="unit_label" required value="per piece">
                        </div>
                    </div>
                    <div class="grid grid-2">
                        <div class="form-group">
                            <label>Category</label>
                            <input type="text" name="category" value="Specialty">
                        </div>
                        <div class="form-group">
                            <label>Initial Stock</label>
                            <input type="number" min="0" name="initial_stock" value="50">
                        </div>
                    </div>
                    <div class="form-group">
                        <label>Badge Tag (Optional)</label>
                        <input type="text" name="badge_text" placeholder="e.g. New Flavor">
                    </div>
                    <button type="submit" class="btn btn-primary btn-block">Add Product</button>
                </form>
            </section>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
