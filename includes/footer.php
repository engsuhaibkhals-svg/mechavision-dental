<?php $page = basename($_SERVER['SCRIPT_NAME']); $pendingCount = $pendingCount ?? 0; ?>
</main></div>
<nav class="bottom-nav no-print">
  <a href="dashboard.php" class="<?= $page==='dashboard.php'?'active':'' ?>"><span>🏠</span><?= e(t('dashboard')) ?></a>
  <a href="appointments.php" class="<?= $page==='appointments.php'?'active':'' ?>"><span>📅</span><?= e(t('appointments')) ?></a>
  <a href="approvals.php" class="<?= $page==='approvals.php'?'active':'' ?>"><span>✅</span><?= e(t('approvals')) ?><?php if (!empty($pendingCount)): ?><span class="badge"><?= (int)$pendingCount ?></span><?php endif; ?></a>
  <a href="patients.php" class="<?= in_array($page,['patients.php','patient.php'],true)?'active':'' ?>"><span>🧑</span><?= e(t('patients')) ?></a>
  <a href="payments.php" class="<?= $page==='payments.php'?'active':'' ?>"><span>💰</span><?= e(t('payments')) ?></a>
</nav>
<div class="modal-back no-print" id="searchModal"><div class="card modal" style="width:min(560px,100%)">
<input id="searchInput" placeholder="🔍 <?= e(t('search_everything')) ?>" autocomplete="off" style="margin:0 0 10px">
<div id="searchResults" data-no-results="<?= e(t('no_results')) ?>"></div>
<p class="muted" style="margin:10px 0 0;font-size:12px">↑↓ · Enter · Esc · Ctrl+K</p></div></div>
<script src="assets/js/app.js"></script>
</body></html>
