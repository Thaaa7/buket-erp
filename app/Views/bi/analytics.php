<?php
/** @var array $kpi @var array $trend @var array $topProducts @var array $materialUsage @var array $orderMix @var string $from @var string $to (dari BiController::index) */
$maxTrend = max(1, ...array_column($trend, 'sales'), ...array_column($trend, 'cash'));
$maxProduct = max(1, ...array_map('floatval', array_column($topProducts, 'revenue') ?: [0]));
$maxMaterial = max(1, ...array_map('floatval', array_column($materialUsage, 'cost') ?: [0]));
$totalMix = max(1, array_sum(array_column($orderMix, 'n')));
?>
<div class="page-heading">
  <div>
    <h2>Business Intelligence</h2>
    <p>Ringkasan kinerja dari data transaksi: penjualan, kas, HPP, susut, dan loyalitas pelanggan. Periode <?= e(date('d M Y', strtotime($from))) ?> – <?= e(date('d M Y', strtotime($to))) ?>.</p>
  </div>
  <form class="filters" method="get">
    <input type="hidden" name="page" value="analytics">
    <input type="date" name="from" value="<?= e($from) ?>" aria-label="Dari tanggal">
    <input type="date" name="to" value="<?= e($to) ?>" aria-label="Sampai tanggal">
    <button class="btn btn-primary btn-sm">Terapkan</button>
  </form>
</div>

<div class="metric-grid">
  <div class="metric-card"><div class="metric-top"><span class="metric-label">Nilai pesanan</span><span class="metric-icon">Rp</span></div><div class="metric-value"><?= money($kpi['sales']) ?></div><div class="metric-foot"><strong><?= $kpi['orders'] ?></strong> pesanan · rata-rata <?= money($kpi['aov']) ?></div></div>
  <div class="metric-card"><div class="metric-top"><span class="metric-label">Kas masuk terverifikasi</span><span class="metric-icon">↓</span></div><div class="metric-value"><?= money($kpi['cash_in']) ?></div><div class="metric-foot">Biaya operasional <?= money($kpi['expense']) ?></div></div>
  <div class="metric-card"><div class="metric-top"><span class="metric-label">Margin kotor</span><span class="metric-icon">%</span></div><div class="metric-value"><?= percent($kpi['gross_margin'], 1) ?></div><div class="metric-foot">HPP bahan <?= money($kpi['cogs']) ?> (pesanan selesai produksi)</div></div>
  <div class="metric-card"><div class="metric-top"><span class="metric-label">Susut bahan</span><span class="metric-icon">✿</span></div><div class="metric-value"><?= percent($kpi['waste_rate'], 1) ?></div><div class="metric-foot"><?= money($kpi['waste_cost']) ?> · repeat order <strong><?= percent($kpi['repeat_rate']) ?></strong></div></div>
</div>

<div class="grid-2">
  <section class="panel">
    <div class="panel-head"><div><h3>Tren 6 bulan</h3><p>Nilai pesanan (hijau tua) vs kas masuk (hijau muda)</p></div></div>
    <div class="panel-body">
      <div class="chart-area">
        <?php foreach ($trend as $t): ?>
          <div class="chart-col" title="<?= e($t['label']) ?>: pesanan <?= e(money($t['sales'])) ?>, kas <?= e(money($t['cash'])) ?>">
            <div style="display:flex;gap:3px;align-items:flex-end;height:100%;width:100%;justify-content:center">
              <div class="chart-bar highlight" style="height:<?= round($t['sales'] / $maxTrend * 100) ?>%;width:42%"></div>
              <div class="chart-bar" style="height:<?= round($t['cash'] / $maxTrend * 100) ?>%;width:42%"></div>
            </div>
            <span class="chart-label"><?= e($t['label']) ?></span>
          </div>
        <?php endforeach; ?>
      </div>
      <div class="mini-list" style="margin-top:12px">
        <?php foreach ($trend as $t): ?><div class="mini-row"><span><?= e($t['label']) ?> · <?= $t['orders'] ?> pesanan</span><strong><?= money($t['sales']) ?></strong></div><?php endforeach; ?>
      </div>
    </div>
  </section>

  <section class="panel">
    <div class="panel-head"><div><h3>Komposisi status pesanan</h3><p>Pesanan yang dibuat dalam periode</p></div></div>
    <div class="panel-body"><div class="list-stack">
      <?php foreach ($orderMix as $m): ?>
        <div><div class="mini-row" style="border:0;padding-bottom:0"><span><span class="badge badge-<?= e(status_class($m['order_status'])) ?>"><?= e(status_label($m['order_status'])) ?></span></span><strong><?= (int)$m['n'] ?> · <?= percent((int)$m['n'] / $totalMix) ?></strong></div><div class="progress"><span style="width:<?= round((int)$m['n'] / $totalMix * 100) ?>%"></span></div></div>
      <?php endforeach; if (!$orderMix): ?><div class="empty-state"><span>▤</span><b>Belum ada pesanan di periode ini</b></div><?php endif; ?>
    </div></div>
  </section>
</div>

<div class="grid-2">
  <section class="panel">
    <div class="panel-head"><div><h3>Produk terlaris</h3><p>Berdasarkan nilai penjualan</p></div></div>
    <div class="panel-body"><div class="list-stack">
      <?php foreach ($topProducts as $p): ?>
        <div><div class="mini-row" style="border:0;padding-bottom:0"><span><?= e($p['name']) ?> · <?= (int)$p['qty'] ?> buket</span><strong><?= money($p['revenue']) ?></strong></div><div class="progress"><span style="width:<?= round((float)$p['revenue'] / $maxProduct * 100) ?>%"></span></div></div>
      <?php endforeach; if (!$topProducts): ?><div class="empty-state"><span>❀</span><b>Belum ada penjualan</b></div><?php endif; ?>
    </div></div>
  </section>

  <section class="panel">
    <div class="panel-head"><div><h3>Biaya bahan terbesar</h3><p>Pemakaian aktual + susut saat produksi</p></div></div>
    <div class="panel-body"><div class="list-stack">
      <?php foreach ($materialUsage as $m): ?>
        <div><div class="mini-row" style="border:0;padding-bottom:0"><span><?= e($m['name']) ?> · <?= qty($m['used'], 0) ?> <?= e($m['unit']) ?><?= (float)$m['wasted'] > 0 ? ' (+'.qty($m['wasted'], 0).' susut)' : '' ?></span><strong><?= money($m['cost']) ?></strong></div><div class="progress"><span style="width:<?= round((float)$m['cost'] / $maxMaterial * 100) ?>%;background:#cda56a"></span></div></div>
      <?php endforeach; if (!$materialUsage): ?><div class="empty-state"><span>▦</span><b>Belum ada produksi selesai</b></div><?php endif; ?>
    </div></div>
  </section>
</div>
