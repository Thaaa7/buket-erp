<?php
/** @var array $restock @var float $restock_budget @var array $products @var array $freshness @var array $customers (dari DssController::index) */
$levelBadge = [0 => 'danger', 1 => 'warning', 2 => 'success'];
$actionCount = count(array_filter($restock, fn($r) => $r['priority'] === 0))
    + count(array_filter($products, fn($p) => $p['level'] === 0))
    + count(array_filter($freshness, fn($f) => $f['level'] === 0));
?>
<div class="page-heading">
  <div>
    <h2>Decision Support System</h2>
    <p>Rekomendasi berbasis aturan yang menggabungkan data SCM (stok &amp; pemasok), CRM (pelanggan), dan BI (penjualan &amp; HPP). Sistem memberi saran; keputusan akhir tetap di tangan pemilik.</p>
  </div>
</div>

<div class="metric-grid">
  <div class="metric-card"><div class="metric-top"><span class="metric-label">Perlu tindakan segera</span><span class="metric-icon">!</span></div><div class="metric-value"><?= $actionCount ?></div><div class="metric-foot">Restock, harga, dan bunga menua</div></div>
  <div class="metric-card"><div class="metric-top"><span class="metric-label">Anggaran restock</span><span class="metric-icon">Rp</span></div><div class="metric-value"><?= money($restock_budget) ?></div><div class="metric-foot"><?= count($restock) ?> bahan disarankan dibeli</div></div>
  <div class="metric-card"><div class="metric-top"><span class="metric-label">Nilai bunga berisiko layu</span><span class="metric-icon">✿</span></div><div class="metric-value"><?= money(array_sum(array_column($freshness, 'value_at_risk'))) ?></div><div class="metric-foot">Batch berumur ≥ <?= DssModel::FRESH_WARN_DAYS ?> hari</div></div>
  <div class="metric-card"><div class="metric-top"><span class="metric-label">Produk dengan rekomendasi</span><span class="metric-icon">❀</span></div><div class="metric-value"><?= count(array_filter($products, fn($p) => $p['level'] < 2)) ?></div><div class="metric-foot">Target margin <?= percent(DssModel::TARGET_MARGIN) ?></div></div>
</div>

<section class="panel table-panel">
  <div class="panel-head"><div><h3>1 · Keputusan pembelian bahan</h3><p>Dari perhitungan reorder point SCM. Urut dari yang paling mendesak.</p></div><a class="text-link" href="?page=supply_chain">Detail perhitungan →</a></div>
  <div class="table-wrap"><table>
    <thead><tr><th>Bahan</th><th>Stok bebas</th><th>Cukup untuk</th><th>Beli</th><th>Estimasi biaya</th><th>Pemasok terakhir</th><th>Keputusan</th></tr></thead>
    <tbody>
    <?php foreach ($restock as $r): ?>
      <tr>
        <td class="td-main"><?= e($r['name']) ?></td>
        <td class="number"><?= qty(max(0, $r['free']), 1) ?> <?= e($r['unit']) ?></td>
        <td class="number"><?= $r['days_cover'] === null ? '—' : qty($r['days_cover'], 1).' hari' ?></td>
        <td class="number"><b><?= qty($r['suggested_qty'], 0) ?> <?= e($r['unit']) ?></b></td>
        <td class="number"><?= money($r['suggested_cost']) ?></td>
        <td><?= e($r['last_supplier'] ?: '—') ?></td>
        <td><span class="badge badge-<?= $r['priority'] === 0 ? 'danger' : 'warning' ?>"><?= $r['priority'] === 0 ? 'Beli hari ini' : 'Siapkan PO minggu ini' ?></span></td>
      </tr>
    <?php endforeach; if (!$restock): ?><tr><td colspan="7"><div class="empty-state"><span>✓</span><b>Semua stok aman</b><p>Tidak ada bahan yang perlu dibeli saat ini.</p></div></td></tr><?php endif; ?>
    </tbody>
  </table></div>
</section>

<section class="panel table-panel">
  <div class="panel-head"><div><h3>2 · Keputusan harga &amp; produk</h3><p>HPP dihitung dari resep BOM × harga beli bahan terkini. Penjualan = 90 hari terakhir.</p></div></div>
  <div class="table-wrap"><table>
    <thead><tr><th>Produk</th><th>Harga jual</th><th>HPP bahan</th><th>Margin</th><th>Terjual 90 hr</th><th>Rekomendasi</th></tr></thead>
    <tbody>
    <?php foreach ($products as $p): ?>
      <tr>
        <td><span class="td-main"><?= e($p['name']) ?></span><span class="td-sub"><?= e($p['sku']) ?></span></td>
        <td class="number"><?= money($p['sale_price']) ?><?php if ($p['suggested_price']): ?><span class="td-sub">Saran <?= money($p['suggested_price']) ?></span><?php endif; ?></td>
        <td class="number"><?= money($p['bom_cost']) ?></td>
        <td class="number"><span class="<?= $p['margin'] !== null && $p['margin'] < DssModel::MIN_MARGIN ? 'stock-out' : 'stock-good' ?>"><?= percent($p['margin'], 1) ?></span></td>
        <td class="number"><?= qty($p['sold_90d'], 0) ?></td>
        <td><span class="badge badge-<?= $levelBadge[$p['level']] ?>"><?= e($p['decision']) ?></span><span class="td-sub" style="white-space:normal;max-width:320px"><?= e($p['reason']) ?></span></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</section>

<div class="grid-2">
  <section class="panel">
    <div class="panel-head"><div><h3>3 · Bunga segar yang menua</h3><p>Pakai lebih dulu agar tidak menjadi susut</p></div></div>
    <div class="panel-body"><div class="list-stack">
      <?php foreach ($freshness as $f): ?>
        <div class="list-row">
          <div class="list-row-icon">✿</div>
          <div class="list-row-main"><b><?= e($f['name']) ?> · <?= (int)$f['age_days'] ?> hari</b><small><?= e($f['decision']) ?></small></div>
          <div class="list-row-value"><span class="badge badge-<?= $levelBadge[$f['level']] ?>"><?= qty($f['remaining_qty'], 0) ?> <?= e($f['unit']) ?></span><small><?= money($f['value_at_risk']) ?></small></div>
        </div>
      <?php endforeach; if (!$freshness): ?><div class="empty-state"><span>✓</span><b>Semua batch masih segar</b></div><?php endif; ?>
    </div></div>
  </section>

  <section class="panel">
    <div class="panel-head"><div><h3>4 · Pelanggan yang perlu dihubungi</h3><p>Dari segmentasi RFM CRM</p></div><a class="text-link" href="?page=crm">Buka CRM →</a></div>
    <div class="panel-body"><div class="list-stack">
      <?php foreach ($customers as $c): ?>
        <div class="list-row">
          <div class="list-row-icon">♡</div>
          <div class="list-row-main"><b><?= e($c['name']) ?></b><small><?= e(CrmModel::SEGMENTS[$c['segment']][1]) ?></small></div>
          <div class="list-row-value"><span class="badge badge-<?= CrmModel::SEGMENTS[$c['segment']][2] ?>"><?= e($c['segment']) ?></span><small><?= money($c['monetary']) ?></small></div>
        </div>
      <?php endforeach; if (!$customers): ?><div class="empty-state"><span>♙</span><b>Belum ada pelanggan prioritas</b><p>Muncul setelah ada riwayat pesanan.</p></div><?php endif; ?>
    </div></div>
  </section>
</div>
