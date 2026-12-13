<?php
declare(strict_types=1);
/**
 * DSS (Decision Support System): menggabungkan data SCM, CRM, dan BI menjadi rekomendasi
 * berbasis aturan (rule-based) yang bisa langsung ditindaklanjuti pemilik toko.
 */
final class DssModel
{
    public const TARGET_MARGIN = 0.40;   // margin kotor yang ingin dicapai per produk
    public const MIN_MARGIN = 0.30;      // di bawah ini harga perlu ditinjau
    public const FRESH_WARN_DAYS = 3;    // umur batch bunga segar yang mulai harus diprioritaskan
    public const FRESH_CRITICAL_DAYS = 5;

    /** Profitabilitas produk katalog berdasarkan BOM x harga beli terkini, plus penjualan 90 hari. */
    public static function productDecisions(PDO $pdo): array
    {
        $rows = query_all($pdo, "SELECT p.id,p.sku,p.name,p.sale_price,
            COALESCE((SELECT SUM(pb.quantity*m.purchase_price) FROM product_bom pb JOIN materials m ON m.id=pb.material_id WHERE pb.product_id=p.id),0) AS bom_cost,
            (SELECT COUNT(*) FROM product_bom pb WHERE pb.product_id=p.id) AS bom_lines,
            COALESCE((SELECT SUM(oi.quantity) FROM order_items oi JOIN orders o ON o.id=oi.order_id WHERE oi.product_id=p.id AND o.order_status NOT IN ('cancelled','pending_payment') AND o.created_at >= NOW() - INTERVAL '90 days'),0) AS sold_90d
            FROM products p WHERE p.is_active=1 ORDER BY p.name");
        foreach ($rows as &$r) $r += self::priceDecision((float)$r['sale_price'], (float)$r['bom_cost'], (int)$r['bom_lines'], (float)$r['sold_90d']);
        unset($r);
        usort($rows, fn($a, $b) => $a['level'] <=> $b['level']);
        return $rows;
    }

    /** Aturan keputusan harga/produk. level: 0 = perlu tindakan, 1 = peluang, 2 = pertahankan. */
    public static function priceDecision(float $price, float $cost, int $bomLines, float $sold90d): array
    {
        $margin = $price > 0 ? ($price - $cost) / $price : null;
        $suggested = $cost > 0 ? ceil($cost / (1 - self::TARGET_MARGIN) / 1000) * 1000 : null;
        if ($bomLines === 0) return ['margin'=>$margin,'suggested_price'=>null,'level'=>0,'decision'=>'Lengkapi resep BOM','reason'=>'Produk tidak bisa dipesan dan HPP tidak bisa dihitung.'];
        if ($margin !== null && $margin < self::MIN_MARGIN) return ['margin'=>$margin,'suggested_price'=>$suggested,'level'=>0,'decision'=>'Naikkan harga','reason'=>'Margin di bawah '.round(self::MIN_MARGIN*100).'%. Harga '.money($suggested).' memberi margin '.round(self::TARGET_MARGIN*100).'%.'];
        if ($sold90d <= 0) return ['margin'=>$margin,'suggested_price'=>null,'level'=>1,'decision'=>'Evaluasi / promosikan','reason'=>'Tidak terjual dalam 90 hari. Coba promo, foto baru, atau ganti komposisi.'];
        if ($margin !== null && $margin >= 0.5) return ['margin'=>$margin,'suggested_price'=>null,'level'=>1,'decision'=>'Prioritaskan promosi','reason'=>'Margin tinggi; setiap tambahan penjualan sangat menguntungkan.'];
        return ['margin'=>$margin,'suggested_price'=>null,'level'=>2,'decision'=>'Pertahankan','reason'=>'Margin sehat dan produk masih terjual.'];
    }

    /** Batch bunga segar yang menua: sarankan dipakai lebih dulu atau dijadikan promo. */
    public static function freshnessAlerts(PDO $pdo): array
    {
        $out = [];
        foreach (ScmModel::perishableBatches($pdo) as $b) {
            $age = (int)$b['age_days'];
            if ($age < self::FRESH_WARN_DAYS) continue;
            $b['level'] = $age >= self::FRESH_CRITICAL_DAYS ? 0 : 1;
            $b['decision'] = $age >= self::FRESH_CRITICAL_DAYS ? 'Promo cepat / cek kondisi, catat susut bila layu' : 'Prioritaskan untuk pesanan berikutnya';
            $b['value_at_risk'] = (float)$b['remaining_qty'] * (float)$b['unit_cost'];
            $out[] = $b;
        }
        return $out;
    }

    /** Ringkasan seluruh rekomendasi untuk halaman DSS. */
    public static function overview(PDO $pdo): array
    {
        $restock = array_values(array_filter(ScmModel::reorderPlan($pdo), fn($r) => $r['priority'] < 2));
        $customers = CrmModel::customersWithRfm($pdo);
        $atRisk = array_values(array_filter($customers, fn($c) => in_array($c['segment'], ['Berisiko Hilang','Champion'], true)));
        usort($atRisk, fn($a, $b) => [$a['segment'] === 'Champion', -(float)$a['monetary']] <=> [$b['segment'] === 'Champion', -(float)$b['monetary']]);
        return [
            'restock' => $restock,
            'restock_budget' => array_sum(array_column($restock, 'suggested_cost')),
            'products' => self::productDecisions($pdo),
            'freshness' => self::freshnessAlerts($pdo),
            'customers' => array_slice($atRisk, 0, 8),
        ];
    }
}
