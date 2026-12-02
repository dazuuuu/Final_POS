<?php
require_once __DIR__ . '/../../../app/app.php';
PageGuard::money(); // owners/admins only — staff never see finances, profit or day totals

$pdo = Database::pdo();
$F = new Models\FinanceModel($pdo);
$tenant = (new Models\TenantModel($pdo))->find(TenantContext::tenantId());
$currency = $tenant['currency'] ?? 'KES';
$money = fn($v) => $currency . ' ' . number_format((float) $v, 0);

$tid = (int) TenantContext::tenantId();
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'expense') {
    $res = $F->recordExpense($_POST);
    $_SESSION['flash'][$res['ok'] ? 'success' : 'error'] = $res['ok'] ? 'Expense recorded.' : ($res['error'] ?? 'Could not record expense.');
    header('Location: ' . public_url('super/finances/'));
    exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'target' && TenantContext::role() === 'tenant_owner') {
    $F->setMonthlyTarget($tid, (float) ($_POST['target'] ?? 0));
    header('Location: ' . public_url('super/finances/'));
    exit;
}

$month = preg_match('/^\d{4}-\d{2}$/', $_GET['month'] ?? '') ? $_GET['month'] : date('Y-m');
$mFrom = $month . '-01';
$mTo = date('Y-m-d', strtotime($month . '-01 +1 month -1 day'));
$fv = $F->financeView($tid, $mFrom, $mTo);
$target = $F->monthlyTarget($tid);
$fvRevenue = (float) $fv['totals']['revenue'];
$fvProfit = (float) array_sum(array_map(fn($p) => (float) $p['revenue'] - (float) $p['cost'], $fv['by_product']));
$fvAchievement = $target > 0 ? round($fvRevenue / $target * 100, 1) : 0;
$fvAvg = (int) $fv['totals']['orders'] > 0 ? $fvRevenue / (int) $fv['totals']['orders'] : 0;

$M = [
    'title' => ($tenant['name'] ?? 'Shop') . ' — Finance View',
    'subtitle' => 'Performance · Growth · Insights',
    'period_label' => date('M Y', strtotime($mFrom)),
    'currency' => $currency,
    'kpis' => [
        ['Total target', $target, '', true],
        ['Total profit', $fvProfit, $target > 0 ? $fvAchievement . '% of target' : '', true],
        ['Total orders', (int) $fv['totals']['orders'], '', false],
        ['Achievement %', $fvAchievement, $target > 0 ? 'of target' : 'set a target below', false],
        ['Quantity sold', $fv['quantity'], '', false],
        ['Average sale', round($fvAvg), '', true],
    ],
    'bars1' => ['label' => 'Category-wise sales', 'rows' => array_map(fn($c) => [$c['name'], (float) $c['revenue']], $fv['by_category'])],
    'bars2' => ['label' => 'Product-wise sales', 'rows' => array_map(fn($p) => [$p['name'], (float) $p['revenue']], $fv['by_product'])],
    'donut' => ['label' => 'Profit by product', 'rows' => array_map(fn($p) => [$p['name'], max(0, (float) $p['revenue'] - (float) $p['cost'])], array_filter($fv['by_product'], fn($p) => (float) $p['revenue'] - (float) $p['cost'] > 0))],
    'grouped' => ['label' => 'Staff-wise performance', 'rows' => array_map(fn($s) => [$s['name'], (float) $s['revenue'], round((float) $s['revenue'] * 0.2)], $fv['by_staff'])],
    'vs_target' => ['total' => $fvRevenue, 'target' => $target],
    'list' => ['label' => 'Top products', 'rows' => array_map(fn($p) => [$p['name'], (float) $p['revenue'], 'fa-box'], array_slice($fv['by_product'], 0, 6))],
];

$summary = $F->summary();
$supplierBalances = $F->supplierBalances();
$expenses = $F->expenses();

$page_title = 'Finances';
ob_start();
?>
<div class="card border-0 shadow-sm mb-3" style="border-radius:14px;"><div class="card-body p-3">
  <div class="row g-3">
    <form class="col-auto d-flex gap-2 align-items-end" method="get">
      <div><label class="form-label small mb-1">Month</label><input type="month" name="month" value="<?php echo htmlspecialchars($month); ?>" class="form-control form-control-sm"></div>
      <button class="btn btn-sm btn-primary">Show</button>
    </form>
    <?php if (TenantContext::role() === 'tenant_owner'): ?>
    <form method="post" class="col-auto d-flex gap-2 align-items-end ms-auto">
      <input type="hidden" name="action" value="target">
      <div><label class="form-label small mb-1">Monthly sales target (<?php echo htmlspecialchars($currency); ?>)</label><input type="number" name="target" step="1" value="<?php echo (int) $target; ?>" class="form-control form-control-sm" style="width:150px"></div>
      <button class="btn btn-sm btn-outline-primary">Save target</button>
    </form>
    <?php endif; ?>
  </div>
</div></div>
<?php include __DIR__ . '/../../components/mis_dashboard.php'; ?>

<div class="row g-3 mb-4">
  <?php foreach (array_merge([
      ['Liquid money', $summary['liquid'], 'fa-wallet', '#eff6ff', '#2563eb'],
      ['Inventory asset', $summary['inventory_asset'], 'fa-boxes-stacked', '#f0fdf4', '#16a34a'],
      ['Credit sales owed', $summary['credit_receivable'], 'fa-file-invoice-dollar', '#fffbeb', '#d97706'],
      ['Supplier debt', $summary['supplier_debt'], 'fa-truck-field', '#fef2f2', '#dc2626'],
  ], ($summary['repairs'] ?? 0) > 0 || Features::enabled(Features::ELECTRONICS) ? [['Repair earnings', $summary['repairs'] ?? 0, 'fa-screwdriver-wrench', '#f0fdf4', '#15803d']] : [],
      ($summary['services'] ?? 0) > 0 || Features::enabled(Features::SERVICES) ? [['Service earnings', $summary['services'] ?? 0, 'fa-user-gear', '#f5f3ff', '#7c3aed']] : []) as $b): ?>
  <div class="col-6 col-lg-3">
    <div class="card border-0 shadow-sm h-100" style="border-radius:14px;">
      <div class="card-body p-3">
        <div class="d-flex justify-content-between align-items-start mb-2">
          <span class="text-muted small text-uppercase fw-semibold"><?php echo htmlspecialchars($b[0]); ?></span>
          <span class="dash-ic" style="background:<?php echo $b[3]; ?>;color:<?php echo $b[4]; ?>;"><i class="fas <?php echo $b[2]; ?>"></i></span>
        </div>
        <div class="h4 mb-0 fw-bold"><?php echo $money($b[1]); ?></div>
      </div>
    </div>
  </div>
  <?php endforeach; ?>
</div>

<div class="row g-4">
  <div class="col-12 col-lg-5">
    <div class="card border-0 shadow-sm mb-4" style="border-radius:14px;">
      <div class="card-body p-4">
        <h2 class="h6 fw-bold mb-3">Balance sheet</h2>
        <div class="d-flex justify-content-between py-2 border-bottom"><span>Assets</span><strong><?php echo $money($summary['assets']); ?></strong></div>
        <div class="d-flex justify-content-between py-2 border-bottom"><span>Liabilities</span><strong><?php echo $money($summary['liabilities']); ?></strong></div>
        <div class="d-flex justify-content-between py-2"><span>Owner equity</span><strong class="<?php echo $summary['equity'] < 0 ? 'text-danger' : 'text-success'; ?>"><?php echo $money($summary['equity']); ?></strong></div>
      </div>
    </div>

    <div class="card border-0 shadow-sm" style="border-radius:14px;">
      <div class="card-body p-4">
        <h2 class="h6 fw-bold mb-3">Record expense</h2>
        <form method="post" class="row g-2">
          <input type="hidden" name="action" value="expense">
          <div class="col-12"><input name="title" class="form-control" placeholder="Expense title" required></div>
          <div class="col-6"><input name="category" class="form-control" placeholder="Category" value="General"></div>
          <div class="col-6"><input type="number" step="0.01" min="0" name="amount" class="form-control" placeholder="Amount" required></div>
          <div class="col-6"><input type="date" name="expense_date" class="form-control" value="<?php echo date('Y-m-d'); ?>"></div>
          <div class="col-6">
            <select name="payment_method" class="form-select">
              <option value="cash">Cash</option>
              <option value="mpesa">M-Pesa</option>
              <option value="bank">Bank</option>
            </select>
          </div>
          <div class="col-12"><input name="notes" class="form-control" placeholder="Notes"></div>
          <div class="col-12"><button class="btn btn-primary w-100">Save expense</button></div>
        </form>
      </div>
    </div>
  </div>

  <div class="col-12 col-lg-7">
    <div class="card border-0 shadow-sm mb-4" style="border-radius:14px;">
      <div class="card-body p-4">
        <h2 class="h6 fw-bold mb-3">Supplier credit</h2>
        <?php if (!$supplierBalances): ?>
          <div class="text-muted small">No supplier balances owed.</div>
        <?php else: ?>
          <?php foreach ($supplierBalances as $s): ?>
            <div class="d-flex justify-content-between border-bottom py-2">
              <div><div class="fw-semibold small"><?php echo htmlspecialchars($s['supplier_name']); ?></div><div class="text-muted small">Paid <?php echo $money($s['paid']); ?> of <?php echo $money($s['purchases']); ?></div></div>
              <strong class="text-danger"><?php echo $money($s['owed']); ?></strong>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </div>

    <div class="card border-0 shadow-sm" style="border-radius:14px;">
      <div class="card-body p-4">
        <h2 class="h6 fw-bold mb-3">Recent expenses</h2>
        <?php if (!$expenses): ?>
          <div class="text-muted small">No expenses recorded yet.</div>
        <?php else: ?>
          <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
              <thead><tr class="text-muted small text-uppercase"><th>Date</th><th>Expense</th><th>Method</th><th class="text-end">Amount</th></tr></thead>
              <tbody>
                <?php foreach ($expenses as $e): ?>
                <tr><td class="small"><?php echo date('j M', strtotime($e['expense_date'])); ?></td><td class="small"><?php echo htmlspecialchars($e['title']); ?></td><td class="small"><?php echo htmlspecialchars(ucfirst($e['payment_method'])); ?></td><td class="text-end fw-semibold"><?php echo $money($e['amount']); ?></td></tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>
<style>.dash-ic{width:34px;height:34px;border-radius:10px;display:flex;align-items:center;justify-content:center;font-size:.9rem;}</style>
<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/tenants/layout.php';
