<?php
// public/super/recordmgmt/finance-view.php — a Sales/Finance MIS-style
// dashboard: target vs achieved, profit (commission), employee-wise and
// service-wise revenue, commission share, and a top-services list.
require_once __DIR__ . '/_common.php';
rm_require($money);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['act'] ?? '') === 'target' && $isOwner) {
    $RM->setMonthlyTarget((float) ($_POST['target'] ?? 0));
    $_SESSION['flash']['success'] = 'Monthly target saved.';
    header('Location: ' . public_url('super/recordmgmt/finance-view.php'));
    exit;
}

$month = preg_match('/^\d{4}-\d{2}$/', $_GET['month'] ?? '') ? $_GET['month'] : date('Y-m');
$from = $RM->businessDayStart($month . '-01');
$to = $RM->businessDayStart(date('Y-m-d', strtotime($month . '-01 +1 month -1 day')));

$totals = $RM->companyTotals($from, $to);
$target = $RM->monthlyTarget();
$byEmployee = $RM->financeByEmployee($from, $to);
$byService = $RM->financeByService($from, $to);
$unitsUsed = $RM->productUnitsUsed($from, $to);
$achievement = $target > 0 ? round($totals['revenue'] / $target * 100, 1) : 0;
$avgSale = $totals['jobs'] > 0 ? $totals['revenue'] / $totals['jobs'] : 0;

$M = [
    'title' => 'Record Management — Finance View',
    'subtitle' => 'Performance · Growth · Insights',
    'period_label' => date('M Y', strtotime($month . '-01')),
    'currency' => 'KES',
    'kpis' => [
        ['Total target', $target, '', true],
        ['Total profit (commission)', $totals['commissions'], $target > 0 ? $achievement . '% of target' : '', true],
        ['Total jobs', $totals['jobs'], '', false],
        ['Achievement %', $achievement, $target > 0 ? 'of target' : 'set a target below', false],
        ['Products used', $unitsUsed, '', false],
        ['Average per job', round($avgSale), '', true],
    ],
    'bars1' => ['label' => 'Employee-wise revenue', 'rows' => array_map(fn($e) => [trim($e['name']), (float) $e['revenue']], $byEmployee)],
    'bars2' => ['label' => 'Service-wise revenue', 'rows' => array_map(fn($s) => [$s['name'], (float) $s['revenue']], $byService)],
    'donut' => ['label' => 'Commission share by employee', 'rows' => array_map(fn($e) => [trim($e['name']), (float) $e['commission']], array_filter($byEmployee, fn($e) => $e['commission'] > 0))],
    'grouped' => ['label' => 'Employee performance', 'rows' => array_map(fn($e) => [trim($e['name']), (float) $e['revenue'], (float) $e['commission']], $byEmployee)],
    'vs_target' => ['total' => $totals['revenue'], 'target' => $target],
    'list' => ['label' => 'Top services', 'rows' => array_map(fn($s) => [$s['name'], (float) $s['revenue'], 'fa-scissors'], array_slice($byService, 0, 6))],
];

ob_start();
?>
<div class="card border-0 shadow-sm mb-3" style="border-radius:14px;"><div class="card-body p-3">
  <div class="row g-3">
    <form class="col-auto d-flex gap-2 align-items-end" method="get">
      <div><label class="form-label small mb-1">Month</label><input type="month" name="month" value="<?php echo rm_h($month); ?>" class="form-control form-control-sm"></div>
      <button class="btn btn-sm btn-primary">Show</button>
    </form>
    <?php if ($isOwner): ?>
    <form method="post" class="col-auto d-flex gap-2 align-items-end ms-auto">
      <input type="hidden" name="act" value="target">
      <div><label class="form-label small mb-1">Monthly target (KES)</label><input type="number" name="target" step="1" value="<?php echo (int) $target; ?>" class="form-control form-control-sm" style="width:150px"></div>
      <button class="btn btn-sm btn-outline-primary">Save target</button>
    </form>
    <?php endif; ?>
  </div>
</div></div>

<?php include __DIR__ . '/../../components/mis_dashboard.php'; ?>
<?php
$content = ob_get_clean();
rm_render('Finance View', $content);
