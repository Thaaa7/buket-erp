<?php
declare(strict_types=1);
final class InventoryModel
{
    public static function plannedComponentsForProduct(PDO $pdo, int $productId, int $quantity=1): array
    {
        return query_all($pdo, 'SELECT pb.material_id,m.name,m.unit,(pb.quantity * ?) AS quantity,m.purchase_price AS unit_cost,m.sale_price FROM product_bom pb JOIN materials m ON m.id=pb.material_id WHERE pb.product_id=? ORDER BY m.id', [$quantity, $productId]);
    }

    public static function plannedComponents(PDO $pdo, int $orderItemId): array
    {
        $item = query_one($pdo, 'SELECT oi.*,o.order_type FROM order_items oi JOIN orders o ON o.id=oi.order_id WHERE oi.id=?', [$orderItemId]);
        if (!$item) throw new RuntimeException('Item pesanan tidak ditemukan.');
        if ($item['order_type'] === 'custom') {
            return query_all($pdo, 'SELECT c.material_id,m.name,m.unit,c.quantity,m.purchase_price AS unit_cost,m.sale_price FROM custom_order_components c JOIN materials m ON m.id=c.material_id WHERE c.order_item_id=? ORDER BY m.id', [$orderItemId]);
        }
        return query_all($pdo, 'SELECT pb.material_id,m.name,m.unit,(pb.quantity * ?) AS quantity,m.purchase_price AS unit_cost,m.sale_price FROM product_bom pb JOIN materials m ON m.id=pb.material_id WHERE pb.product_id=? ORDER BY m.id', [(int)$item['quantity'], (int)$item['product_id']]);
    }

    public static function reservedMap(PDO $pdo, int $orderItemId): array
    {
        $rows = query_all($pdo, "SELECT material_id,SUM(quantity) AS quantity FROM stock_reservations WHERE order_item_id=? AND status='active' GROUP BY material_id", [$orderItemId]);
        $out=[]; foreach($rows as $r) $out[(int)$r['material_id']] = (float)$r['quantity']; return $out;
    }

    public static function available(PDO $pdo, int $materialId): float
    {
        $row = query_one($pdo, "SELECT m.physical_stock - COALESCE((SELECT SUM(r.quantity) FROM stock_reservations r WHERE r.material_id=m.id AND r.status='active'),0) AS available FROM materials m WHERE m.id=?", [$materialId]);
        return $row ? (float)$row['available'] : 0.0;
    }

    public static function reserveOrderItem(PDO $pdo, int $orderItemId, int $userId): void
    {
        if (query_one($pdo,"SELECT id FROM stock_reservations WHERE order_item_id=? AND status='active' LIMIT 1",[$orderItemId])) return;
        $components = self::plannedComponents($pdo,$orderItemId);
        if (!$components) throw new RuntimeException('Resep atau komponen bahan belum tersedia untuk item pesanan ini.');
        $needs=[]; foreach($components as $c) { $mid=(int)$c['material_id']; $needs[$mid]=($needs[$mid]??0)+(float)$c['quantity']; }
        ksort($needs);
        foreach($needs as $materialId=>$needed) {
            $mat = query_one($pdo,'SELECT id,name,physical_stock FROM materials WHERE id=? FOR UPDATE',[$materialId]);
            if (!$mat) throw new RuntimeException('Bahan baku tidak ditemukan.');
            $r = query_one($pdo,"SELECT COALESCE(SUM(quantity),0) AS reserved FROM stock_reservations WHERE material_id=? AND status='active'",[$materialId]);
            $available = (float)$mat['physical_stock'] - (float)$r['reserved'];
            if ($available + 0.0001 < $needed) {
                throw new RuntimeException('Stok '.$mat['name'].' tidak cukup saat verifikasi. Tersedia '.qty(max(0,$available)).', dibutuhkan '.qty($needed).'. Tolak pembayaran dan tinjau pesanan ini.');
            }
        }
        foreach($needs as $materialId=>$needed) {
            $pdo->prepare("INSERT INTO stock_reservations (order_item_id,material_id,quantity,status) VALUES (?,?,?,'active')")->execute([$orderItemId,$materialId,$needed]);
            $pdo->prepare("INSERT INTO inventory_movements (material_id,movement_type,quantity,unit_cost,reference_type,reference_id,note,created_by) SELECT id,'reservation',?,purchase_price,'order_item',?,?,? FROM materials WHERE id=?")->execute([$needed,$orderItemId,'Reservasi bahan untuk pesanan',$userId,$materialId]);
        }
    }

    public static function releaseOrderItem(PDO $pdo, int $orderItemId, int $userId, string $note='Reservasi dilepas'): void
    {
        $rows = query_all($pdo,"SELECT r.id,r.material_id,r.quantity,m.purchase_price FROM stock_reservations r JOIN materials m ON m.id=r.material_id WHERE r.order_item_id=? AND r.status='active' FOR UPDATE",[$orderItemId]);
        foreach($rows as $r) {
            $pdo->prepare("UPDATE stock_reservations SET status='released' WHERE id=?")->execute([$r['id']]);
            $pdo->prepare("INSERT INTO inventory_movements (material_id,movement_type,quantity,unit_cost,reference_type,reference_id,note,created_by) VALUES (?,'reservation_release',?,?, 'order_item',?,?,?)")
                ->execute([$r['material_id'],$r['quantity'],$r['purchase_price'],$orderItemId,$note,$userId]);
        }
    }

    public static function adjustStock(PDO $pdo, int $materialId, float $delta, string $reason, int $userId): void
    {
        if (abs($delta) < 0.0001) throw new RuntimeException('Kuantitas penyesuaian tidak boleh nol.');
        if (trim($reason)==='') throw new RuntimeException('Alasan penyesuaian stok wajib diisi.');
        $pdo->beginTransaction();
        try {
            $m=query_one($pdo,'SELECT * FROM materials WHERE id=? FOR UPDATE',[$materialId]);
            if(!$m) throw new RuntimeException('Bahan tidak ditemukan.');
            if($delta<0) {
                $reserved=query_one($pdo,"SELECT COALESCE(SUM(quantity),0) q FROM stock_reservations WHERE material_id=? AND status='active'",[$materialId]);
                $available=(float)$m['physical_stock']-(float)$reserved['q'];
                if(abs($delta)>$available+0.0001) throw new RuntimeException('Penyesuaian akan mengurangi stok yang sudah direservasi. Stok bebas: '.qty(max(0,$available)).'.');
                $cost=self::consumeFifo($pdo,$materialId,abs($delta),(float)$m['purchase_price']);
                $unitCost=abs($delta)>0?$cost/abs($delta):(float)$m['purchase_price'];
                $type=(stripos($reason,'layu')!==false || stripos($reason,'rusak')!==false || stripos($reason,'patah')!==false)?'waste':'adjustment_out';
                $quantity=abs($delta);
                $pdo->prepare('UPDATE materials SET physical_stock=physical_stock-? WHERE id=?')->execute([$quantity,$materialId]);
            } else {
                $quantity=$delta; $unitCost=(float)$m['purchase_price']; $type='adjustment_in';
                $pdo->prepare('UPDATE materials SET physical_stock=physical_stock+? WHERE id=?')->execute([$quantity,$materialId]);
                $pdo->prepare('INSERT INTO stock_batches (material_id,batch_code,unit_cost,initial_qty,remaining_qty,received_at) VALUES (?,?,?,?,?,NOW())')
                    ->execute([$materialId,'ADJ-'.date('YmdHis').'-'.$materialId,$unitCost,$quantity,$quantity]);
            }
            $pdo->prepare('INSERT INTO inventory_movements (material_id,movement_type,quantity,unit_cost,reference_type,reference_id,note,created_by) VALUES (?,?,?,?,?,?,?,?)')
                ->execute([$materialId,$type,$quantity,$unitCost,'adjustment',$materialId,$reason,$userId]);
            audit($pdo,'stock_adjusted','material',$materialId,'Penyesuaian '.($delta>0?'+':'').$delta.' '.$m['unit'].'; '.$reason);
            $pdo->commit();
        } catch(Throwable $e) { if($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    }

    public static function consumeForProduction(PDO $pdo, int $workOrderId, array $usageRows, int $userId): array
    {
        $wo = query_one($pdo,'SELECT wo.*,oi.id AS order_item_id,oi.order_id FROM work_orders wo JOIN order_items oi ON oi.id=wo.order_item_id WHERE wo.id=? FOR UPDATE',[$workOrderId]);
        if (!$wo) throw new RuntimeException('Tiket produksi tidak ditemukan.');
        $orderItemId=(int)$wo['order_item_id'];
        $reservationRows = query_all($pdo,"SELECT r.id,r.material_id,r.quantity,m.name,m.unit,m.purchase_price FROM stock_reservations r JOIN materials m ON m.id=r.material_id WHERE r.order_item_id=? AND r.status='active' ORDER BY r.material_id FOR UPDATE",[$orderItemId]);
        $reserved=[]; foreach($reservationRows as $r) { $mid=(int)$r['material_id']; $reserved[$mid]=($reserved[$mid]??0)+(float)$r['quantity']; }

        $usage=[];
        foreach($usageRows as $row) {
            $mid=(int)($row['material_id']??0); if ($mid<=0) continue;
            $actual=max(0,(float)($row['actual_qty']??0)); $waste=max(0,(float)($row['wasted_qty']??0));
            if (!isset($usage[$mid])) $usage[$mid]=['actual'=>0.0,'waste'=>0.0];
            $usage[$mid]['actual'] += $actual; $usage[$mid]['waste'] += $waste;
        }
        if (!$usage) { foreach($reserved as $mid=>$q) $usage[$mid]=['actual'=>$q,'waste'=>0]; }
        foreach($reserved as $mid=>$q) if (!isset($usage[$mid])) $usage[$mid]=['actual'=>$q,'waste'=>0];
        ksort($usage);
        $allIds=array_unique(array_merge(array_keys($usage),array_keys($reserved))); sort($allIds);
        $materialRows=[];
        foreach($allIds as $mid) {
            $m=query_one($pdo,'SELECT id,name,unit,physical_stock,purchase_price FROM materials WHERE id=? FOR UPDATE',[$mid]);
            if(!$m) throw new RuntimeException('Bahan baku untuk pemakaian aktual tidak ditemukan.');
            $materialRows[$mid]=$m;
        }
        foreach($usage as $mid=>$u) {
            $total=$u['actual']+$u['waste']; $own=(float)($reserved[$mid]??0); $m=$materialRows[$mid];
            $r=query_one($pdo,"SELECT COALESCE(SUM(quantity),0) AS reserved FROM stock_reservations WHERE material_id=? AND status='active'",[$mid]);
            $free=(float)$m['physical_stock']-(float)$r['reserved'];
            $extra=max(0,$total-$own);
            if ($total > (float)$m['physical_stock']+0.0001 || $extra > $free+0.0001) {
                throw new RuntimeException('Pemakaian '.$m['name'].' melebihi stok bebas yang dapat digunakan. Periksa pemakaian aktual atau lakukan pengadaan.');
            }
        }
        $totalCost=0.0; $wasteCost=0.0;
        foreach($usage as $mid=>$u) {
            $total=$u['actual']+$u['waste']; if($total<=0) continue;
            $m=$materialRows[$mid];
            $cost=self::consumeFifo($pdo,(int)$mid,$total,(float)$m['purchase_price']);
            $totalCost += $cost;
            $avgCost=$cost/$total;
            $wasteCost += $avgCost*$u['waste'];
            $pdo->prepare('UPDATE materials SET physical_stock=physical_stock-? WHERE id=?')->execute([$total,$mid]);
            if($u['actual']>0) {
                $pdo->prepare("INSERT INTO inventory_movements (material_id,movement_type,quantity,unit_cost,reference_type,reference_id,note,created_by) VALUES (?,'production_use',?,?, 'work_order',?,?,?)")
                    ->execute([$mid,$u['actual'],$avgCost,$workOrderId,'Pemakaian aktual produksi',$userId]);
            }
            if($u['waste']>0) {
                $pdo->prepare("INSERT INTO inventory_movements (material_id,movement_type,quantity,unit_cost,reference_type,reference_id,note,created_by) VALUES (?,'waste',?,?, 'work_order',?,?,?)")
                    ->execute([$mid,$u['waste'],$avgCost,$workOrderId,'Susut/rusak saat perakitan',$userId]);
            }
            $pdo->prepare('INSERT INTO production_usages (work_order_id,material_id,planned_qty,actual_qty,wasted_qty,unit_cost,reason,created_by) VALUES (?,?,?,?,?,?,?,?)')
                ->execute([$workOrderId,$mid,(float)($reserved[$mid]??0),$u['actual'],$u['waste'],$avgCost,$u['waste']>0?'Terdapat bahan rusak/susut saat perakitan':null,$userId]);
        }
        foreach($reservationRows as $r) {
            $mid=(int)$r['material_id'];
            $total=(float)($usage[$mid]['actual']??0)+(float)($usage[$mid]['waste']??0);
            $own=(float)$reserved[$mid];
            $used=min($own,$total); $left=max(0,$own-$used);
            $pdo->prepare("UPDATE stock_reservations SET quantity=?,status=? WHERE id=?")
                ->execute([$used,$used>0?'consumed':'released',$r['id']]);
            if($left>0.0001) {
                $pdo->prepare("INSERT INTO stock_reservations (order_item_id,material_id,quantity,status) VALUES (?,?,?,'released')")
                    ->execute([$orderItemId,$mid,$left]);
            }
        }
        return ['material_cost'=>$totalCost,'waste_cost'=>$wasteCost];
    }

    private static function consumeFifo(PDO $pdo, int $materialId, float $quantity, float $fallbackUnitCost): float
    {
        $remaining=$quantity; $totalCost=0.0;
        $batches=query_all($pdo,'SELECT id,remaining_qty,unit_cost FROM stock_batches WHERE material_id=? AND remaining_qty>0 ORDER BY received_at ASC,id ASC FOR UPDATE',[$materialId]);
        foreach($batches as $b) {
            if($remaining<=0.0001) break;
            $available=(float)$b['remaining_qty']; $take=min($available,$remaining);
            if($take>0) {
                $pdo->prepare('UPDATE stock_batches SET remaining_qty=remaining_qty-? WHERE id=?')->execute([$take,$b['id']]);
                $totalCost += $take*(float)$b['unit_cost']; $remaining-=$take;
            }
        }
        if($remaining>0.0001) {
            // Opening stock should have matching batches; fail closed rather than silently corrupt FIFO/HPP.
            throw new RuntimeException('Saldo batch FIFO tidak sesuai dengan stok fisik. Minta Inventory melakukan rekonsiliasi sebelum produksi diselesaikan.');
        }
        return $totalCost;
    }

    /** Stok bebas (fisik - reservasi aktif) semua bahan aktif: [id => stok bebas]. */
    public static function freeStockMap(PDO $pdo): array
    {
        $map = [];
        foreach (query_all($pdo, "SELECT m.id,m.physical_stock-COALESCE((SELECT SUM(r.quantity) FROM stock_reservations r WHERE r.material_id=m.id AND r.status='active'),0) AS free FROM materials m WHERE m.is_active=1") as $r) $map[(int)$r['id']] = (float)$r['free'];
        return $map;
    }

    /** Bahan aktif dengan stok bebas <= stok minimum; yang habis paling atas. */
    public static function criticalMaterials(PDO $pdo): array
    {
        return query_all($pdo, "SELECT * FROM (SELECT m.id,m.name,m.unit,m.min_stock,m.physical_stock-COALESCE((SELECT SUM(r.quantity) FROM stock_reservations r WHERE r.material_id=m.id AND r.status='active'),0) AS free FROM materials m WHERE m.is_active=1) x WHERE x.free<=x.min_stock ORDER BY (x.free<=0) DESC,x.free-x.min_stock ASC,x.name");
    }

    /** Bahan kritis yang stok bebasnya turun dibanding snapshot sebelum transaksi. */
    public static function newlyCritical(array $critical, array $before): array
    {
        return array_values(array_filter($critical, fn($m) => isset($before[(int)$m['id']]) && (float)$m['free'] < $before[(int)$m['id']]));
    }
}
