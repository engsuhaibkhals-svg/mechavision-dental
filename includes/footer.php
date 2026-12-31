<?php $page = basename($_SERVER['SCRIPT_NAME']); $pendingCount = $pendingCount ?? 0; ?>
</main></div>
<nav class="bottom-nav no-print">
  <a href="dashboard.php" class="<?= $page==='dashboard.php'?'active':'' ?>"><span>🏠</span><?= e(t('dashboard')) ?></a>
  <a href="appointments.php" class="<?= $page==='appointments.php'?'active':'' ?>"><span>📅</span><?= e(t('appointments')) ?></a>
  <a href="approvals.php" class="<?= $page==='approvals.php'?'active':'' ?>"><span>✅</span><?= e(t('approvals')) ?><?php if (!empty($pendingCount)): ?><span class="badge"><?= (int)$pendingCount ?></span><?php endif; ?></a>
  <a href="patients.php" class="<?= in_array($page,['patients.php','patient.php'],true)?'active':'' ?>"><span>🧑</span><?= e(t('patients')) ?></a>
  <a href="payments.php" class="<?= $page==='payments.php'?'active':'' ?>"><span>💰</span><?= e(t('payments')) ?></a>
</nav>
<script src="assets/js/app.js"></script>
</body></html>
