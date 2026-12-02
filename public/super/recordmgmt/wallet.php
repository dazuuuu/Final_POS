<?php
// public/super/recordmgmt/wallet.php — every employee's (and admin's) wallet:
// commission owed, any advance/loan outstanding, give a new advance, and
// repay one in full or by instalment. A repayment reduces net expenses
// straight away (see RecordMgmtModel::repayAdvance).
require_once __DIR__ . '/_common.php';
$canWallet = $isOwner || TenantContext::can(Capabilities::RM_WALLET);
rm_require($canWallet);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = $_POST['act'] ?? '';
    if ($act === 'give') {
        $type = in_array($_POST['borrower_type'] ?? '', ['admin', 'cashier'], true) ? $_POST['borrower_type'] : 'employee';
        $empId = null; $userId = null; $name = '';
        if ($type === 'employee') {
            $emp = $RM->employee((int) ($_POST['employee_id'] ?? 0));
            if ($emp) { $empId = (int) $emp['id']; $name = rm_name($emp); }
        } elseif ($type === 'admin') {
            foreach ($RM->adminUsers() as $a) { if ((int) $a['id'] === (int) ($_POST['user_id'] ?? 0)) { $userId = (int) $a['id']; $name = $a['username']; } }
        } else {
            foreach ($RM->cashierUsers() as $c) { if ((int) $c['id'] === (int) ($_POST['cashier_id'] ?? 0)) { $userId = (int) $c['id']; $name = $c['username']; } }
        }
        if ($name === '') {
            $_SESSION['flash']['error'] = 'Choose who the advance is for.';
        } else {
            $res = $RM->giveAdvance($type, $empId, $userId, $name, (float) ($_POST['amount'] ?? 0), trim((string) ($_POST['reason'] ?? '')));
            $_SESSION['flash'][$res['ok'] ? 'success' : 'error'] = $res['ok'] ? "Advance recorded for $name — it now shows under Expenses." : $res['error'];
        }
    } elseif ($act === 'repay') {
        $res = $RM->repayAdvance((int) ($_POST['advance_id'] ?? 0), (float) ($_POST['amount'] ?? 0), ($_POST['method'] ?? 'cash') === 'mpesa' ? 'mpesa' : 'cash');
        $_SESSION['flash'][$res['ok'] ? 'success' : 'error'] = $res['ok'] ? 'Repayment recorded.' : $res['error'];
    }
    header('Location: ' . public_url('super/recordmgmt/wallet.php'));
    exit;
}

$employees = $RM->employees();
$admins = $RM->adminUsers();
$cashiers = $RM->cashierUsers();
$advances = $RM->advances(true); // outstanding only
$allAdvances = $RM->advances();
$totalOwed = array_sum(array_column($employees, 'owed'));
$totalOutstanding = array_sum(array_column($advances, 'balance'));

ob_start();
?>
<div class="row g-3 mb-4">
  <div class="col-6 col-md-3"><div class="card border-0 shadow-sm p-3" style="border-radius:14px;"><div class="small text-muted">Commission owed (all)</div><div class="h5 fw-bold mb-0"><?php echo rm_money($totalOwed); ?></div></div></div>
  <div class="col-6 col-md-3"><div class="card border-0 shadow-sm p-3" style="border-radius:14px;"><div class="small text-muted">Advances outstanding</div><div class="h5 fw-bold text-danger mb-0"><?php echo rm_money($totalOutstanding); ?></div></div></div>
</div>

<div class="row g-4">
  <div class="col-12 col-lg-5">
    <div class="card border-0 shadow-sm mb-3" style="border-radius:14px;"><div class="card-body p-4">
      <h2 class="h6 fw-bold mb-3">Give an advance / loan</h2>
      <form method="post">
        <input type="hidden" name="act" value="give">
        <label class="form-label small mb-1">Who is it for?</label>
        <select class="form-select mb-2" name="borrower_type" id="wBorrowerType" onchange="document.getElementById('wEmp').style.display=this.value==='employee'?'':'none';document.getElementById('wAdm').style.display=this.value==='admin'?'':'none';document.getElementById('wCsh').style.display=this.value==='cashier'?'':'none';">
          <option value="employee">An employee</option>
          <option value="cashier">Cashier (staff login)</option>
          <option value="admin">Admin / owner</option>
        </select>
        <div id="wEmp" class="mb-2">
          <select class="form-select" name="employee_id">
            <?php foreach ($employees as $e): ?><option value="<?php echo (int) $e['id']; ?>"><?php echo rm_h(rm_name($e)); ?></option><?php endforeach; ?>
          </select>
        </div>
        <div id="wCsh" class="mb-2" style="display:none">
          <select class="form-select" name="cashier_id">
            <?php foreach ($cashiers as $c): ?><option value="<?php echo (int) $c['id']; ?>"><?php echo rm_h($c['username']); ?></option><?php endforeach; ?>
            <?php if (!$cashiers): ?><option value="">No cashier logins yet</option><?php endif; ?>
          </select>
        </div>
        <div id="wAdm" class="mb-2" style="display:none">
          <select class="form-select" name="user_id">
            <?php foreach ($admins as $a): ?><option value="<?php echo (int) $a['id']; ?>"><?php echo rm_h($a['username']); ?></option><?php endforeach; ?>
          </select>
        </div>
        <label class="form-label small mb-1">Amount</label>
        <input type="number" step="0.01" name="amount" class="form-control mb-2" required>
        <label class="form-label small mb-1">Reason <span class="text-muted">(optional)</span></label>
        <input type="text" name="reason" class="form-control mb-3">
        <button class="btn btn-primary w-100">Give advance</button>
      </form>
    </div></div>
  </div>

  <div class="col-12 col-lg-7">
    <div class="card border-0 shadow-sm mb-3" style="border-radius:14px;"><div class="card-body p-4">
      <h2 class="h6 fw-bold mb-3">Outstanding advances</h2>
      <?php if (!$advances): ?><p class="small text-muted mb-0">Nothing currently owed back to the company.</p><?php endif; ?>
      <?php foreach ($advances as $a): ?>
        <div class="border rounded-3 p-3 mb-2">
          <div class="d-flex justify-content-between align-items-start">
            <div>
              <div class="fw-semibold"><?php echo rm_h($a['borrower_name']); ?> <span class="badge bg-light text-dark"><?php echo ['admin' => 'Admin', 'cashier' => 'Cashier'][$a['borrower_type']] ?? 'Employee'; ?></span></div>
              <div class="small text-muted"><?php echo rm_h($a['reason'] ?? ''); ?> · given <?php echo date('j M Y', strtotime($a['created_at'])); ?></div>
            </div>
            <div class="text-end">
              <div class="small text-muted">of <?php echo rm_money($a['amount']); ?></div>
              <div class="fw-bold text-danger"><?php echo rm_money($a['balance']); ?> left</div>
            </div>
          </div>
          <form method="post" class="d-flex gap-2 mt-2">
            <input type="hidden" name="act" value="repay"><input type="hidden" name="advance_id" value="<?php echo (int) $a['id']; ?>">
            <input type="number" step="0.01" name="amount" class="form-control form-control-sm" placeholder="Amount paid" value="<?php echo (float) $a['balance']; ?>" style="max-width:140px" required>
            <select name="method" class="form-select form-select-sm" style="max-width:110px"><option value="cash">Cash</option><option value="mpesa">M-Pesa</option></select>
            <button class="btn btn-sm btn-success">Record repayment</button>
          </form>
        </div>
      <?php endforeach; ?>
    </div></div>

    <div class="card border-0 shadow-sm" style="border-radius:14px;"><div class="card-body p-4">
      <h2 class="h6 fw-bold mb-3">Employee commission balances</h2>
      <div class="table-responsive"><table class="table table-sm align-middle">
        <thead><tr><th>Employee</th><th class="text-end">Owed</th></tr></thead>
        <tbody>
        <?php foreach ($employees as $e): ?><tr><td><?php echo rm_h(rm_name($e)); ?></td><td class="text-end"><?php echo rm_money($e['owed']); ?></td></tr><?php endforeach; ?>
        </tbody>
      </table></div>
    </div></div>
  </div>
</div>
<?php
$content = ob_get_clean();
rm_render('Wallet', $content);
