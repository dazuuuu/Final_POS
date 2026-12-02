<?php
// public/super/recordmgmt/tracker.php — employee performance tracker: who's
// working the most, red/green against the account average, plus an
// Excel-style table (and a real .xlsx export).
require_once __DIR__ . '/_common.php';
rm_require($money);

$range = $_GET['range'] ?? 'month';
$range = in_array($range, ['week', 'month'], true) ? $range : 'month';
$to = $RM->businessDayStart();
$from = $range === 'week' ? $RM->businessDayStart(date('Y-m-d', strtotime('-6 days'))) : $RM->businessDayStart(date('Y-m-01'));
$t = $RM->trackerTotals($from, $to);
$rows = $t['rows'];
$avg = $t['average'];

$accountId = Features::accountId((int) TenantContext::tenantId());
$sessions = UserSessions::recent($pdo, 40, [$accountId]);
$reasonLabel = [
    'logout'   => ['Signed out', 'secondary'],
    'replaced' => ['Signed in elsewhere', 'warning'],
    'expired'  => ['Session expired', 'secondary'],
    'midnight' => ['Auto-closed (new business day)', 'info'],
];

ob_start();
?>
<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
  <div class="d-flex gap-2">
    <a href="?range=week" class="btn btn-sm <?php echo $range === 'week' ? 'btn-primary' : 'btn-outline-secondary'; ?>">Last 7 days</a>
    <a href="?range=month" class="btn btn-sm <?php echo $range === 'month' ? 'btn-primary' : 'btn-outline-secondary'; ?>">This month</a>
  </div>
  <a href="tracker-export.php?range=<?php echo $range; ?>" class="btn btn-sm btn-outline-success"><i class="fa fa-file-excel"></i> Export Excel</a>
</div>

<div class="card border-0 shadow-sm mb-3" style="border-radius:14px;"><div class="card-body p-4">
  <h2 class="h6 fw-bold mb-3">Revenue vs. average (<?php echo rm_money($avg); ?>)</h2>
  <?php $max = max(1.0, (float) max($rows ? array_column($rows, 'revenue') : [0])); ?>
  <?php foreach ($rows as $r): $over = $r['revenue'] >= $avg; ?>
    <div class="mb-2">
      <div class="d-flex justify-content-between small"><span><?php echo rm_h($r['name']); ?></span><span><?php echo rm_money($r['revenue']); ?></span></div>
      <div class="progress" style="height:8px;"><div class="progress-bar <?php echo $over ? 'bg-success' : 'bg-danger'; ?>" style="width:<?php echo round($r['revenue'] / $max * 100); ?>%"></div></div>
    </div>
  <?php endforeach; ?>
  <?php if (!$rows): ?><div class="text-muted small text-center py-3">No activity in this period.</div><?php endif; ?>
</div></div>

<div class="card border-0 shadow-sm" style="border-radius:14px;"><div class="card-body p-4">
  <h2 class="h6 fw-bold mb-3">Table</h2>
  <div class="table-responsive"><table class="table align-middle">
    <thead><tr><th>Employee</th><th>Role</th><th>Jobs</th><th>Revenue</th><th>Commission</th><th>vs. average</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): $over = $r['revenue'] >= $avg; ?>
      <tr class="<?php echo $over ? 'table-success' : 'table-danger'; ?>">
        <td><?php echo rm_h($r['name']); ?></td>
        <td><?php echo rm_h($r['role']); ?></td>
        <td><?php echo (int) $r['jobs']; ?></td>
        <td><?php echo rm_money($r['revenue']); ?></td>
        <td><?php echo rm_money($r['commission']); ?></td>
        <td><?php echo $over ? 'Above' : 'Below'; ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="6" class="text-center text-muted py-3">No employees yet.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
</div></div>

<div class="card border-0 shadow-sm mt-3" style="border-radius:14px;"><div class="card-body p-4">
  <h2 class="h6 fw-bold mb-1">Login activity</h2>
  <p class="text-muted small mb-3">When each staff login signed in and out — so you can see it was the system closing the business day, not something suspicious, if they look "logged out."</p>
  <div class="table-responsive"><table class="table align-middle">
    <thead><tr><th>Staff</th><th>Signed in</th><th>Signed out</th><th>Status</th><th>Device</th></tr></thead>
    <tbody>
    <?php foreach ($sessions as $s):
        $online = !$s['ended_at'] && strtotime($s['last_seen_at']) >= time() - UserSessions::ONLINE_MINUTES * 60;
        $reason = $reasonLabel[$s['end_reason'] ?? ''] ?? ['Signed out', 'secondary'];
    ?>
      <tr>
        <td><?php echo rm_h($s['username']); ?></td>
        <td><?php echo rm_h(date('j M, H:i', strtotime($s['started_at']))); ?></td>
        <td><?php echo $s['ended_at'] ? rm_h(date('j M, H:i', strtotime($s['ended_at']))) : '—'; ?></td>
        <td>
          <?php if ($online): ?><span class="badge bg-success">Online now</span>
          <?php elseif (!$s['ended_at']): ?><span class="badge bg-secondary">Offline (idle)</span>
          <?php else: ?><span class="badge bg-<?php echo $reason[1]; ?>"><?php echo rm_h($reason[0]); ?></span>
          <?php endif; ?>
        </td>
        <td class="text-muted small"><?php echo rm_h($s['agent'] ?? '—'); ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$sessions): ?><tr><td colspan="5" class="text-center text-muted py-3">No login activity yet.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
</div></div>
<?php
$content = ob_get_clean();
rm_render('Employee tracker', $content);
