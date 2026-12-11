<?php
declare(strict_types=1);
final class ReportController
{
    public static function exportCsv(PDO $pdo): never
    {
        $from = (string)($_GET['from'] ?? date('Y-m-01')); $to = (string)($_GET['to'] ?? date('Y-m-d'));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) $from = date('Y-m-01');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) $to = date('Y-m-d');
        if ($from > $to) [$from, $to] = [$to, $from];
        $rows = query_all($pdo, "SELECT o.order_number,o.created_at,c.name AS customer_name,o.order_type,o.payment_method,o.payment_status,o.order_status,o.total_amount,COALESCE(p.paid,0) AS paid,COALESCE(x.cogs,0) AS cogs FROM orders o JOIN customers c ON c.id=o.customer_id LEFT JOIN (SELECT order_id,SUM(amount) paid FROM payments WHERE status='verified' AND payment_type<>'refund' GROUP BY order_id) p ON p.order_id=o.id LEFT JOIN (SELECT oi.order_id,SUM((pu.actual_qty+pu.wasted_qty)*pu.unit_cost) cogs FROM production_usages pu JOIN work_orders wo ON wo.id=pu.work_order_id JOIN order_items oi ON oi.id=wo.order_item_id GROUP BY oi.order_id) x ON x.order_id=o.id WHERE DATE(o.created_at) BETWEEN ? AND ? ORDER BY o.created_at DESC", [$from, $to]);
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename=laporan-buket-'.date('Ymd-His').'.csv');
        $out = fopen('php://output', 'w'); fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['Nomor Pesanan','Tanggal','Pelanggan','Tipe','Metode Pembayaran','Status Pembayaran','Status Pesanan','Total Pesanan','Total Dibayar','HPP Aktual','Estimasi Margin']);
        foreach ($rows as $r) fputcsv($out, [$r['order_number'],$r['created_at'],$r['customer_name'],$r['order_type'],$r['payment_method'],$r['payment_status'],$r['order_status'],$r['total_amount'],$r['paid'],$r['cogs'],(float)$r['total_amount']-(float)$r['cogs']]);
        fclose($out); exit;
    }
}
