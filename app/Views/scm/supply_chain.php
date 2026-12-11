<?php
/** @var array $plan @var array $suppliers @var array $batches (dari ScmController::index) */
$urgent = array_filter($plan, fn($r) => $r['priority'] === 0);
$watch = array_filter($plan, fn($r) => $r['priority'] === 1);
$priorityBadge = [0 => ['danger', 'Pesan sekarang'], 1 => ['warning', 'Pantau'], 2 => ['success', 'Aman']];
?>
<div class="page-heading">
  <div>
    <h2>Supply Chain Management</h2>
    <p>Rencana restock dihitung otomatis dari pemakaian <?= ScmModel::USAGE_WINDOW_DAYS ?> hari terakhir, lead time pemasok, stok minimum, reservasi pesanan, dan PO yang masih dalam perjalanan.</p>
  </div>
  <?php if (in_array($user['role'], ['admin','purchasing'], true)): ?><a class="btn btn-primary" href="?page=purchasing">⇄ Buat Purchase Order</a><?php endif; ?>
</div>

<div class="metric-grid">
  <div class="metric-card"><div class="metric-top"><span class="metric-label">Harus dipesan sekarang</span><span class="metric-icon">!</span></div><div class="metric-value"><?= count($urgent) ?></div><div class="metric-foot">Posisi stok ≤ reorder point</div></div>
  <div class="metric-card"><div class="metric-top"><span class="metric-label">Perlu dipantau</span><span class="metric-icon">◔</span></div><div class="metric-value"><?= count($watch) ?></div><div class="metric-foot">Cukup &lt; <?= ScmModel::REVIEW_DAYS ?> hari + lead time</div></div>
  <div class="metric-card"><div class="metric-top"><span class="metric-label">Estimasi belanja restock</span><span class="metric-icon">Rp</span></div><div class="metric-value"><?= money(array_sum(array_column($plan, 'suggested_cost'))) ?></div><div class="metric-foot">Jumlah saran × harga beli terakhir</div></div>
  <div class="metric-card"><div class="metric-top"><span class="metric-label">Pemasok aktif</span><span class="metric-icon">♧</span></div><div class="metric-value"><?= count(array_filter($suppliers, fn($s) => (int)$s['is_active'] === 1)) ?></div><div class="metric-foot">Dinilai dari riwayat PO</div></div>
</div>

<section class="panel table-panel">
  <div class="panel-head"><div><h3>Perencanaan restock (reorder point)</h3><p>ROP = rata-rata pemakaian harian × lead time + stok minimum · Saran pesan = kebutuhan (lead time + <?= ScmModel::REVIEW_DAYS ?> hari) + stok minimum − stok bebas − barang dalam PO</p></div><div class="table-tools"><div class="search-box">⌕ <input data-search-table="#scm-table" placeholder="Cari bahan..."></div></div></div>
  <div class="table-wrap"><table id="scm-table">
    <thead><tr><th>Bahan</th><th>Stok bebas</th><th>Dalam PO</th><th>Pakai/hari</th><th>Lead time</th><th>Reorder point</th><th>Cukup untuk</th><th>Saran pesan</th><th>Status</th></tr></thead>
    <tbody>
    <?php foreach ($plan as $r): [$cls, $label] = $priorityBadge[$r['priority']]; ?>
      <tr>
        <td><span class="td-main"><?= e($r['name']) ?></span><span class="td-sub"><?= e($r['sku']) ?><?= $r['last_supplier'] ? ' · '.e($r['last_supplier']) : '' ?></span></td>
        <td class="number"><?= qty(max(0, $r['free']), 1) ?> <?= e($r['unit']) ?></td>
        <td class="number"><?= qty($r['on_order'], 1) ?></td>
        <td class="number"><?= qty($r['daily_usage'], 2) ?></td>
        <td class="number"><?= qty($r['lead_time'], 1) ?> hari</td>
        <td class="number"><?= qty($r['reorder_point'], 1) ?></td>
        <td class="number"><?= $r['days_cover'] === null ? '<span class="td-sub">belum ada pemakaian</span>' : qty($r['days_cover'], 1).' hari' ?></td>
        <td class="number"><b><?= $r['suggested_qty'] > 0 ? qty($r['suggested_qty'], 0).' '.e($r['unit']) : '—' ?></b><?php if ($r['suggested_qty'] > 0): ?><span class="td-sub"><?= money($r['suggested_cost']) ?></span><?php endif; ?></td>
        <td><span class="badge badge-<?= $cls ?>"><?= $label ?></span></td>
      </tr>
    <?php endforeach; if (!$plan): ?><tr><td colspan="9"><div class="empty-state"><span>❋</span><b>Belum ada bahan aktif</b></div></td></tr><?php endif; ?>
    </tbody>
  </table></div>
</section>

<div class="grid-2">
  <section class="panel table-panel" style="margin-bottom:0">
    <div class="panel-head"><div><h3>Kinerja pemasok</h3><p>Fill rate = jumlah diterima ÷ jumlah dipesan pada PO yang sudah diterima</p></div></div>
    <div class="table-wrap"><table>
      <thead><tr><th>Pemasok</th><th>PO</th><th>Fill rate</th><th>Lead time</th><th>Total belanja</th><th>Utang</th></tr></thead>
      <tbody>
      <?php foreach ($suppliers as $s): $fill = (float)$s['fill_rate']; ?>
        <tr>
          <td><span class="td-main"><?= e($s['name']) ?></span><?php if (!(int)$s['is_active']): ?><span class="td-sub">nonaktif</span><?php endif; ?></td>
          <td class="number"><?= (int)$s['received_count'] ?>/<?= (int)$s['po_count'] ?></td>
          <td><?php if ((int)$s['received_count']): ?><span class="<?= $fill >= 0.95 ? 'stock-good' : 'stock-low' ?>"><?= percent($fill) ?></span><?php else: ?>—<?php endif; ?></td>
          <td class="number"><?= $s['avg_lead_days'] !== null ? qty($s['avg_lead_days'], 1).' hari' : '—' ?></td>
          <td class="number"><?= money($s['total_spend']) ?></td>
          <td class="number"><?= (float)$s['outstanding'] > 0 ? '<span class="stock-low">'.money($s['outstanding']).'</span>' : '—' ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
  </section>

  <section class="panel">
    <div class="panel-head"><div><h3>Umur batch bunga segar (FIFO)</h3><p>Batch tertua dipakai lebih dulu saat produksi</p></div></div>
    <div class="panel-body"><div class="list-stack">
      <?php foreach (array_slice($batches, 0, 8) as $b): $age = (int)$b['age_days']; ?>
        <div class="list-row">
          <div class="list-row-icon">✿</div>
          <div class="list-row-main"><b><?= e($b['name']) ?></b><small><?= e($b['batch_code']) ?> · diterima <?= e(date_label($b['received_at'])) ?></small></div>
          <div class="list-row-value"><span class="<?= $age >= DssModel::FRESH_CRITICAL_DAYS ? 'stock-out' : ($age >= DssModel::FRESH_WARN_DAYS ? 'stock-low' : 'stock-good') ?>"><?= $age ?> hari</span><small><?= qty($b['remaining_qty'], 0) ?> <?= e($b['unit']) ?> tersisa</small></div>
        </div>
      <?php endforeach; if (!$batches): ?><div class="empty-state"><span>✓</span><b>Tidak ada batch bunga segar tersisa</b></div><?php endif; ?>
    </div></div>
  </section>
</div>
