<?php
$user=current_user();
$menus=[
 ['label'=>'OVERVIEW','items'=>[['dashboard','Dashboard','⌂']]],
 ['label'=>'ERP · TRANSAKSI','items'=>[['orders','Pesanan Buket','▤'],['new_order','Buat Pesanan','＋'],['production','Produksi & QC','✿'],['finance','Finance','Rp']]],
 ['label'=>'SCM · RANTAI PASOK','items'=>[['supply_chain','Perencanaan Restock','⟳'],['inventory','Stok & Mutasi','▦'],['materials','Bahan Baku','❋'],['products','Katalog & Resep','❀'],['purchasing','Pembelian','⇄'],['suppliers','Supplier','♧']]],
 ['label'=>'CRM · PELANGGAN','items'=>[['crm','Segmen & Follow-up','♡'],['customers','Data Pelanggan','♙']]],
 ['label'=>'BI & DSS','items'=>[['analytics','Business Intelligence','▥'],['decision','Rekomendasi Keputusan','✦'],['reports','Laporan & Ekspor','⤓']]],
 ['label'=>'ADMIN','items'=>[['users','Pengguna','⚙'],['settings','Pengaturan','☷']]],
];
?><!doctype html>
<html lang="id">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?=e($title)?> · Buket ERP</title>
<link rel="stylesheet" href="public/assets/style.css">
<script defer src="public/assets/app.js"></script>
</head>
<body class="app-body">
<div class="app-shell">
<aside class="sidebar" id="sidebar">
  <a class="brand" href="?page=dashboard"><span class="brand-mark">✿</span><span><strong>Buket ERP</strong><small>FLOWER BUSINESS OS</small></span></a>
  <div class="workspace"><span class="workspace-dot"></span><span><b>Studio Buket</b><small>Operasional toko</small></span></div>
  <nav class="side-nav">
    <?php foreach($menus as $group): $visible=array_values(array_filter($group['items'],fn($item)=>can_access($item[0],$user['role']))); if(!$visible) continue; ?>
      <div class="nav-label"><?=e($group['label'])?></div>
      <?php foreach($visible as [$key,$label,$icon]): ?>
        <a class="nav-link <?= $page===$key?'active':'' ?>" href="?page=<?=e($key)?>"><span class="nav-icon"><?=e($icon)?></span><span><?=e($label)?></span><?php if($key==='finance' && $user['role']==='finance'): $pending=(int)(query_one($pdo,"SELECT COUNT(*) c FROM payments WHERE status='pending'")['c']??0); if($pending): ?><i class="nav-count"><?=min(99,$pending)?></i><?php endif; endif; ?></a>
      <?php endforeach; ?>
    <?php endforeach; ?>
  </nav>
  <div class="sidebar-bottom"><div class="help-box"><span class="help-icon">✦</span><div><b>Catatan operasional</b><small>Stok bebas terpotong saat pesanan dibuat; stok fisik saat produksi selesai.</small></div></div><div class="side-user"><div class="avatar"><?=e(strtoupper(substr($user['name'],0,1)))?></div><div class="side-user-text"><b><?=e($user['name'])?></b><small><?=e(role_label($user['role']))?></small></div><form method="post" class="logout-form"><?=csrf_field()?><input type="hidden" name="action" value="logout"><button class="icon-button" title="Keluar" aria-label="Keluar">↪</button></form></div></div>
</aside>
<main class="main-area">
  <header class="topbar"><div class="topbar-left"><button class="mobile-menu" id="mobile-menu" aria-label="Buka menu">☰</button><div><div class="eyebrow">OPERATIONS / <?=e(strtoupper($title))?></div><h1><?=e($title)?></h1></div></div><div class="topbar-right">
      <?php $stockLink = can_access('supply_chain',$user['role']) ? '?page=supply_chain' : (can_access('inventory',$user['role']) ? '?page=inventory' : null); $outCount = count(array_filter($criticalStock, fn($m) => (float)$m['free'] <= 0)); ?>
      <details class="notif">
        <summary class="notif-button" aria-label="Notifikasi stok: <?=count($criticalStock)?> bahan kritis"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/></svg><?php if($criticalStock): ?><i class="notif-count <?= $outCount ? 'is-danger' : '' ?>"><?=min(99,count($criticalStock))?></i><?php endif; ?></summary>
        <div class="notif-panel">
          <div class="notif-head"><b>Stok kritis</b><small><?= $criticalStock ? count($criticalStock).' bahan di bawah stok minimum' : 'Semua stok di atas minimum' ?></small></div>
          <div class="notif-list">
            <?php foreach(array_slice($criticalStock,0,8) as $m): $out=(float)$m['free']<=0; ?>
              <div class="notif-item"><span class="notif-dot <?= $out ? 'is-danger' : '' ?>"></span><div><b><?=e($m['name'])?></b><small><?= $out ? 'Habis' : 'Tinggal '.qty(max(0,(float)$m['free']),0).' '.e($m['unit']) ?> · minimum <?=qty($m['min_stock'],0)?> <?=e($m['unit'])?></small></div></div>
            <?php endforeach; if(!$criticalStock): ?><div class="notif-empty">✓ Tidak ada bahan yang perlu dibeli.</div><?php endif; ?>
          </div>
          <?php if($criticalStock && $stockLink): ?><a class="notif-foot" href="<?=$stockLink?>"><?= count($criticalStock) > 8 ? 'Lihat semua '.count($criticalStock).' bahan' : 'Buka perencanaan restock' ?> →</a><?php endif; ?>
        </div>
      </details>
      <div class="today"><span class="today-dot"></span><?=e(date('D, d M Y'))?></div><div class="avatar avatar-small"><?=e(strtoupper(substr($user['name'],0,1)))?></div></div></header>
  <section class="page-content">
    <?php if($stockAlerts): ?><div class="alert alert-warning" role="alert"><span>!</span><div><b>Stok kritis setelah transaksi ini:</b> <?= implode('; ', array_map(fn($m) => e($m['name']).' '.((float)$m['free'] <= 0 ? '<b>habis</b>' : 'tinggal '.qty((float)$m['free'],0).' '.e($m['unit'])).' (minimum '.qty($m['min_stock'],0).')', $stockAlerts)) ?>.<?php if($stockLink): ?> <a class="text-link" href="<?=$stockLink?>">Rencanakan restock →</a><?php endif; ?></div><button class="alert-close" type="button" data-dismiss-alert aria-label="Tutup">×</button></div><?php endif; ?>
    <?php if($flashMessage): ?><div class="alert alert-<?=e($flashMessage['type'])?>"><span><?= $flashMessage['type']==='success'?'✓':($flashMessage['type']==='warning'?'!':'×') ?></span><div><?=e($flashMessage['message'])?></div><button class="alert-close" type="button" data-dismiss-alert>×</button></div><?php endif; ?>
    <?php require VIEW_PATH.'/'.$view.'.php'; ?>
  </section>
  <footer class="app-footer"><span>Buket ERP <span class="footer-dot">•</span> MVP Operasional</span><span>Stok, produksi, dan finance dalam satu alur</span></footer>
</main>
</div>
</body></html>
