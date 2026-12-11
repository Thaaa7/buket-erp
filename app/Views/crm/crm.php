<?php
/** @var array $customers @var array $summary @var array $followups @var ?array $profile @var string $segmentFilter (dari CrmController::index) */
$segments = CrmModel::SEGMENTS;
$today = date('Y-m-d');
?>
<div class="page-heading">
  <div>
    <h2>Customer Relationship Management</h2>
    <p>Pelanggan dikelompokkan dengan analisis RFM: <b>R</b>ecency (kapan terakhir beli), <b>F</b>requency (berapa kali beli), <b>M</b>onetary (total belanja). Setiap segmen punya tindakan yang disarankan.</p>
  </div>
  <a class="btn btn-outline" href="?page=customers">♙ Kelola data pelanggan</a>
</div>

<div class="metric-grid">
  <?php foreach (['Champion','Pelanggan Setia','Berisiko Hilang','Prospek'] as $seg): ?>
    <a class="metric-card" href="?page=crm&segment=<?= urlencode($seg) ?>">
      <div class="metric-top"><span class="metric-label"><?= e($seg) ?></span><span class="badge badge-<?= $segments[$seg][2] ?>"><?= $summary[$seg]['count'] ?></span></div>
      <div class="metric-value"><?= money($summary[$seg]['monetary']) ?></div>
      <div class="metric-foot"><?= e($segments[$seg][1]) ?></div>
    </a>
  <?php endforeach; ?>
</div>

<?php if ($profile): ?>
<section class="panel form-panel" style="margin-bottom:20px">
  <div class="order-detail-head">
    <div><div class="order-number"><?= e($profile['name']) ?></div><div class="order-meta"><?= e($profile['phone'] ?: '—') ?> · <?= e($profile['email'] ?: '—') ?> · <?= e($profile['address'] ?: '—') ?></div></div>
    <a class="btn btn-outline btn-sm" href="?page=crm">Tutup profil</a>
  </div>
  <div class="split-section" style="margin-top:0">
    <div>
      <h4 class="section-mini-title">Riwayat pesanan</h4>
      <div class="mini-list">
        <?php foreach ($profile['orders'] as $o): ?>
          <div class="mini-row"><span><a class="text-link" href="?page=orders&view=<?= (int)$o['id'] ?>"><?= e($o['order_number']) ?></a> · <?= e($o['items']) ?><span class="td-sub"><?= e(date_label($o['created_at'])) ?> · <?= e(status_label($o['order_status'])) ?></span></span><strong><?= money($o['total_amount']) ?></strong></div>
        <?php endforeach; if (!$profile['orders']): ?><div class="td-sub">Belum ada pesanan.</div><?php endif; ?>
      </div>
      <?php if ($profile['favorites']): ?>
        <h4 class="section-mini-title" style="margin-top:16px">Bunga favorit</h4>
        <div class="mini-list"><?php foreach ($profile['favorites'] as $f): ?><div class="mini-row"><span><?= e($f['name']) ?></span><strong><?= qty($f['qty'], 0) ?></strong></div><?php endforeach; ?></div>
      <?php endif; ?>
      <?php if ($profile['notes']): ?><div class="notice" style="margin-top:14px"><strong>Preferensi:</strong> <?= e($profile['notes']) ?></div><?php endif; ?>
    </div>
    <div>
      <h4 class="section-mini-title">Catat interaksi</h4>
      <form method="post" class="form-grid"><?= csrf_field() ?>
        <input type="hidden" name="action" value="save_interaction"><input type="hidden" name="customer_id" value="<?= (int)$profile['id'] ?>">
        <label>Saluran<select name="channel"><?php foreach (CrmModel::CHANNELS as $k => $v): ?><option value="<?= $k ?>"><?= e($v) ?></option><?php endforeach; ?></select></label>
        <label>Jenis<select name="interaction_type"><?php foreach (CrmModel::TYPES as $k => $v): ?><option value="<?= $k ?>"><?= e($v) ?></option><?php endforeach; ?></select></label>
        <div class="span-2"><label>Catatan<textarea name="note" required placeholder="Contoh: menanyakan buket wisuda untuk Juni, suka warna pastel"></textarea></label></div>
        <label>Tanggal follow-up (opsional)<input type="date" name="follow_up_date" min="<?= $today ?>"></label>
        <div class="form-actions" style="margin-top:auto;padding-top:0;border:0"><button class="btn btn-primary">Simpan interaksi →</button></div>
      </form>
      <h4 class="section-mini-title" style="margin-top:16px">Riwayat interaksi</h4>
      <div class="mini-list">
        <?php foreach ($profile['interactions'] as $i): ?>
          <div class="mini-row"><span><b><?= e(CrmModel::TYPES[$i['interaction_type']] ?? $i['interaction_type']) ?></b> via <?= e(CrmModel::CHANNELS[$i['channel']] ?? $i['channel']) ?> — <?= e($i['note']) ?><span class="td-sub"><?= e(date_label($i['created_at'])) ?> · <?= e($i['user_name']) ?><?= $i['follow_up_date'] ? ' · follow-up '.e($i['follow_up_date']) : '' ?></span></span><span class="badge badge-<?= $i['status'] === 'open' ? 'warning' : 'success' ?>"><?= $i['status'] === 'open' ? 'Terbuka' : 'Selesai' ?></span></div>
        <?php endforeach; if (!$profile['interactions']): ?><div class="td-sub">Belum ada interaksi tercatat.</div><?php endif; ?>
      </div>
    </div>
  </div>
</section>
<?php endif; ?>

<div class="grid-2">
  <section class="panel table-panel" style="margin-bottom:0">
    <div class="panel-head">
      <div><h3>Segmentasi pelanggan</h3><p><?= count($customers) ?> pelanggan<?= $segmentFilter !== '' ? ' di segmen '.e($segmentFilter) : '' ?></p></div>
      <form class="filters" method="get"><input type="hidden" name="page" value="crm"><select name="segment" onchange="this.form.submit()"><option value="">Semua segmen</option><?php foreach ($segments as $k => $s): ?><option value="<?= e($k) ?>" <?= $segmentFilter === $k ? 'selected' : '' ?>><?= e($k) ?> (<?= $summary[$k]['count'] ?>)</option><?php endforeach; ?></select></form>
    </div>
    <div class="table-wrap"><table>
      <thead><tr><th>Pelanggan</th><th>Terakhir beli</th><th>Frekuensi</th><th>Total belanja</th><th>Skor R-F-M</th><th>Segmen</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($customers as $c): ?>
        <tr>
          <td><span class="td-main"><?= e($c['name']) ?></span><span class="td-sub"><?= e($c['phone'] ?: '—') ?><?= (int)$c['open_followups'] ? ' · '.(int)$c['open_followups'].' follow-up terbuka' : '' ?></span></td>
          <td><?= $c['last_order'] ? e((int)$c['recency_days']).' hari lalu' : '—' ?></td>
          <td class="number"><?= (int)$c['frequency'] ?>×</td>
          <td class="number"><?= money($c['monetary']) ?></td>
          <td class="number"><?= $c['r'] ?>-<?= $c['f'] ?>-<?= $c['m'] ?></td>
          <td><span class="badge badge-<?= $segments[$c['segment']][2] ?>"><?= e($c['segment']) ?></span><span class="td-sub"><?= e($segments[$c['segment']][1]) ?></span></td>
          <td><a class="btn btn-outline btn-sm" href="?page=crm&customer=<?= (int)$c['id'] ?>">Profil</a></td>
        </tr>
      <?php endforeach; if (!$customers): ?><tr><td colspan="7"><div class="empty-state"><span>♙</span><b>Tidak ada pelanggan di segmen ini</b></div></td></tr><?php endif; ?>
      </tbody>
    </table></div>
  </section>

  <section class="panel">
    <div class="panel-head"><div><h3>Jadwal follow-up</h3><p>Interaksi terbuka, terdekat lebih dulu</p></div></div>
    <div class="panel-body"><div class="list-stack">
      <?php foreach ($followups as $f): $late = $f['follow_up_date'] < $today; ?>
        <div class="list-row">
          <div class="list-row-icon">☏</div>
          <div class="list-row-main"><b><a href="?page=crm&customer=<?= (int)$f['customer_id'] ?>"><?= e($f['customer_name']) ?></a></b><small><?= e(CrmModel::TYPES[$f['interaction_type']] ?? '') ?> · <?= e($f['note']) ?></small></div>
          <div class="list-row-value"><span class="<?= $late ? 'stock-out' : 'stock-good' ?>"><?= e(date('d M', strtotime($f['follow_up_date']))) ?></span>
            <form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="complete_interaction"><input type="hidden" name="interaction_id" value="<?= (int)$f['id'] ?>"><button class="btn btn-soft btn-sm" style="margin-top:6px">Selesai</button></form>
          </div>
        </div>
      <?php endforeach; if (!$followups): ?><div class="empty-state"><span>✓</span><b>Tidak ada follow-up terjadwal</b><p>Buka profil pelanggan untuk mencatat interaksi.</p></div><?php endif; ?>
    </div></div>
  </section>
</div>
