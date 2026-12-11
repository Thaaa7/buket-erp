<?php
declare(strict_types=1);
/**
 * BI (Business Intelligence): mengolah data transaksi menjadi KPI, tren, dan peringkat.
 * Semua angka hanya dibaca (read-only) dari tabel operasional.
 */
final class BiModel
{
    /** KPI untuk periode [from, to] (format Y-m-d). */
    public static function kpis(PDO $pdo, string $from, string $to): array
    {
        $cashIn = (float)query_one($pdo, "SELECT COALESCE(SUM(amount),0) v FROM payments WHERE status='verified' AND payment_type<>'refund' AND DATE(verified_at) BETWEEN ? AND ?", [$from, $to])['v'];
        $orders = query_one($pdo, "SELECT COUNT(*) n,COALESCE(SUM(total_amount),0) v,COUNT(DISTINCT customer_id) c FROM orders WHERE order_status NOT IN ('cancelled','pending_payment') AND DATE(created_at) BETWEEN ? AND ?", [$from, $to]);
        $cogs = (float)query_one($pdo, 'SELECT COALESCE(SUM((pu.actual_qty+pu.wasted_qty)*pu.unit_cost),0) v FROM production_usages pu WHERE DATE(pu.created_at) BETWEEN ? AND ?', [$from, $to])['v'];
        $waste = (float)query_one($pdo, 'SELECT COALESCE(SUM(pu.wasted_qty*pu.unit_cost),0) v FROM production_usages pu WHERE DATE(pu.created_at) BETWEEN ? AND ?', [$from, $to])['v'];
        $expense = (float)query_one($pdo, 'SELECT COALESCE(SUM(amount),0) v FROM expenses WHERE expense_date BETWEEN ? AND ?', [$from, $to])['v'];
        $completedRevenue = (float)query_one($pdo, "SELECT COALESCE(SUM(o.total_amount),0) v FROM orders o WHERE o.id IN (SELECT oi.order_id FROM production_usages pu JOIN work_orders wo ON wo.id=pu.work_order_id JOIN order_items oi ON oi.id=wo.order_item_id WHERE DATE(pu.created_at) BETWEEN ? AND ?)", [$from, $to])['v'];
        $repeat = (int)query_one($pdo, "SELECT COUNT(*) n FROM (SELECT customer_id FROM orders WHERE order_status NOT IN ('cancelled','pending_payment') AND DATE(created_at) <= ? GROUP BY customer_id HAVING COUNT(*)>=2) x", [$to])['n'];
        $buyers = (int)query_one($pdo, "SELECT COUNT(DISTINCT customer_id) n FROM orders WHERE order_status NOT IN ('cancelled','pending_payment') AND DATE(created_at) <= ?", [$to])['n'];
        $n = (int)$orders['n'];
        return [
            'cash_in' => $cashIn,
            'sales' => (float)$orders['v'],
            'orders' => $n,
            'customers' => (int)$orders['c'],
            'aov' => $n ? (float)$orders['v'] / $n : 0.0,
            'cogs' => $cogs,
            'gross_margin' => $completedRevenue > 0 ? ($completedRevenue - $cogs) / $completedRevenue : null,
            'waste_cost' => $waste,
            'waste_rate' => $cogs > 0 ? $waste / $cogs : 0.0,
            'expense' => $expense,
            'repeat_rate' => $buyers ? $repeat / $buyers : 0.0,
        ];
    }

    /** Omzet pesanan & kas masuk per bulan, 6 bulan terakhir (bulan tanpa data tetap muncul dengan 0). */
    public static function monthlyTrend(PDO $pdo, int $months = 6): array
    {
        $start = date('Y-m-01', strtotime('-'.($months - 1).' months'));
        $sales = query_all($pdo, "SELECT DATE_FORMAT(created_at,'%Y-%m') ym,SUM(total_amount) v,COUNT(*) n FROM orders WHERE order_status NOT IN ('cancelled','pending_payment') AND created_at >= ? GROUP BY ym", [$start]);
        $cash = query_all($pdo, "SELECT DATE_FORMAT(verified_at,'%Y-%m') ym,SUM(amount) v FROM payments WHERE status='verified' AND payment_type<>'refund' AND verified_at >= ? GROUP BY ym", [$start]);
        $out = [];
        for ($i = 0; $i < $months; $i++) { $ym = date('Y-m', strtotime($start.' +'.$i.' months')); $out[$ym] = ['label'=>date('M y', strtotime($ym.'-01')),'sales'=>0.0,'orders'=>0,'cash'=>0.0]; }
        foreach ($sales as $s) if (isset($out[$s['ym']])) { $out[$s['ym']]['sales'] = (float)$s['v']; $out[$s['ym']]['orders'] = (int)$s['n']; }
        foreach ($cash as $c) if (isset($out[$c['ym']])) $out[$c['ym']]['cash'] = (float)$c['v'];
        return array_values($out);
    }

    public static function topProducts(PDO $pdo, string $from, string $to): array
    {
        return query_all($pdo, "SELECT COALESCE(p.name,'Buket Kustom') AS name,SUM(oi.quantity) qty,SUM(oi.line_total) revenue FROM order_items oi JOIN orders o ON o.id=oi.order_id LEFT JOIN products p ON p.id=oi.product_id WHERE o.order_status NOT IN ('cancelled','pending_payment') AND DATE(o.created_at) BETWEEN ? AND ? GROUP BY COALESCE(p.name,'Buket Kustom') ORDER BY revenue DESC LIMIT 6", [$from, $to]);
    }

    public static function materialUsage(PDO $pdo, string $from, string $to): array
    {
        return query_all($pdo, "SELECT m.name,m.unit,SUM(pu.actual_qty) used,SUM(pu.wasted_qty) wasted,SUM((pu.actual_qty+pu.wasted_qty)*pu.unit_cost) cost FROM production_usages pu JOIN materials m ON m.id=pu.material_id WHERE DATE(pu.created_at) BETWEEN ? AND ? GROUP BY m.id,m.name,m.unit ORDER BY cost DESC LIMIT 8", [$from, $to]);
    }

    public static function orderMix(PDO $pdo, string $from, string $to): array
    {
        return query_all($pdo, "SELECT order_status,COUNT(*) n FROM orders WHERE DATE(created_at) BETWEEN ? AND ? GROUP BY order_status ORDER BY n DESC", [$from, $to]);
    }
}
