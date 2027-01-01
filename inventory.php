<?php
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/telegram.php';
$user = require_login(); $cid = clinic_id();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (($_POST['action'] ?? '') === 'create') {
        q("INSERT INTO inventory_items (clinic_id, name, unit, quantity, min_level, notes) VALUES (?,?,?,?,?,?)",
          [$cid, trim($_POST['name']), trim($_POST['unit'] ?? 'pcs') ?: 'pcs',
           (float)$_POST['quantity'], (float)$_POST['min_level'], trim($_POST['notes'] ?? '')]);
        $itemId = (int)db()->lastInsertId();
        if ((float)$_POST['quantity'] > 0)
            q("INSERT INTO inventory_movements (clinic_id, item_id, type, quantity, note, user_id) VALUES (?,?, 'in', ?, 'initial', ?)",
              [$cid, $itemId, (float)$_POST['quantity'], $user['id']]);
        log_activity('inventory_created', $_POST['name']); flash(t('saved'));
    }
    if (($_POST['action'] ?? '') === 'move') {
        $item = one("SELECT * FROM inventory_items WHERE id=? AND clinic_id=?", [(int)$_POST['item_id'], $cid]);
        $type = ($_POST['type'] ?? '') === 'out' ? 'out' : 'in';
        $qty = abs((float)$_POST['quantity']);
        if ($item && $qty > 0) {
            $before = (float)$item['quantity'];
            $after = $type === 'in' ? $before + $qty : $before - $qty;
            if ($after < 0) { flash(t('not_enough_stock')); redirect('inventory.php'); }
            q("UPDATE inventory_items SET quantity=? WHERE id=? AND clinic_id=?", [$after, $item['id'], $cid]);
            q("INSERT INTO inventory_movements (clinic_id, item_id, type, quantity, note, user_id) VALUES (?,?,?,?,?,?)",
              [$cid, $item['id'], $type, $qty, trim($_POST['note'] ?? ''), $user['id']]);
            log_activity('inventory_' . $type, "{$item['name']} $qty -> $after");
            if ($before > (float)$item['min_level'] && $after <= (float)$item['min_level']) {
                telegram_notify("⚠️ <b>Low stock</b>\n{$item['name']}: $after {$item['unit']} (min {$item['min_level']})",
                    null, null, 'inventory');
            }
            flash(t('saved'));
        }
    }
    if (($_POST['action'] ?? '') === 'delete') {
        q("DELETE FROM inventory_items WHERE id=? AND clinic_id=?", [(int)$_POST['id'], $cid]);
        flash(t('deleted'));
    }
    redirect('inventory.php');
}
$items = all_rows("SELECT * FROM inventory_items WHERE clinic_id=? AND active=1 ORDER BY (quantity<=min_level) DESC, name", [$cid]);
$moves = all_rows("SELECT m.*, i.name iname, i.unit FROM inventory_movements m JOIN inventory_items i ON i.id=m.item_id
                   WHERE m.clinic_id=? ORDER BY m.id DESC LIMIT 50", [$cid]);
$low = array_filter($items, fn($i) => (float)$i['quantity'] <= (float)$i['min_level']);
$pageTitle = t('inventory'); require __DIR__ . '/includes/header.php';
?>
<?php if ($low): ?><div class="flash err">⚠️ <?= e(t('low_stock_alert')) ?>: <?= e(implode('، ', array_column($low, 'name'))) ?></div><?php endif; ?>
<div class="card"><table>
<tr><th><?= e(t('material')) ?></th><th><?= e(t('quantity')) ?></th><th><?= e(t('min_level')) ?></th><th><?= e(t('status')) ?></th><th><?= e(t('stock_in')) ?> / <?= e(t('stock_out')) ?></th><th></th></tr>
<?php foreach ($items as $i): $isLow = (float)$i['quantity'] <= (float)$i['min_level']; ?>
<tr><td><b>📦 <?= e($i['name']) ?></b><br><span class="muted"><?= e($i['notes']) ?></span></td>
<td><b><?= e(rtrim(rtrim(number_format((float)$i['quantity'],2),'0'),'.')) ?></b> <?= e($i['unit']) ?></td>
<td><?= e(rtrim(rtrim(number_format((float)$i['min_level'],2),'0'),'.')) ?> <?= e($i['unit']) ?></td>
<td><?php if ($isLow): ?><span class="pill debt">⚠️ <?= e(t('low_stock')) ?></span><?php else: ?><span class="pill nodebt">✅</span><?php endif; ?></td>
<td><form method="post" style="display:flex;gap:6px;flex-wrap:wrap"><?= csrf_field() ?>
<input type="hidden" name="action" value="move"><input type="hidden" name="item_id" value="<?= $i['id'] ?>">
<input name="quantity" type="number" step="any" min="0" required style="width:90px;margin:0" placeholder="<?= e(t('quantity')) ?>">
<input name="note" style="width:120px;margin:0" placeholder="<?= e(t('notes')) ?>">
<button class="btn sm" name="type" value="in">⬆️ <?= e(t('stock_in')) ?></button>
<button class="btn red sm" name="type" value="out">⬇️ <?= e(t('stock_out')) ?></button></form></td>
<td><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="delete">
<input type="hidden" name="id" value="<?= $i['id'] ?>">
<button class="btn red sm" data-confirm="<?= e(t('confirm_delete')) ?>"><?= e(t('delete')) ?></button></form></td></tr>
<?php endforeach; ?></table>
<?php if (!$items): ?><?= empty_state('📦') ?><?php endif; ?></div>
<div class="grid two" style="margin-top:18px">
<div class="card"><h3>📦 <?= e(t('new_item')) ?></h3>
<form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="create">
<label><?= e(t('material')) ?></label><input name="name" required>
<div class="grid two">
<div><label><?= e(t('unit')) ?></label><input name="unit" value="pcs"></div>
<div><label><?= e(t('quantity')) ?></label><input name="quantity" type="number" step="any" value="0"></div>
<div><label><?= e(t('min_level')) ?></label><input name="min_level" type="number" step="any" value="0"></div>
<div><label><?= e(t('notes')) ?></label><input name="notes"></div></div>
<button class="btn"><?= e(t('add')) ?></button></form></div>
<div class="card"><h3>🔁 <?= e(t('movements')) ?></h3>
<table><tr><th><?= e(t('date')) ?></th><th><?= e(t('material')) ?></th><th></th><th><?= e(t('quantity')) ?></th><th><?= e(t('notes')) ?></th></tr>
<?php foreach ($moves as $m): ?><tr><td><?= e(substr($m['created_at'],0,16)) ?></td><td><?= e($m['iname']) ?></td>
<td><span class="pill <?= $m['type']==='in'?'approved':'rejected' ?>"><?= e(t($m['type']==='in'?'stock_in':'stock_out')) ?></span></td>
<td><?= e($m['quantity']) ?> <?= e($m['unit']) ?></td><td><?= e($m['note']) ?></td></tr><?php endforeach; ?></table>
<?php if (!$moves): ?><?= empty_state('🔁') ?><?php endif; ?></div></div>
<?php require __DIR__ . '/includes/footer.php'; ?>
