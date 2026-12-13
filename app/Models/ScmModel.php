<?php
declare(strict_types=1);
/**
 * SCM (Supply Chain Management): perencanaan restock dan kinerja pemasok.
 * Rumus: Reorder Point = rata-rata pemakaian harian x lead time + stok minimum (safety stock).
 */
final class ScmModel
{
    public const USAGE_WINDOW_DAYS = 30;  // periode menghitung rata-rata pemakaian
    public const REVIEW_DAYS = 7;         // stok yang ingin dicakup setelah barang datang
    public const DEFAULT_LEAD_DAYS = 2;   // jika belum ada riwayat PO yang diterima

    /** Rencana restock per bahan aktif, diurutkan dari yang paling mendesak. */
    public static function reorderPlan(PDO $pdo): array
    {
        $rows = query_all($pdo, "SELECT m.id,m.sku,m.name,m.unit,m.physical_stock,m.min_stock,m.purchase_price,m.is_perishable,
            COALESCE((SELECT SUM(r.quantity) FROM stock_reservations r WHERE r.material_id=m.id AND r.status='active'),0) AS reserved,
            COALESCE((SELECT SUM(im.quantity) FROM inventory_movements im WHERE im.material_id=m.id AND im.movement_type IN ('production_use','waste') AND im.created_at >= LOCALTIMESTAMP - CAST(? AS INTEGER) * INTERVAL '1 day'),0) AS used,
            COALESCE((SELECT SUM(poi.quantity_ordered) FROM purchase_order_items poi JOIN purchase_orders po ON po.id=poi.purchase_order_id WHERE poi.material_id=m.id AND po.status='ordered'),0) AS on_order,
            (SELECT AVG(EXTRACT(EPOCH FROM (po.received_at-po.ordered_at)))/86400 FROM purchase_order_items poi JOIN purchase_orders po ON po.id=poi.purchase_order_id WHERE poi.material_id=m.id AND po.status='received') AS lead_days,
            (SELECT s.name FROM purchase_order_items poi JOIN purchase_orders po ON po.id=poi.purchase_order_id JOIN suppliers s ON s.id=po.supplier_id WHERE poi.material_id=m.id ORDER BY po.ordered_at DESC LIMIT 1) AS last_supplier
            FROM materials m WHERE m.is_active=1", [self::USAGE_WINDOW_DAYS]);
        foreach ($rows as &$r) {
            $r = $r + self::plan((float)$r['physical_stock'], (float)$r['reserved'], (float)$r['min_stock'], (float)$r['used'], (float)$r['on_order'], $r['lead_days'] !== null ? (float)$r['lead_days'] : null);
            $r['suggested_cost'] = $r['suggested_qty'] * (float)$r['purchase_price'];
        }
        unset($r);
        usort($rows, fn($a, $b) => [$a['priority'], $a['days_cover'] ?? INF] <=> [$b['priority'], $b['days_cover'] ?? INF]);
        return $rows;
    }

    /** Perhitungan murni (tanpa database) agar mudah diuji. priority: 0 = pesan sekarang, 1 = pantau, 2 = aman. */
    public static function plan(float $physical, float $reserved, float $minStock, float $usedInWindow, float $onOrder, ?float $leadDays): array
    {
        $lead = max(0.5, $leadDays ?? self::DEFAULT_LEAD_DAYS);
        $free = $physical - $reserved;
        $daily = $usedInWindow / self::USAGE_WINDOW_DAYS;
        $rop = $daily * $lead + $minStock;
        $daysCover = $daily > 0 ? max(0, $free) / $daily : null;
        $target = $daily * ($lead + self::REVIEW_DAYS) + $minStock;
        $suggested = max(0, ceil($target - $free - $onOrder));
        $position = $free + $onOrder;
        if ($position <= $rop && $suggested > 0) $priority = 0;
        elseif ($daysCover !== null && $daysCover < $lead + self::REVIEW_DAYS) $priority = 1;
        else $priority = 2;
        return ['free' => $free, 'daily_usage' => $daily, 'lead_time' => $lead, 'reorder_point' => $rop, 'days_cover' => $daysCover, 'suggested_qty' => $priority === 2 ? 0.0 : (float)$suggested, 'priority' => $priority];
    }

    /** Kinerja pemasok: ketepatan jumlah kirim, lead time, nilai belanja, dan utang berjalan. */
    public static function supplierPerformance(PDO $pdo): array
    {
        return query_all($pdo, "SELECT s.id,s.name,s.is_active,
            COUNT(DISTINCT po.id) AS po_count,
            COUNT(DISTINCT CASE WHEN po.status='received' THEN po.id END) AS received_count,
            COALESCE(SUM(CASE WHEN po.status='received' THEN poi.quantity_received END)/NULLIF(SUM(CASE WHEN po.status='received' THEN poi.quantity_ordered END),0),0) AS fill_rate,
            AVG(CASE WHEN po.status='received' THEN EXTRACT(EPOCH FROM (po.received_at-po.ordered_at))/86400 END) AS avg_lead_days,
            COALESCE(SUM(poi.quantity_received*poi.unit_cost),0) AS total_spend,
            COALESCE((SELECT SUM(b.amount-b.paid_amount) FROM supplier_bills b WHERE b.supplier_id=s.id AND b.status<>'paid'),0) AS outstanding
            FROM suppliers s
            LEFT JOIN purchase_orders po ON po.supplier_id=s.id AND po.status<>'cancelled'
            LEFT JOIN purchase_order_items poi ON poi.purchase_order_id=po.id
            GROUP BY s.id,s.name,s.is_active ORDER BY total_spend DESC,s.name");
    }

    /** Batch bahan mudah rusak yang masih tersisa, paling tua lebih dulu (FIFO). */
    public static function perishableBatches(PDO $pdo): array
    {
        return query_all($pdo, "SELECT b.id,b.batch_code,b.remaining_qty,b.unit_cost,b.received_at,m.name,m.unit,
            FLOOR(EXTRACT(EPOCH FROM (LOCALTIMESTAMP-b.received_at))/86400)::int AS age_days
            FROM stock_batches b JOIN materials m ON m.id=b.material_id
            WHERE m.is_perishable=1 AND m.is_active=1 AND b.remaining_qty>0
            ORDER BY b.received_at ASC,b.id ASC");
    }
}
