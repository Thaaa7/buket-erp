<?php
declare(strict_types=1);
final class OrderModel
{
    public static function create(PDO $pdo, array $data, int $userId): int
    {
        $pdo->beginTransaction();
        try {
            $customerId=(int)($data['customer_id']??0);
            if(!$customerId || !query_one($pdo,'SELECT id FROM customers WHERE id=?',[$customerId])) throw new RuntimeException('Pilih pelanggan yang valid.');
            $type=($data['order_type']??'catalog')==='custom'?'custom':'catalog';
            $method=($data['payment_method']??'dp')==='full'?'full':'dp';
            $dueAt=trim((string)($data['due_at']??'')); $dueAt=$dueAt!==''?str_replace('T',' ',$dueAt).(strlen($dueAt)===16?':00':''):null;
            $notes=trim((string)($data['notes']??''));
            $reference=(string)($data['reference_image']??'');
            $itemName=''; $productId=null; $quantity=1; $subtotal=0.0; $serviceFee=0.0; $total=0.0; $customRows=[];

            if($type==='catalog') {
                $productId=(int)($data['product_id']??0); $quantity=max(1,min(100,(int)($data['quantity']??1)));
                $product=query_one($pdo,'SELECT * FROM products WHERE id=? AND is_active=1',[$productId]);
                if(!$product) throw new RuntimeException('Pilih produk katalog yang aktif.');
                $bomCount=(int)(query_one($pdo,'SELECT COUNT(*) AS c FROM product_bom WHERE product_id=?',[$productId])['c']??0);
                if($bomCount===0) throw new RuntimeException('Produk katalog belum memiliki resep bahan (BOM).');
                $itemName=$product['name']; $subtotal=(float)$product['sale_price']*$quantity; $total=$subtotal;
                $customRows=[];
                self::checkRequirements($pdo,InventoryModel::plannedComponentsForProduct($pdo,$productId,$quantity));
            } else {
                $componentInput=$data['components']??[];
                foreach($componentInput as $component) {
                    $mid=(int)($component['material_id']??0); $q=(float)($component['quantity']??0);
                    if($mid<=0 || $q<=0) continue;
                    $material=query_one($pdo,'SELECT id,name,unit,sale_price,purchase_price,is_active FROM materials WHERE id=?',[$mid]);
                    if(!$material || !(int)$material['is_active']) throw new RuntimeException('Ada bahan kustom yang tidak aktif atau tidak ditemukan.');
                    $customRows[$mid]=($customRows[$mid]??['material'=>$material,'quantity'=>0]);
                    $customRows[$mid]['quantity'] += $q;
                }
                if(!$customRows) throw new RuntimeException('Tambahkan minimal satu bahan untuk buket kustom.');
                $serviceFeeId=(int)($data['service_fee_id']??0);
                $fee=query_one($pdo,'SELECT * FROM service_fees WHERE id=? AND is_active=1',[$serviceFeeId]);
                if(!$fee) throw new RuntimeException('Pilih ukuran dan tarif jasa rangkai.');
                foreach($customRows as $mid=>$row) {
                    $subtotal += $row['quantity']*(float)$row['material']['sale_price'];
                }
                $serviceFee=(float)$fee['fee']; $total=$subtotal+$serviceFee;
                $itemName='Buket Kustom '.$fee['label'];
                self::checkRequirements($pdo,array_map(fn($row)=>['material_id'=>(int)$row['material']['id'],'quantity'=>(float)$row['quantity'],'name'=>$row['material']['name']],array_values($customRows)));
            }
            if($total<=0) throw new RuntimeException('Total pesanan harus lebih besar dari nol.');
            $paymentAmount=$method==='full'?$total:(float)($data['initial_payment']??0);
            if($paymentAmount<=0 || $paymentAmount>$total) throw new RuntimeException('Nominal pembayaran awal tidak valid.');
            if($type==='custom' && $method==='dp' && $paymentAmount < $total*0.5) throw new RuntimeException('Untuk pesanan kustom, DP minimal 50% dari total pesanan.');
            if($method==='full') $paymentAmount=$total;

            $orderNumber='BK-'.date('Ymd').'-'.strtoupper(bin2hex(random_bytes(3)));
            $stmt=$pdo->prepare("INSERT INTO orders (order_number,customer_id,order_type,payment_method,payment_status,order_status,due_at,subtotal,service_fee,discount_amount,total_amount,notes,reference_image,created_by) VALUES (?,?,?,?,'pending_verification','pending_payment',?,?,?,0,?,?,?,?)");
            $stmt->execute([$orderNumber,$customerId,$type,$method,$dueAt,$subtotal,$serviceFee,$total,$notes,$reference,$userId]);
            $orderId=(int)$pdo->lastInsertId();
            $itemStmt=$pdo->prepare('INSERT INTO order_items (order_id,product_id,item_name,quantity,unit_price,line_total) VALUES (?,?,?,?,?,?)');
            $unitPrice=$total/$quantity;
            $itemStmt->execute([$orderId,$productId,$itemName,$quantity,$unitPrice,$total]);
            $itemId=(int)$pdo->lastInsertId();
            if($type==='custom') {
                $insert=$pdo->prepare('INSERT INTO custom_order_components (order_item_id,material_id,quantity,unit_sale_price,unit_cost_snapshot,subtotal) VALUES (?,?,?,?,?,?)');
                foreach($customRows as $mid=>$row) $insert->execute([$itemId,$mid,$row['quantity'],$row['material']['sale_price'],$row['material']['purchase_price'],$row['quantity']*(float)$row['material']['sale_price']]);
            }
            // Stok bebas langsung terpotong saat pesanan dibuat agar bunga tidak terjual dua kali.
            InventoryModel::reserveOrderItem($pdo,$itemId,$userId);
            $paymentType=$method==='full'?'full':'dp';
            $pdo->prepare("INSERT INTO payments (order_id,payment_type,amount,method,status,notes,created_by) VALUES (?,?,?,?,'pending',?,?)")
                ->execute([$orderId,$paymentType,$paymentAmount,(string)($data['payment_channel']??'bank_transfer'),'Menunggu verifikasi Finance',$userId]);
            audit($pdo,'order_created','order',$orderId,'Pesanan '.$orderNumber.' dibuat; menunggu verifikasi pembayaran.');
            $pdo->commit();
            return $orderId;
        } catch(Throwable $e) { if($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    }

    private static function checkRequirements(PDO $pdo, array $requirements): void
    {
        $need=[]; foreach($requirements as $r) { $mid=(int)$r['material_id']; $need[$mid]=($need[$mid]??0)+(float)$r['quantity']; }
        ksort($need);
        foreach($need as $mid=>$q) {
            $m=query_one($pdo,'SELECT id,name,physical_stock FROM materials WHERE id=? FOR UPDATE',[$mid]);
            if(!$m) throw new RuntimeException('Bahan pesanan tidak ditemukan.');
            $r=query_one($pdo,"SELECT COALESCE(SUM(quantity),0) reserved FROM stock_reservations WHERE material_id=? AND status='active'",[$mid]);
            $available=(float)$m['physical_stock']-(float)$r['reserved'];
            if($available+0.0001<$q) throw new RuntimeException('Stok '.$m['name'].' belum mencukupi. Bebas: '.qty(max(0,$available)).', dibutuhkan: '.qty($q).'.');
        }
    }

    public static function verifyPayment(PDO $pdo, int $paymentId, int $financeUserId): void
    {
        $pdo->beginTransaction();
        try {
            $payment=query_one($pdo,'SELECT p.*,o.order_number,o.order_status,o.payment_status,o.total_amount FROM payments p JOIN orders o ON o.id=p.order_id WHERE p.id=? FOR UPDATE',[$paymentId]);
            if(!$payment || $payment['status']!=='pending') throw new RuntimeException('Pembayaran tidak ditemukan atau sudah diproses.');
            $orderId=(int)$payment['order_id'];
            if($payment['payment_type']==='refund') {
                $pdo->prepare("UPDATE payments SET status='verified',verified_by=?,verified_at=NOW() WHERE id=?")->execute([$financeUserId,$paymentId]);
                $pdo->prepare("INSERT INTO cash_transactions (direction,category,description,amount,reference_type,reference_id,recorded_by) VALUES ('out','refund',?,?, 'payment',?,?)")
                    ->execute(['Pengembalian dana pesanan '.$payment['order_number'], $payment['amount'],$paymentId,$financeUserId]);
                $pdo->prepare("UPDATE orders SET payment_status='unpaid' WHERE id=?")->execute([$orderId]);
                audit($pdo,'refund_verified','payment',$paymentId,'Refund diverifikasi untuk '.$payment['order_number']);
                $pdo->commit(); return;
            }
            if(in_array($payment['order_status'],['cancelled','delivered'],true)) throw new RuntimeException('Pesanan yang dibatalkan atau selesai tidak dapat menerima verifikasi pembayaran baru.');
            if($payment['order_status']==='pending_payment') {
                $items=query_all($pdo,'SELECT id FROM order_items WHERE order_id=? ORDER BY id',[$orderId]);
                if(!$items) throw new RuntimeException('Item pesanan tidak tersedia.');
                foreach($items as $item) InventoryModel::reserveOrderItem($pdo,(int)$item['id'],$financeUserId);
            }
            $pdo->prepare("UPDATE payments SET status='verified',verified_by=?,verified_at=NOW() WHERE id=?")->execute([$financeUserId,$paymentId]);
            $pdo->prepare("INSERT INTO cash_transactions (direction,category,description,amount,reference_type,reference_id,recorded_by) VALUES ('in','sales_payment',?,?, 'payment',?,?)")
                ->execute(['Pembayaran pesanan '.$payment['order_number'],$payment['amount'],$paymentId,$financeUserId]);
            $sum=query_one($pdo,"SELECT COALESCE(SUM(amount),0) paid FROM payments WHERE order_id=? AND status='verified' AND payment_type<>'refund'",[$orderId]);
            $paid=(float)$sum['paid']; $paymentStatus=$paid+0.0001 >= (float)$payment['total_amount']?'paid':'dp';
            $pdo->prepare('UPDATE orders SET payment_status=?,order_status=CASE WHEN order_status=\'pending_payment\' THEN \'waiting_production\' ELSE order_status END,confirmed_at=COALESCE(confirmed_at,LOCALTIMESTAMP) WHERE id=?')
                ->execute([$paymentStatus,$orderId]);
            if($payment['order_status']==='pending_payment') {
                $items=query_all($pdo,'SELECT id FROM order_items WHERE order_id=?',[$orderId]);
                foreach($items as $item) $pdo->prepare("INSERT INTO work_orders (order_item_id,status,qc_status) VALUES (?,'waiting','pending')")->execute([$item['id']]);
            }
            audit($pdo,'payment_verified','payment',$paymentId,'Pembayaran '.$payment['order_number'].' diverifikasi; status '.$paymentStatus);
            $pdo->commit();
        } catch(Throwable $e) { if($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    }

    public static function rejectPayment(PDO $pdo, int $paymentId, int $userId, string $reason): void
    {
        $reason=$reason!==''?$reason:'Bukti/nominal pembayaran tidak valid';
        $pdo->beginTransaction();
        try {
            $p=query_one($pdo,"SELECT p.*,o.order_status FROM payments p JOIN orders o ON o.id=p.order_id WHERE p.id=? AND p.status='pending' FOR UPDATE",[$paymentId]);
            if(!$p) throw new RuntimeException('Pembayaran sudah diproses atau tidak ditemukan.');
            $pdo->prepare("UPDATE payments SET status='rejected',verified_by=?,verified_at=NOW(),notes=CONCAT(COALESCE(notes,''),' | Ditolak: ',CAST(? AS TEXT)) WHERE id=?")
                ->execute([$userId,$reason,$paymentId]);
            if(in_array($p['payment_type'],['dp','full'],true) && $p['order_status']==='pending_payment') {
                // Pembayaran awal ditolak: pesanan batal dan bunga yang sudah dipesan kembali ke stok bebas.
                foreach(query_all($pdo,'SELECT id FROM order_items WHERE order_id=?',[$p['order_id']]) as $item)
                    InventoryModel::releaseOrderItem($pdo,(int)$item['id'],$userId,'Reservasi dilepas karena pembayaran awal ditolak');
                $pdo->prepare("UPDATE orders SET order_status='cancelled',payment_status='unpaid' WHERE id=?")->execute([$p['order_id']]);
            }
            if($p['payment_type']==='refund') {
                // Refund ditolak berarti dana ditahan sesuai keputusan/kebijakan toko; pesanan tetap batal.
                $pdo->prepare("UPDATE orders SET payment_status='unpaid' WHERE id=? AND order_status='cancelled'")->execute([$p['order_id']]);
            }
            audit($pdo,'payment_rejected','payment',$paymentId,$reason);
            $pdo->commit();
        } catch(Throwable $e) { if($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    }

    public static function addBalancePayment(PDO $pdo, int $orderId, float $amount, string $method, int $userId): void
    {
        $pdo->beginTransaction();
        try {
            $order=query_one($pdo,'SELECT * FROM orders WHERE id=? FOR UPDATE',[$orderId]);
            if(!$order || $order['payment_status']!=='dp' || $order['order_status']==='cancelled') throw new RuntimeException('Pesanan tidak memiliki sisa tagihan yang dapat dibayar.');
            $sum=query_one($pdo,"SELECT COALESCE(SUM(amount),0) paid FROM payments WHERE order_id=? AND status='verified' AND payment_type<>'refund'",[$orderId]);
            $remaining=(float)$order['total_amount']-(float)$sum['paid'];
            if($remaining<=0.0001) throw new RuntimeException('Pesanan sudah lunas.');
            if($amount<=0 || $amount>$remaining+0.0001) throw new RuntimeException('Nominal pelunasan tidak valid. Sisa tagihan: '.money($remaining));
            $pdo->prepare("INSERT INTO payments (order_id,payment_type,amount,method,status,notes,created_by) VALUES (?,'balance',?,?,'pending','Menunggu verifikasi pelunasan',?)")
                ->execute([$orderId,$amount,$method,$userId]);
            audit($pdo,'balance_payment_created','order',$orderId,'Pembayaran pelunasan menunggu verifikasi.');
            $pdo->commit();
        } catch(Throwable $e) { if($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    }

    public static function startProduction(PDO $pdo, int $workOrderId, int $userId): void
    {
        $pdo->beginTransaction();
        try {
            $wo=query_one($pdo,'SELECT wo.*,oi.order_id FROM work_orders wo JOIN order_items oi ON oi.id=wo.order_item_id WHERE wo.id=? FOR UPDATE',[$workOrderId]);
            if(!$wo || !in_array($wo['status'],['waiting','rework'],true)) throw new RuntimeException('Tiket tidak berada pada status yang dapat mulai/lanjut dirakit.');
            $o=query_one($pdo,'SELECT * FROM orders WHERE id=? FOR UPDATE',[$wo['order_id']]);
            if(!$o || !in_array($o['payment_status'],['dp','paid'],true) || $o['order_status']==='cancelled') throw new RuntimeException('Pesanan belum dikonfirmasi Finance.');
            $pdo->prepare("UPDATE work_orders SET status='assembling',qc_status='pending',started_by=?,started_at=COALESCE(started_at,NOW()) WHERE id=?")->execute([$userId,$workOrderId]);
            $pdo->prepare("UPDATE orders SET order_status='in_production' WHERE id=?")->execute([$wo['order_id']]);
            audit($pdo,'production_started','work_order',$workOrderId,'Produksi dimulai/dilanjutkan.');
            $pdo->commit();
        } catch(Throwable $e) { if($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    }

    public static function failQc(PDO $pdo, int $workOrderId, int $userId, string $notes): void
    {
        $pdo->beginTransaction();
        try {
            $wo=query_one($pdo,'SELECT wo.*,oi.order_id FROM work_orders wo JOIN order_items oi ON oi.id=wo.order_item_id WHERE wo.id=? FOR UPDATE',[$workOrderId]);
            if(!$wo || $wo['status']!=='assembling') throw new RuntimeException('QC hanya dapat dilakukan setelah perakitan dimulai.');
            $pdo->prepare("UPDATE work_orders SET status='rework',qc_status='failed',production_notes=? WHERE id=?")->execute([$notes!==''?$notes:'Tidak lolos QC; perlu perbaikan.',$workOrderId]);
            $pdo->prepare("UPDATE orders SET order_status='rework' WHERE id=?")->execute([$wo['order_id']]);
            audit($pdo,'qc_failed','work_order',$workOrderId,$notes);
            $pdo->commit();
        } catch(Throwable $e) { if($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    }

    public static function completeProduction(PDO $pdo, int $workOrderId, int $userId, array $usageRows, string $notes=''): array
    {
        $pdo->beginTransaction();
        try {
            $wo=query_one($pdo,'SELECT wo.*,oi.order_id,oi.id AS order_item_id FROM work_orders wo JOIN order_items oi ON oi.id=wo.order_item_id WHERE wo.id=? FOR UPDATE',[$workOrderId]);
            if(!$wo || !in_array($wo['status'],['assembling','rework'],true)) throw new RuntimeException('Tiket harus berstatus sedang dirakit atau perakitan ulang.');
            $cost=InventoryModel::consumeForProduction($pdo,$workOrderId,$usageRows,$userId);
            $pdo->prepare("UPDATE work_orders SET status='completed',qc_status='passed',production_notes=?,completed_by=?,completed_at=NOW() WHERE id=?")
                ->execute([$notes,$userId,$workOrderId]);
            $pdo->prepare("UPDATE orders SET order_status='ready' WHERE id=?")->execute([$wo['order_id']]);
            audit($pdo,'production_completed','work_order',$workOrderId,'Lolos QC; nilai pemakaian bahan '.money($cost['material_cost']));
            $pdo->commit(); return $cost;
        } catch(Throwable $e) { if($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    }

    public static function deliver(PDO $pdo, int $orderId, int $userId): void
    {
        $order=query_one($pdo,'SELECT * FROM orders WHERE id=?',[$orderId]);
        if(!$order || $order['order_status']!=='ready') throw new RuntimeException('Buket belum siap diserahkan.');
        if($order['payment_status']!=='paid') throw new RuntimeException('Buket belum dapat diserahkan karena masih ada sisa tagihan.');
        $pdo->prepare("UPDATE orders SET order_status='delivered',completed_at=NOW() WHERE id=?")->execute([$orderId]);
        audit($pdo,'order_delivered','order',$orderId,'Pesanan diserahkan kepada pelanggan.');
    }

    public static function cancel(PDO $pdo, int $orderId, int $userId, string $reason): void
    {
        $pdo->beginTransaction();
        try {
            $o=query_one($pdo,'SELECT * FROM orders WHERE id=? FOR UPDATE',[$orderId]);
            if(!$o || !in_array($o['order_status'],['pending_payment','waiting_production','confirmed'],true)) throw new RuntimeException('Pesanan hanya dapat dibatalkan sebelum proses produksi dimulai.');
            $items=query_all($pdo,'SELECT id FROM order_items WHERE order_id=?',[$orderId]);
            foreach($items as $item) {
                InventoryModel::releaseOrderItem($pdo,(int)$item['id'],$userId,'Reservasi dilepas karena pesanan dibatalkan');
                $pdo->prepare("UPDATE work_orders SET status='cancelled',production_notes=? WHERE order_item_id=? AND status='waiting'")->execute([$reason,$item['id']]);
            }
            $paid=query_one($pdo,"SELECT COALESCE(SUM(amount),0) AS total FROM payments WHERE order_id=? AND status='verified' AND payment_type<>'refund'",[$orderId]);
            $verified=(float)$paid['total'];
            $pdo->prepare("UPDATE payments SET status='rejected',notes=CONCAT(COALESCE(notes,''),' | Pesanan dibatalkan') WHERE order_id=? AND status='pending' AND payment_type<>'refund'")->execute([$orderId]);
            $paymentStatus='unpaid';
            if($verified>0) {
                $pdo->prepare("INSERT INTO payments (order_id,payment_type,amount,method,status,notes,created_by) VALUES (?,'refund',?,'bank_transfer','pending',?,?)")
                    ->execute([$orderId,$verified,'Refund menunggu keputusan/verifikasi Finance setelah pembatalan: '.$reason,$userId]);
                $paymentStatus='refund_pending';
            }
            $pdo->prepare("UPDATE orders SET order_status='cancelled',payment_status=? WHERE id=?")->execute([$paymentStatus,$orderId]);
            audit($pdo,'order_cancelled','order',$orderId,$reason);
            $pdo->commit();
        } catch(Throwable $e) { if($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    }
}
