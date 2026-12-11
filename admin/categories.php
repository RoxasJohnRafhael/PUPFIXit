<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$u = require_login('admin');
$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $act = $_POST['action'] ?? ''; $id = (int)($_POST['id'] ?? 0);
    $name = trim($_POST['name'] ?? ''); $desc = trim($_POST['description'] ?? '');
    if ($act === 'add' || $act === 'edit') {
        if (mb_strlen($name) < 2 || mb_strlen($name) > 80) $errors[] = 'Category name must be 2 to 80 characters.';
        if (mb_strlen($desc) > 255) $errors[] = 'Description can be up to 255 characters.';
        if (!$errors && q('SELECT id FROM categories WHERE name = ? AND id <> ?', [$name, $id])->fetch()) $errors[] = 'A category with that name already exists.';
        if (!$errors) {
            if ($act === 'add') q('INSERT INTO categories (name, description) VALUES (?,?)', [$name, $desc]);
            else q('UPDATE categories SET name = ?, description = ? WHERE id = ?', [$name, $desc, $id]);
            flash('success', $act === 'add' ? 'Category added.' : 'Category updated.');
            redirect('admin/categories.php');
        }
    } elseif ($act === 'delete') {
        if ((int)q('SELECT COUNT(*) FROM repair_requests WHERE category_id = ?', [$id])->fetchColumn() > 0) flash('error', 'This category has requests, so it cannot be deleted.');
        else { q('DELETE FROM categories WHERE id = ?', [$id]); flash('success', 'Category deleted.'); }
        redirect('admin/categories.php');
    }
}
$qs = trim($_GET['q'] ?? ''); $sort = $_GET['sort'] ?? 'name';
$p = []; $w = '1=1';
if ($qs !== '') { $w = '(c.name LIKE ? OR c.description LIKE ?)'; $p = ["%$qs%", "%$qs%"]; }
$total = (int)q("SELECT COUNT(*) FROM categories c WHERE $w", $p)->fetchColumn();
[$page, $pages, $off, $per] = paginate($total);
$rows = q("SELECT c.*, COUNT(r.id) AS reqs FROM categories c LEFT JOIN repair_requests r ON r.category_id = c.id WHERE $w GROUP BY c.id ORDER BY " . ($sort === 'requests' ? 'reqs DESC, c.name' : 'c.name') . " LIMIT $per OFFSET $off", $p)->fetchAll();
$pageTitle = 'Services & categories'; $active = 'categories';
include __DIR__ . '/../includes/header.php';
foreach ($errors as $m) echo '<div class="alert alert-error">' . e($m) . '</div>'; ?>
<div class="grid-2 asym">
  <div class="stack">
    <form class="filters card" method="get"><input type="search" name="q" value="<?= e($qs) ?>" placeholder="Search categories">
      <select name="sort"><option value="name">Name A–Z</option><option value="requests" <?= $sort === 'requests' ? 'selected' : '' ?>>Most requests</option></select>
      <button class="btn btn-primary">Apply</button><a class="btn btn-light" href="?">Clear</a></form>
    <div class="card"><div class="table-wrap"><table><thead><tr><th>Category</th><th>Requests</th><th>Actions</th></tr></thead><tbody>
      <?php foreach ($rows as $c): ?><tr><td><strong><?= e($c['name']) ?></strong><br><small class="muted"><?= e($c['description'] ?: 'No description') ?></small></td><td><?= (int)$c['reqs'] ?></td>
      <td class="row-actions"><button type="button" class="btn btn-light btn-sm" data-open="dlg-edit" data-id="<?= $c['id'] ?>" data-name="<?= e($c['name']) ?>" data-description="<?= e($c['description']) ?>">Edit</button>
        <?php if (!$c['reqs']): ?><form method="post" data-confirm="Delete this category?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $c['id'] ?>"><button class="btn btn-danger btn-sm">Delete</button></form><?php endif; ?></td></tr>
      <?php endforeach; if (!$rows) echo empty_row(3, 'No categories found.'); ?></tbody></table></div></div>
    <?= pager($page, $pages) ?>
  </div>
  <form method="post" class="card" novalidate><?= csrf_field() ?><input type="hidden" name="action" value="add"><div class="card-head"><h3>Add a category</h3></div>
    <label for="n_name">Name</label><input id="n_name" name="name" maxlength="80" required>
    <label for="n_desc">Description</label><textarea id="n_desc" name="description" rows="3" maxlength="255"></textarea>
    <button class="btn btn-primary btn-block">Add category</button></form>
</div>
<dialog id="dlg-edit"><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="edit"><input type="hidden" name="id"><h3>Edit category</h3>
  <label for="e_name">Name</label><input id="e_name" name="name" maxlength="80" required>
  <label for="e_desc">Description</label><textarea id="e_desc" name="description" rows="3" maxlength="255"></textarea>
  <div class="form-actions"><button type="button" class="btn btn-light" data-close>Cancel</button><button class="btn btn-primary">Save changes</button></div></form></dialog>
<?php include __DIR__ . '/../includes/footer.php';
