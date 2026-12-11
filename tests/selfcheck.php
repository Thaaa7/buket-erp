<?php
declare(strict_types=1);
/* Cek rumus SCM, CRM, dan DSS tanpa database. Jalankan: php tests/selfcheck.php */
if (PHP_SAPI !== 'cli') exit;
function check(bool $ok, string $what): void { if (!$ok) { fwrite(STDERR, "GAGAL: $what\n"); exit(1); } }
define('BASE_PATH', dirname(__DIR__));
require BASE_PATH.'/app/Core/helpers.php';
foreach (['ScmModel','CrmModel','DssModel','InventoryModel'] as $c) require BASE_PATH.'/app/Models/'.$c.'.php';

// SCM: 30 tangkai terpakai dalam 30 hari = 1/hari, lead 2 hari, min 5 -> ROP 7.
$p = ScmModel::plan(10, 4, 5, 30, 0, 2);       // stok bebas 6 <= ROP 7
check($p['priority'] === 0 && abs($p['reorder_point'] - 7) < 1e-9 && $p['suggested_qty'] == 8.0, 'cek #1'); // 1*(2+7)+5-6 = 8
check(ScmModel::plan(10, 4, 5, 30, 8, 2)['priority'] !== 0, 'cek #2');   // sudah ada PO 8 di jalan
check(ScmModel::plan(100, 0, 5, 0, 0, null)['priority'] === 2, 'cek #3'); // tidak ada pemakaian -> aman

// CRM: segmentasi RFM
check(CrmModel::segment(null, 0, 0)['segment'] === 'Prospek', 'cek #4');
check(CrmModel::segment(5, 5, 900000)['segment'] === 'Champion', 'cek #5');
check(CrmModel::segment(10, 1, 100000)['segment'] === 'Pelanggan Baru', 'cek #6');
check(CrmModel::segment(200, 3, 300000)['segment'] === 'Berisiko Hilang', 'cek #7');
check(CrmModel::segment(200, 1, 50000)['segment'] === 'Pasif', 'cek #8');

// DSS: margin 20% < 30% -> naikkan harga ke HPP/(1-40%) dibulatkan ribuan
$d = DssModel::priceDecision(100000, 80000, 3, 5);
check($d['level'] === 0 && $d['suggested_price'] == 134000, 'cek #9');
check(DssModel::priceDecision(100000, 40000, 3, 0)['decision'] === 'Evaluasi / promosikan', 'cek #10');
check(DssModel::priceDecision(100000, 60000, 0, 0)['decision'] === 'Lengkapi resep BOM', 'cek #11');
// Notifikasi stok: hanya bahan kritis yang stoknya turun karena transaksi.
$crit = [['id'=>1,'free'=>4.0],['id'=>2,'free'=>0.0],['id'=>3,'free'=>2.0]];
$newly = array_column(InventoryModel::newlyCritical($crit, [1=>18.0, 2=>0.0, 3=>5.0]), 'id');
check($newly === [1, 3], 'stok kritis baru');
check(InventoryModel::newlyCritical($crit, []) === [], 'tanpa snapshot tidak ada peringatan');
echo "Semua self-check lolos\n";
