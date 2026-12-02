<?php
// public/super/recordmgmt/expenses-report.php — every expense logged, with a
// totals row, PDF/Excel export, and a calendar range: one day, a month, a
// year, or any custom range. Same business-day boundaries as Operations report.
require_once __DIR__ . '/_common.php';
rm_require($money);

$view = $_GET['view'] ?? 'month';
$view = in_array($view, ['day', 'month', 'year', 'range'], true) ? $view : 'month';
$today = date('Y-m-d');
if ($view === 'day') {
    $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['date'] ?? '') ? $_GET['date'] : $today;
    $from = $RM->businessDayStart($date);
    $to = $from;
} elseif ($view === 'month') {
    $month = preg_match('/^\d{4}-\d{2}$/', $_GET['month'] ?? '') ? $_GET['month'] : date('Y-m');
    $from = $RM->businessDayStart($month . '-01');
    $to = $RM->businessDayStart(date('Y-m-d', strtotime($month . '-01 +1 month -1 day')));
} elseif ($view === 'year') {
    $year = preg_match('/^\d{4}$/', $_GET['year'] ?? '') ? $_GET['year'] : date('Y');
    $from = $RM->businessDayStart($year . '-01-01');
    $to = $RM->businessDayStart($year . '-12-31');
} else {
    $from = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['from'] ?? '') ? $RM->businessDayStart($_GET['from']) : $RM->businessDayStart(date('Y-m-01'));
    $to = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['to'] ?? '') ? $RM->businessDayStart($_GET['to']) : $RM->businessDayStart($today);
}

$expenses = $RM->expenses($from, $to);
$byCategory = $RM->expensesByCategory($from, $to);
$total = array_sum(array_column($expenses, 'amount'));

if (!empty($_GET['excel']) || !empty($_GET['pdf'])) {
    $rows = array_map(fn($e) => [$e['created_at'], $e['category_name'], $e['description'], round((float) $e['amount'], 2)], $expenses);
    $rows[] = ['', '', 'TOTAL', round($total, 2)];
    $sheet = ['Expenses' => ['headers' => ['Date/time', 'Category', 'Description', 'Amount'], 'rows' => $rows, 'money' => [3]]];
    $file = 'expenses-report_' . date('Y-m-d', strtotime($from)) . '_' . date('Y-m-d', strtotime($to));
    if (!empty($_GET['pdf'])) {
        PdfExport::download($file . '.pdf', 'Expenses report', date('j M Y', strtotime($from)) . ' – ' . date('j M Y', strtotime($to)), $sheet);
    }
    ExcelExport::download($file . '.xlsx', $sheet);
}

ob_start();
?>
<div class="card border-0 shadow-sm mb-3" style="border-radius:14px;"><div class="card-body p-3">
  <form class="row g-2 align-items-end" method="get">
    <input type="hidden" name="view" value="<?php echo rm_h($view); ?>">
    <div class="col-auto">
      <label class="form-label small mb-1">View</label>
      <select class="form-select form-select-sm" name="view" onchange="this.form.submit()">
        <?php foreach (['day' => 'Single day', 'month' => 'Whole month', 'year' => 'Whole year', 'range' => 'Custom range'] as $k => $l): ?>
          <option value="<?php echo $k; ?>" <?php echo $view === $k ? 'selected' : ''; ?>><?php echo $l; ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <?php if ($view === 'day'): ?>
      <div class="col-auto"><label class="form-label small mb-1">Date</label><input type="date" name="date" value="<?php echo rm_h($_GET['date'] ?? $today); ?>" class="form-control form-control-sm"></div>
    <?php elseif ($view === 'month'): ?>
      <div class="col-auto"><label class="form-label small mb-1">Month</label><input type="month" name="month" value="<?php echo rm_h($_GET['month'] ?? date('Y-m')); ?>" class="form-control form-control-sm"></div>
    <?php elseif ($view === 'year'): ?>
      <div class="col-auto"><label class="form-label small mb-1">Year</label><input type="number" name="year" min="2020" max="2100" value="<?php echo rm_h($_GET['year'] ?? date('Y')); ?>" class="form-control form-control-sm" style="width:100px"></div>
    <?php else: ?>
      <div class="col-auto"><label class="form-label small mb-1">From</label><input type="date" name="from" value="<?php echo rm_h($_GET['from'] ?? date('Y-m-01')); ?>" class="form-control form-control-sm"></div>
      <div class="col-auto"><label class="form-label small mb-1">To</label><input type="date" name="to" value="<?php echo rm_h($_GET['to'] ?? $today); ?>" class="form-control form-control-sm"></div>
    <?php endif; ?>
    <div class="col-auto"><button class="btn btn-sm btn-primary">Show</button></div>
    <div class="col-auto ms-auto d-flex gap-2">
      <a class="btn btn-sm btn-outline-success" href="?<?php echo rm_h(http_build_query(array_merge($_GET, ['excel' => 1]))); ?>"><i class="fa fa-file-excel"></i> Excel</a>
      <a class="btn btn-sm btn-outline-danger" href="?<?php echo rm_h(http_build_query(array_merge($_GET, ['pdf' => 1]))); ?>"><i class="fa fa-file-pdf"></i> PDF</a>
    </div>
  </form>
</div></div>

<div class="row g-3 mb-3">
  <div class="col-12 col-md-5">
    <div class="card border-0 shadow-sm h-100" style="border-radius:14px;"><div class="card-body p-3">
      <div class="small text-muted text-uppercase fw-bold mb-2">By category</div>
      <?php foreach ($byCategory as $c): ?>
        <div class="d-flex justify-content-between small mb-2"><span><?php echo rm_h($c['name']); ?></span><span class="fw-semibold"><?php echo rm_money($c['total']); ?></span></div>
      <?php endforeach; ?>
      <?php if (!$byCategory): ?><p class="small text-muted mb-0">No expenses in this period.</p><?php endif; ?>
    </div></div>
  </div>
  <div class="col-12 col-md-7">
    <div class="card border-0 shadow-sm h-100" style="border-radius:14px;"><div class="card-body p-3 d-flex flex-column justify-content-center align-items-center">
      <div class="small text-muted text-uppercase fw-bold">Total expenses</div>
      <div class="h3 fw-bold text-danger mb-0"><?php echo rm_money($total); ?></div>
      <div class="small text-muted"><?php echo date('j M Y', strtotime($from)); ?><?php echo $from !== $to ? ' – ' . date('j M Y', strtotime($to)) : ''; ?></div>
    </div></div>
  </div>
</div>

<div class="card border-0 shadow-sm" style="border-radius:14px;"><div class="card-body p-4">
  <h2 class="h6 fw-bold mb-3">Expenses <span class="badge bg-light text-dark"><?php echo count($expenses); ?></span></h2>
  <div class="table-responsive"><table class="table align-middle">
    <thead><tr><th>Date/time</th><th>Category</th><th>Description</th><th class="text-end">Amount</th></tr></thead>
    <tbody>
    <?php foreach ($expenses as $e): ?>
      <tr>
        <td class="small"><?php echo date('j M, H:i', strtotime($e['created_at'])); ?></td>
        <td><?php echo rm_h($e['category_name']); ?></td>
        <td><?php echo rm_h($e['description']); ?></td>
        <td class="text-end"><?php echo rm_money($e['amount']); ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$expenses): ?><tr><td colspan="4" class="text-center text-muted py-4">Nothing recorded in this period.</td></tr><?php endif; ?>
    </tbody>
    <?php if ($expenses): ?>
    <tfoot><tr class="table-light fw-bold"><td colspan="3">Total</td><td class="text-end"><?php echo rm_money($total); ?></td></tr></tfoot>
    <?php endif; ?>
  </table></div>
</div></div>
<?php
$content = ob_get_clean();
rm_render('Expenses report', $content);
