<?php
declare(strict_types=1);
/**
 * CRM (Customer Relationship Management): segmentasi RFM dan catatan interaksi pelanggan.
 * RFM = Recency (kapan terakhir beli), Frequency (berapa kali), Monetary (total belanja).
 */
final class CrmModel
{
    public const CHANNELS = ['whatsapp'=>'WhatsApp','telepon'=>'Telepon','email'=>'Email','kunjungan'=>'Datang ke toko','lainnya'=>'Lainnya'];
    public const TYPES = ['follow_up'=>'Follow-up','feedback'=>'Feedback','komplain'=>'Komplain','promosi'=>'Promosi','lainnya'=>'Lainnya'];

    /** Segmen => [penjelasan, tindakan yang disarankan, kelas badge] */
    public const SEGMENTS = [
        'Champion'        => ['Sering, baru-baru ini, dan belanja besar', 'Beri hadiah/loyalti, minta testimoni', 'success'],
        'Pelanggan Setia' => ['Rutin membeli', 'Tawarkan paket langganan atau upsell', 'success'],
        'Pelanggan Baru'  => ['Baru sekali beli dalam 30 hari terakhir', 'Kirim ucapan terima kasih dan katalog', 'info'],
        'Potensial'       => ['Aktivitas sedang', 'Ingatkan momen spesial (wisuda, ulang tahun)', 'info'],
        'Berisiko Hilang' => ['Dulu sering beli, sekarang lama tidak kembali', 'Hubungi pribadi + voucher kembali', 'warning'],
        'Pasif'           => ['Lama tidak membeli', 'Masukkan ke broadcast promo musiman', 'muted'],
        'Prospek'         => ['Belum pernah memesan', 'Follow-up penawaran pertama', 'muted'],
    ];

    /** Skor 1-3 tiap dimensi lalu tentukan segmen. Fungsi murni agar mudah diuji. */
    public static function segment(?int $recencyDays, int $frequency, float $monetary): array
    {
        if ($recencyDays === null || $frequency === 0) return ['r'=>0,'f'=>0,'m'=>0,'segment'=>'Prospek'];
        $r = $recencyDays <= 30 ? 3 : ($recencyDays <= 90 ? 2 : 1);
        $f = $frequency >= 4 ? 3 : ($frequency >= 2 ? 2 : 1);
        $m = $monetary >= 500000 ? 3 : ($monetary >= 200000 ? 2 : 1);
        $segment = match (true) {
            $r + $f + $m >= 8      => 'Champion',
            $r >= 2 && $f >= 2     => 'Pelanggan Setia',
            $r === 3 && $f === 1   => 'Pelanggan Baru',
            $r === 1 && $f >= 2    => 'Berisiko Hilang',
            $r === 1               => 'Pasif',
            default                => 'Potensial',
        };
        return ['r'=>$r,'f'=>$f,'m'=>$m,'segment'=>$segment];
    }

    public static function customersWithRfm(PDO $pdo): array
    {
        $rows = query_all($pdo, "SELECT c.id,c.name,c.phone,c.email,c.created_at,
            COUNT(o.id) AS frequency,
            COALESCE(SUM(o.total_amount),0) AS monetary,
            MAX(o.created_at) AS last_order,
            FLOOR(EXTRACT(EPOCH FROM (LOCALTIMESTAMP-MAX(o.created_at)))/86400)::int AS recency_days,
            (SELECT COUNT(*) FROM customer_interactions ci WHERE ci.customer_id=c.id AND ci.status='open') AS open_followups
            FROM customers c
            LEFT JOIN orders o ON o.customer_id=c.id AND o.order_status NOT IN ('cancelled','pending_payment')
            GROUP BY c.id,c.name,c.phone,c.email,c.created_at
            ORDER BY monetary DESC,c.name");
        foreach ($rows as &$r) $r += self::segment($r['recency_days'] !== null ? (int)$r['recency_days'] : null, (int)$r['frequency'], (float)$r['monetary']);
        unset($r);
        return $rows;
    }

    public static function segmentSummary(array $customers): array
    {
        $out = array_fill_keys(array_keys(self::SEGMENTS), ['count'=>0,'monetary'=>0.0]);
        foreach ($customers as $c) { $out[$c['segment']]['count']++; $out[$c['segment']]['monetary'] += (float)$c['monetary']; }
        return $out;
    }

    public static function customerProfile(PDO $pdo, int $customerId): ?array
    {
        $customer = query_one($pdo, 'SELECT * FROM customers WHERE id=?', [$customerId]);
        if (!$customer) return null;
        $customer['orders'] = query_all($pdo, "SELECT o.id,o.order_number,o.order_type,o.order_status,o.payment_status,o.total_amount,o.created_at,STRING_AGG(oi.item_name, ', ') AS items FROM orders o JOIN order_items oi ON oi.order_id=o.id WHERE o.customer_id=? GROUP BY o.id ORDER BY o.created_at DESC LIMIT 20", [$customerId]);
        $customer['interactions'] = query_all($pdo, 'SELECT ci.*,u.name AS user_name FROM customer_interactions ci JOIN users u ON u.id=ci.user_id WHERE ci.customer_id=? ORDER BY ci.created_at DESC LIMIT 20', [$customerId]);
        $customer['favorites'] = query_all($pdo, "SELECT m.name,SUM(x.qty) AS qty FROM (
                SELECT pb.material_id,pb.quantity*oi.quantity AS qty FROM orders o JOIN order_items oi ON oi.order_id=o.id JOIN product_bom pb ON pb.product_id=oi.product_id WHERE o.customer_id=? AND o.order_type='catalog' AND o.order_status<>'cancelled'
                UNION ALL
                SELECT coc.material_id,coc.quantity FROM orders o JOIN order_items oi ON oi.order_id=o.id JOIN custom_order_components coc ON coc.order_item_id=oi.id WHERE o.customer_id=? AND o.order_status<>'cancelled'
            ) x JOIN materials m ON m.id=x.material_id WHERE m.category IN ('flower','filler','foliage') GROUP BY m.id,m.name ORDER BY qty DESC LIMIT 3", [$customerId, $customerId]);
        return $customer;
    }

    public static function dueFollowups(PDO $pdo, int $limit = 10): array
    {
        return query_all($pdo, "SELECT ci.*,c.name AS customer_name,c.phone FROM customer_interactions ci JOIN customers c ON c.id=ci.customer_id WHERE ci.status='open' AND ci.follow_up_date IS NOT NULL ORDER BY ci.follow_up_date ASC LIMIT ".(int)$limit);
    }

    public static function addInteraction(PDO $pdo, int $customerId, int $userId, string $channel, string $type, string $note, ?string $followUpDate): int
    {
        if (!query_one($pdo, 'SELECT id FROM customers WHERE id=?', [$customerId])) throw new RuntimeException('Pelanggan tidak ditemukan.');
        if (!isset(self::CHANNELS[$channel])) $channel = 'lainnya';
        if (!isset(self::TYPES[$type])) $type = 'lainnya';
        if ($note === '') throw new RuntimeException('Catatan interaksi wajib diisi.');
        if ($followUpDate !== null && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $followUpDate)) $followUpDate = null;
        $status = $followUpDate ? 'open' : 'done';
        $pdo->prepare('INSERT INTO customer_interactions (customer_id,user_id,channel,interaction_type,note,follow_up_date,status) VALUES (?,?,?,?,?,?,?)')
            ->execute([$customerId, $userId, $channel, $type, $note, $followUpDate, $status]);
        $id = (int)$pdo->lastInsertId();
        audit($pdo, 'crm_interaction_saved', 'customer', $customerId, self::TYPES[$type].' via '.self::CHANNELS[$channel]);
        return $id;
    }

    public static function completeInteraction(PDO $pdo, int $interactionId): int
    {
        $row = query_one($pdo, 'SELECT customer_id FROM customer_interactions WHERE id=?', [$interactionId]);
        if (!$row) throw new RuntimeException('Catatan interaksi tidak ditemukan.');
        $pdo->prepare("UPDATE customer_interactions SET status='done' WHERE id=?")->execute([$interactionId]);
        return (int)$row['customer_id'];
    }
}
