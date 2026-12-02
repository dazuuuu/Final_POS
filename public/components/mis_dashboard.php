<?php
// public/components/mis_dashboard.php — a Sales/Finance MIS-style dashboard:
// KPI row, region/product/staff breakdowns, a profit-share donut, sales vs
// target, and a product list. Include with $M already built (see callers in
// super/recordmgmt/finance-view.php and super/finances/index.php).
//
// Expected $M shape:
//   title, subtitle, period_label, currency
//   kpis: [[label, value, sub, isMoney], ...] (6)
//   bars1: ['label' => title, 'rows' => [[name, value], ...]]   (e.g. region/employee-wise)
//   bars2: ['label' => title, 'rows' => [[name, value], ...]]   (e.g. product/service-wise)
//   donut: ['label' => title, 'rows' => [[name, value], ...]]   (e.g. profit by product)
//   grouped: ['label' => title, 'rows' => [[name, sales, profit], ...]]  (staff/employee-wise)
//   vs_target: ['total' => n, 'target' => n]
//   list: ['label' => title, 'rows' => [[name, value, icon, colorIdx], ...]]
if (!isset($M) || !is_array($M)) return;
$h = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES);
$cur = $M['currency'] ?? 'KES';
$money = fn($v) => $cur . ' ' . number_format((float) $v, 0);
$pal = ['#257de0', '#f47230', '#00b894', '#f2a600', '#ee7fac', '#008a17', '#6a4ce2', '#ec4647'];
?>
<style>
.mis-root{--s1:#257de0;--s2:#f47230;--s3:#00b894;--s4:#f2a600;--s5:#ee7fac;--s6:#008a17;--s7:#6a4ce2;--s8:#ec4647;
  --surf:#fff;--txt:#191919;--txt2:#666;border-radius:16px;overflow:hidden;background:#f4f6fb;}
.mis-head{background:linear-gradient(120deg,#13306b,#1c4fa8 60%,#2766c9);color:#fff;padding:22px 26px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;}
.mis-head h2{font-size:1.35rem;font-weight:800;margin:0;}
.mis-head .sub{font-size:.8rem;opacity:.85;margin-top:2px;}
.mis-head .period{font-size:.72rem;opacity:.85;text-align:right;}
.mis-kpis{display:grid;grid-template-columns:repeat(6,1fr);gap:12px;padding:16px;}
.mis-kpi{background:var(--surf);border-radius:12px;padding:14px;}
.mis-kpi .ic{width:30px;height:30px;border-radius:8px;display:flex;align-items:center;justify-content:center;color:#fff;font-size:.8rem;margin-bottom:8px;}
.mis-kpi .lbl{font-size:.62rem;text-transform:uppercase;letter-spacing:.04em;color:var(--txt2);font-weight:700;}
.mis-kpi .val{font-size:1.05rem;font-weight:800;color:var(--txt);margin-top:2px;}
.mis-kpi .sub{font-size:.72rem;color:#008a17;font-weight:600;margin-top:3px;}
.mis-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:14px;padding:0 16px 16px;}
.mis-card{background:var(--surf);border-radius:12px;padding:16px;}
.mis-card h3{font-size:.82rem;font-weight:700;margin:0 0 12px;color:var(--txt);}
.mis-hbar-row{display:flex;align-items:center;gap:8px;margin-bottom:9px;font-size:.78rem;}
.mis-hbar-name{width:72px;flex-shrink:0;color:var(--txt2);text-align:right;}
.mis-hbar-track{flex:1;background:#eef1f6;border-radius:4px;height:14px;position:relative;}
.mis-hbar-fill{height:100%;border-radius:4px;}
.mis-hbar-val{width:70px;flex-shrink:0;font-weight:700;color:var(--txt);font-size:.74rem;}
.mis-donut-wrap{display:flex;align-items:center;gap:14px;}
.mis-donut{width:110px;height:110px;border-radius:50%;flex-shrink:0;}
.mis-legend{font-size:.72rem;flex:1;}
.mis-legend div{display:flex;align-items:center;gap:6px;margin-bottom:5px;}
.mis-legend .sw{width:9px;height:9px;border-radius:2px;flex-shrink:0;}
.mis-legend .nm{color:var(--txt2);flex:1;}
.mis-legend .pc{font-weight:700;color:var(--txt);}
.mis-target{display:flex;flex-direction:column;align-items:center;justify-content:center;height:100%;}
.mis-target-bars{display:flex;gap:16px;align-items:flex-end;height:120px;margin-top:10px;}
.mis-target-col{display:flex;flex-direction:column;align-items:center;gap:6px;width:60px;}
.mis-target-col .bar{width:36px;border-radius:5px 5px 0 0;}
.mis-target-col .lbl{font-size:.68rem;color:var(--txt2);}
.mis-target-col .val{font-size:.7rem;font-weight:700;color:var(--txt);}
.mis-list-row{display:flex;align-items:center;gap:10px;padding:7px 0;border-bottom:1px solid #f1f3f8;font-size:.82rem;}
.mis-list-row:last-child{border-bottom:0;}
.mis-list-ic{width:26px;height:26px;border-radius:7px;display:flex;align-items:center;justify-content:center;color:#fff;font-size:.72rem;flex-shrink:0;}
.mis-list-name{flex:1;color:var(--txt);}
.mis-list-val{font-weight:700;color:var(--txt);}
@media (max-width:900px){.mis-kpis{grid-template-columns:repeat(2,1fr);}.mis-grid{grid-template-columns:1fr;}}
</style>
<div class="mis-root">
  <div class="mis-head">
    <div><h2><?php echo $h($M['title']); ?></h2><div class="sub"><?php echo $h($M['subtitle'] ?? ''); ?></div></div>
    <div class="period">Period<br><strong><?php echo $h($M['period_label'] ?? ''); ?></strong></div>
  </div>

  <div class="mis-kpis">
    <?php foreach (($M['kpis'] ?? []) as $i => $k): [$lbl, $val, $sub, $isMoney] = $k + [2 => '', 3 => true]; ?>
      <div class="mis-kpi">
        <div class="ic" style="background:<?php echo $pal[$i % 8]; ?>"><i class="fas fa-circle" style="font-size:.5rem"></i></div>
        <div class="lbl"><?php echo $h($lbl); ?></div>
        <div class="val"><?php echo $isMoney ? $money($val) : (is_numeric($val) ? number_format((float) $val, $val == (int) $val ? 0 : 1) : $h($val)); ?></div>
        <?php if ($sub !== ''): ?><div class="sub"><i class="fas fa-arrow-up"></i> <?php echo $h($sub); ?></div><?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div>

  <div class="mis-grid">
    <?php foreach ([$M['bars1'] ?? null, $M['bars2'] ?? null] as $bi => $b): if (!$b) continue;
      $max = max(1, (float) max(array_column($b['rows'], 1) ?: [0])); ?>
      <div class="mis-card">
        <h3><?php echo $h($b['label']); ?></h3>
        <?php foreach ($b['rows'] as $i => $r): [$name, $val] = $r; ?>
          <div class="mis-hbar-row">
            <div class="mis-hbar-name"><?php echo $h($name); ?></div>
            <div class="mis-hbar-track"><div class="mis-hbar-fill" style="width:<?php echo round($val / $max * 100); ?>%;background:<?php echo $pal[$i % 8]; ?>"></div></div>
            <div class="mis-hbar-val"><?php echo $money($val); ?></div>
          </div>
        <?php endforeach; ?>
        <?php if (!$b['rows']): ?><p class="small text-muted mb-0">No data in this period.</p><?php endif; ?>
      </div>
    <?php endforeach; ?>

    <?php if (!empty($M['donut'])): $d = $M['donut']; $tot = max(0.0001, array_sum(array_column($d['rows'], 1))); $acc = 0; $segs = []; ?>
      <div class="mis-card">
        <h3><?php echo $h($d['label']); ?></h3>
        <div class="mis-donut-wrap">
          <?php foreach ($d['rows'] as $i => $r) { $pct = $r[1] / $tot * 100; $segs[] = $pal[$i % 8] . ' ' . round($acc, 2) . '% ' . round($acc + $pct, 2) . '%'; $acc += $pct; } ?>
          <div class="mis-donut" style="background:conic-gradient(<?php echo implode(',', $segs); ?>);mask:radial-gradient(farthest-side,transparent 60%,#000 61%);-webkit-mask:radial-gradient(farthest-side,transparent 60%,#000 61%);"></div>
          <div class="mis-legend">
            <?php foreach ($d['rows'] as $i => $r): ?>
              <div><span class="sw" style="background:<?php echo $pal[$i % 8]; ?>"></span><span class="nm"><?php echo $h($r[0]); ?></span><span class="pc"><?php echo round($r[1] / $tot * 100, 1); ?>%</span></div>
            <?php endforeach; ?>
            <?php if (!$d['rows']): ?><p class="small text-muted mb-0">No data.</p><?php endif; ?>
          </div>
        </div>
      </div>
    <?php endif; ?>

    <?php if (!empty($M['grouped'])): $g = $M['grouped']; $gmax = max(1, (float) max(array_merge(array_column($g['rows'], 1), array_column($g['rows'], 2)) ?: [0])); ?>
      <div class="mis-card">
        <h3><?php echo $h($g['label']); ?></h3>
        <div style="display:flex;gap:4px;font-size:.68rem;color:var(--txt2);margin-bottom:8px;"><span><span class="sw" style="display:inline-block;width:8px;height:8px;background:<?php echo $pal[0]; ?>;border-radius:2px;"></span> Sales</span><span style="margin-left:10px"><span class="sw" style="display:inline-block;width:8px;height:8px;background:<?php echo $pal[1]; ?>;border-radius:2px;"></span> Profit/commission</span></div>
        <?php foreach ($g['rows'] as $r): [$name, $sales, $profit] = $r; ?>
          <div class="mis-hbar-row" style="flex-direction:column;align-items:stretch;gap:2px;">
            <div style="display:flex;justify-content:space-between;font-size:.74rem;"><span><?php echo $h($name); ?></span></div>
            <div class="mis-hbar-track" style="margin:1px 0;"><div class="mis-hbar-fill" style="width:<?php echo round($sales / $gmax * 100); ?>%;background:<?php echo $pal[0]; ?>"></div></div>
            <div class="mis-hbar-track"><div class="mis-hbar-fill" style="width:<?php echo round($profit / $gmax * 100); ?>%;background:<?php echo $pal[1]; ?>"></div></div>
          </div>
        <?php endforeach; ?>
        <?php if (!$g['rows']): ?><p class="small text-muted mb-0">No data in this period.</p><?php endif; ?>
      </div>
    <?php endif; ?>

    <?php if (!empty($M['vs_target'])): $vt = $M['vs_target']; $vmax = max(1, (float) max($vt['total'], $vt['target'])); ?>
      <div class="mis-card">
        <h3>Total vs target</h3>
        <div class="mis-target">
          <div class="mis-target-bars">
            <div class="mis-target-col"><div class="bar" style="height:<?php echo round($vt['total'] / $vmax * 110); ?>px;background:<?php echo $pal[0]; ?>"></div><div class="val"><?php echo $money($vt['total']); ?></div><div class="lbl">Total</div></div>
            <div class="mis-target-col"><div class="bar" style="height:<?php echo round($vt['target'] / $vmax * 110); ?>px;background:<?php echo $pal[1]; ?>"></div><div class="val"><?php echo $money($vt['target']); ?></div><div class="lbl">Target</div></div>
          </div>
        </div>
      </div>
    <?php endif; ?>

    <?php if (!empty($M['list'])): $l = $M['list']; ?>
      <div class="mis-card">
        <h3><?php echo $h($l['label']); ?></h3>
        <?php foreach ($l['rows'] as $i => $r): [$name, $val, $icon] = $r + [2 => 'fa-box']; ?>
          <div class="mis-list-row">
            <div class="mis-list-ic" style="background:<?php echo $pal[$i % 8]; ?>"><i class="fas <?php echo $h($icon); ?>"></i></div>
            <div class="mis-list-name"><?php echo $h($name); ?></div>
            <div class="mis-list-val"><?php echo $money($val); ?></div>
          </div>
        <?php endforeach; ?>
        <?php if (!$l['rows']): ?><p class="small text-muted mb-0">No data.</p><?php endif; ?>
      </div>
    <?php endif; ?>
  </div>
</div>
