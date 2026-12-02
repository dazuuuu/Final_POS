<?php
// app/cron/rm_daily_report.php — runs hourly (hosting cron). For every
// Record Management account whose business day just closed (server hour ==
// their configured day_start_hour), emails the owner that day's operations
// report: revenue, commission, jobs, expenses. Sends at most once per
// business day per account (rm_settings.last_report_sent).
if (php_sapi_name() !== 'cli' && empty($_GET['_cron_web'])) {
    http_response_code(403);
    exit('CLI only. Use the web endpoint for HTTP access.');
}
require_once __DIR__ . '/../app.php';

$pdo = Database::pdo();
$hourNow = (int) date('G');

$accounts = $pdo->prepare(
    "SELECT tp.tenant_id, t.name, t.owner_user_id, t.day_open, s.last_report_sent
       FROM tenant_packages tp
       JOIN tenants t ON t.id = tp.tenant_id
       LEFT JOIN rm_settings s ON s.account_id = tp.tenant_id
      WHERE tp.package_key = 'record_management_20k' AND tp.enabled = 1 AND t.status = 'active'"
);
$accounts->execute();
$sent = 0;

foreach ($accounts->fetchAll(PDO::FETCH_ASSOC) as $acc) {
    $accountId = (int) $acc['tenant_id'];
    $startHour = (int) substr((string) ($acc['day_open'] ?? '00:00'), 0, 2);
    if ($hourNow !== $startHour) { continue; } // only at the account's own closing hour

    // The business day that just ended: from yesterday's start-hour to today's.
    $todayStart = date('Y-m-d') . ' ' . str_pad((string) $startHour, 2, '0', STR_PAD_LEFT) . ':00:00';
    if ($startHour > $hourNow) { /* unreachable given the check above, kept for clarity */ }
    $dayEnd = $todayStart;
    $dayStart = date('Y-m-d H:i:s', strtotime($dayEnd . ' -1 day'));
    $businessDate = substr($dayStart, 0, 10);

    if ($acc['last_report_sent'] === $businessDate) { continue; } // already sent for this business day

    $owner = $pdo->prepare('SELECT username, email FROM users WHERE id = ?');
    $owner->execute([(int) $acc['owner_user_id']]);
    $owner = $owner->fetch(PDO::FETCH_ASSOC);
    if (!$owner || empty($owner['email'])) { continue; }

    $totals = $pdo->prepare(
        "SELECT COUNT(*) jobs, COALESCE(SUM(amount),0) revenue, COALESCE(SUM(commission),0) commission
           FROM rm_operations WHERE account_id = ? AND created_at >= ? AND created_at < ?"
    );
    $totals->execute([$accountId, $dayStart, $dayEnd]);
    $totals = $totals->fetch(PDO::FETCH_ASSOC);

    $expenses = $pdo->prepare("SELECT COALESCE(SUM(amount),0) FROM rm_expenses WHERE account_id = ? AND created_at >= ? AND created_at < ?");
    $expenses->execute([$accountId, $dayStart, $dayEnd]);
    $expenseTotal = (float) $expenses->fetchColumn();

    $byEmployee = $pdo->prepare(
        "SELECT CONCAT(e.first_name,' ',COALESCE(e.last_name,'')) name, COUNT(o.id) jobs, COALESCE(SUM(o.amount),0) revenue, COALESCE(SUM(o.commission),0) commission
           FROM rm_employees e LEFT JOIN rm_operations o ON o.employee_id = e.id AND o.created_at >= ? AND o.created_at < ?
          WHERE e.account_id = ? GROUP BY e.id HAVING jobs > 0 ORDER BY revenue DESC"
    );
    $byEmployee->execute([$dayStart, $dayEnd, $accountId]);
    $byEmployee = $byEmployee->fetchAll(PDO::FETCH_ASSOC);

    $money = fn($v) => 'KES ' . number_format((float) $v, 0);
    $rows = '';
    foreach ($byEmployee as $e) {
        $rows .= '<tr><td style="padding:6px 10px;border-bottom:1px solid #eee">' . htmlspecialchars(trim($e['name'])) . '</td>'
            . '<td style="padding:6px 10px;border-bottom:1px solid #eee;text-align:center">' . (int) $e['jobs'] . '</td>'
            . '<td style="padding:6px 10px;border-bottom:1px solid #eee;text-align:right">' . $money($e['revenue']) . '</td>'
            . '<td style="padding:6px 10px;border-bottom:1px solid #eee;text-align:right">' . $money($e['commission']) . '</td></tr>';
    }
    $html = '<div style="font-family:Arial,sans-serif;max-width:560px;margin:0 auto">'
        . '<h2 style="color:#1f9a5f">' . htmlspecialchars($acc['name']) . ' — Daily operations report</h2>'
        . '<p style="color:#666">Business day: ' . date('j M Y', strtotime($businessDate)) . ' (' . sprintf('%02d:00', $startHour) . ' to ' . sprintf('%02d:00', $startHour) . ' next day)</p>'
        . '<table style="width:100%;border-collapse:collapse;margin-bottom:20px"><tr>'
        . '<td style="padding:10px;background:#f0fdf4;border-radius:8px"><small>Revenue</small><br><b>' . $money($totals['revenue']) . '</b></td>'
        . '<td style="padding:10px"></td><td style="padding:10px;background:#f0fdf4;border-radius:8px"><small>Commission</small><br><b>' . $money($totals['commission']) . '</b></td>'
        . '<td style="padding:10px"></td><td style="padding:10px;background:#fef2f2;border-radius:8px"><small>Expenses</small><br><b>' . $money($expenseTotal) . '</b></td>'
        . '</tr></table>'
        . '<p><b>' . (int) $totals['jobs'] . '</b> jobs recorded.</p>'
        . ($rows ? '<table style="width:100%;border-collapse:collapse"><tr><th style="text-align:left;padding:6px 10px;border-bottom:2px solid #333">Employee</th><th style="padding:6px 10px;border-bottom:2px solid #333">Jobs</th><th style="text-align:right;padding:6px 10px;border-bottom:2px solid #333">Revenue</th><th style="text-align:right;padding:6px 10px;border-bottom:2px solid #333">Commission</th></tr>' . $rows . '</table>' : '<p style="color:#999">No operations recorded that day.</p>')
        . '</div>';

    $ok = (new MailService())->send($owner['email'], 'Daily operations report — ' . $acc['name'] . ' (' . date('j M', strtotime($businessDate)) . ')', $html,
        $acc['name'] . " — Daily operations report\nBusiness day: $businessDate\nRevenue: {$totals['revenue']}\nCommission: {$totals['commission']}\nExpenses: $expenseTotal\nJobs: {$totals['jobs']}");

    if ($ok) {
        $pdo->prepare('INSERT INTO rm_settings (account_id, last_report_sent) VALUES (?, ?) ON DUPLICATE KEY UPDATE last_report_sent = VALUES(last_report_sent)')
            ->execute([$accountId, $businessDate]);
        $sent++;
    }
}
echo "Sent $sent daily operations report(s) at " . date('c') . "\n";
