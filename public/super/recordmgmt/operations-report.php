<?php
// public/super/recordmgmt/operations-report.php — every operation recorded,
// editable (adjust the amount, or delete a mistake) with a totals row, PDF
// and Excel export, and a calendar range: one day, a month, a year, or any
// custom range.
require_once __DIR__ . '/_common.php';
rm_require($money || $canOperate);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = $_POST['act'] ?? '';
    if ($act === 'edit' && $isOwner) {
        $res = $RM->editOperationAmount((int) ($_POST['id'] ?? 0), (float) ($_POST['amount'] ?? 0));
        $_SESSION['flash'][$res['ok'] ? 'success' : 'error'] = $res['ok'] ? 'Amount updated.' : $res['error'];
    } elseif ($act === 'delete' && $isOwner) {
        $res = $RM->deleteRecords('operations', [(int) ($_POST['id'] ?? 0)]);
        $ok = ($res['removed'] ?? 0) > 0;
        $_SESSION['flash'][$ok ? 'success' : 'error'] = $ok ? 'Record deleted.' : 'Could not delete that record.';
    }
    header('Location: ' . public_url('super/recordmgmt/operations-report.php') . '?' . http_build_query($_GET));
    exit;
}

$view = $_GET['view'] ?? 'day';
$view = in_array($view, ['day', 'month', 'year', 'range'], true) ? $view : 'day';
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

$ops = $RM->operations($from, $to);
$totals = ['amount' => 0, 'product_cost' => 0, 'net_amount' => 0, 'commission' => 0];
foreach ($ops as $o) {
    $totals['amount'] += (float) $o['amount'];
    $totals['product_cost'] += (float) $o['product_cost'];
    $totals['net_amount'] += (float) $o['net_amount'];
    $totals['commission'] += (float) $o['commission'];
}

if (!empty($_GET['excel']) || !empty($_GET['pdf'])) {
    $rows = array_map(fn($o) => [
        $o['created_at'], $o['first_name'] . ' ' . $o['last_name'], $o['service_name'],
        round((float) $o['amount'], 2), round((float) $o['product_cost'], 2), round((float) $o['net_amount'], 2),
        round((float) $o['commission'], 2), $o['payment_mode'],
    ], $ops);
    $rows[] = ['', '', 'TOTAL', round($totals['amount'], 2), round($totals['product_cost'], 2), round($totals['net_amount'], 2), round($totals['commission'], 2), ''];
    $sheet = ['Operations' => [
        'headers' => ['Date/time', 'Employee', 'Service', 'Amount', 'Products', 'Net', 'Commission', 'Mode'],
        'rows' => $rows, 'money' => [3, 4, 5, 6],
    ]];
    $file = 'operations-report_' . date('Y-m-d', strtotime($from)) . '_' . date('Y-m-d', strtotime($to));
    if (!empty($_GET['pdf'])) {
        PdfExport::download($file . '.pdf', 'Operations report', date('j M Y', strtotime($from)) . ' – ' . date('j M Y', strtotime($to)), $sheet);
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

<div class="card border-0 shadow-sm" style="border-radius:14px;"><div class="card-body p-4">
  <h2 class="h6 fw-bold mb-3">Operations — <?php echo date('j M Y', strtotime($from)); ?><?php echo $from !== $to ? ' – ' . date('j M Y', strtotime($to)) : ''; ?> <span class="badge bg-light text-dark"><?php echo count($ops); ?></span></h2>
  <div class="table-responsive"><table class="table align-middle">
    <thead><tr><th>Time</th><th>Employee</th><th>Service</th><th class="text-end">Amount</th><th class="text-end">Products</th><th class="text-end">Net</th><th class="text-end">Commission</th><th>Mode</th><?php if ($isOwner): ?><th></th><?php endif; ?></tr></thead>
    <tbody>
    <?php foreach ($ops as $o): ?>
      <tr>
        <td class="small"><?php echo date('j M, H:i', strtotime($o['created_at'])); ?></td>
        <td><?php echo rm_h($o['first_name'] . ' ' . $o['last_name']); ?></td>
        <td><?php echo rm_h($o['service_name']); ?></td>
        <td class="text-end">
          <?php if ($isOwner): ?>
          <form method="post" class="d-flex gap-1 justify-content-end align-items-center" onsubmit="return confirm('Change this amount?');">
            <?php foreach ($_GET as $k => $v): ?><input type="hidden" name="<?php echo rm_h($k); ?>" value="<?php echo rm_h($v); ?>"><?php endforeach; ?>
            <input type="hidden" name="act" value="edit"><input type="hidden" name="id" value="<?php echo (int) $o['id']; ?>">
            <input type="number" step="0.01" name="amount" value="<?php echo (float) $o['amount']; ?>" class="form-control form-control-sm" style="width:90px">
            <button class="btn btn-sm btn-outline-primary" title="Save"><i class="fa fa-check"></i></button>
          </form>
          <?php else: ?><?php echo rm_money($o['amount']); ?><?php endif; ?>
        </td>
        <td class="text-end"><?php echo rm_money($o['product_cost']); ?></td>
        <td class="text-end"><?php echo rm_money($o['net_amount']); ?></td>
        <td class="text-end text-success fw-semibold"><?php echo rm_money($o['commission']); ?></td>
        <td class="small"><?php echo $o['payment_mode'] === 'mpesa' ? 'M-Pesa' : 'Cash'; ?></td>
        <?php if ($isOwner): ?>
        <td>
          <form method="post" onsubmit="return confirm('Delete this operation? The employee\'s owed balance is adjusted back.');">
            <?php foreach ($_GET as $k => $v): ?><input type="hidden" name="<?php echo rm_h($k); ?>" value="<?php echo rm_h($v); ?>"><?php endforeach; ?>
            <input type="hidden" name="act" value="delete"><input type="hidden" name="id" value="<?php echo (int) $o['id']; ?>">
            <button class="btn btn-sm btn-outline-danger"><i class="fa fa-trash"></i></button>
          </form>
        </td>
        <?php endif; ?>
      </tr>
    <?php endforeach; ?>
    <?php if (!$ops): ?><tr><td colspan="9" class="text-center text-muted py-4">Nothing recorded in this period.</td></tr><?php endif; ?>
    </tbody>
    <?php if ($ops): ?>
    <tfoot>
      <tr class="table-light fw-bold">
        <td colspan="3">Total</td>
        <td class="text-end"><?php echo rm_money($totals['amount']); ?></td>
        <td class="text-end"><?php echo rm_money($totals['product_cost']); ?></td>
        <td class="text-end"><?php echo rm_money($totals['net_amount']); ?></td>
        <td class="text-end text-success"><?php echo rm_money($totals['commission']); ?></td>
        <td colspan="<?php echo $isOwner ? 2 : 1; ?>"></td>
      </tr>
    </tfoot>
    <?php endif; ?>
  </table></div>
</div></div>
<?php
$content = ob_get_clean();
rm_render('Operations report', $content);
