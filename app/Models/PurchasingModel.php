<?php
declare(strict_types=1);
final class PurchasingModel
{
    public static function create(PDO $pdo, int $supplierId, array $items, string $notes, int $userId): int
    {
        $supplier=query_one($pdo,'SELECT id FROM suppliers WHERE id=? AND is_active=1',[$supplierId]);
        if(!$supplier) throw new RuntimeException('Pilih supplier aktif.');
        $clean=[];
        foreach($items as $row) {
            $mid=(int)($row['material_id']??0); $quantity=(float)($row['quantity']??0);
            if($mid<=0 || $quantity<=0) continue;
            $material=query_one($pdo,'SELECT id,name,purchase_price,is_active FROM materials WHERE id=?',[$mid]);
            if(!$material || !(int)$material['is_active']) throw new RuntimeException('Ada bahan yang tidak aktif atau tidak ditemukan.');
            $cost=isset($row['unit_cost']) && is_numeric($row['unit_cost'])?(float)$row['unit_cost']:(float)$material['purchase_price'];
            if($cost<0) throw new RuntimeException('Harga beli tidak boleh negatif.');
            if(!isset($clean[$mid])) $clean[$mid]=['quantity'=>0.0,'unit_cost'=>$cost];
            $clean[$mid]['quantity'] += $quantity;
            $clean[$mid]['unit_cost'] = $cost;
        }
        if(!$clean) throw new RuntimeException('Tambahkan minimal satu bahan pada Purchase Order.');
        $poNumber='PO-'.date('Ymd').'-'.strtoupper(bin2hex(random_bytes(3)));
        $pdo->beginTransaction();
        try {
            $pdo->prepare("INSERT INTO purchase_orders (po_number,supplier_id,status,notes,ordered_by) VALUES (?,?,'ordered',?,?)")->execute([$poNumber,$supplierId,$notes,$userId]);
            $poId=(int)$pdo->lastInsertId();
            $stmt=$pdo->prepare('INSERT INTO purchase_order_items (purchase_order_id,material_id,quantity_ordered,unit_cost) VALUES (?,?,?,?)');
            foreach($clean as $mid=>$row) $stmt->execute([$poId,$mid,$row['quantity'],$row['unit_cost']]);
            audit($pdo,'purchase_order_created','purchase_order',$poId,'Purchase Order '.$poNumber.' dibuat.');
            $pdo->commit(); return $poId;
        } catch(Throwable $e) { if($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    }

    public static function receive(PDO $pdo, int $poId, array $receivedInput, array $costInput, int $userId): void
    {
        $pdo->beginTransaction();
        try {
            $po=query_one($pdo,"SELECT po.*,s.name AS supplier_name FROM purchase_orders po JOIN suppliers s ON s.id=po.supplier_id WHERE po.id=? FOR UPDATE",[$poId]);
            if(!$po || $po['status']!=='ordered') throw new RuntimeException('Purchase Order tidak ditemukan atau sudah diterima.');
            $items=query_all($pdo,'SELECT poi.*,m.name AS material_name,m.sku FROM purchase_order_items poi JOIN materials m ON m.id=poi.material_id WHERE poi.purchase_order_id=? ORDER BY poi.material_id FOR UPDATE',[$poId]);
            $billAmount=0.0; $receivedAnything=false;
            foreach($items as $item) {
                $id=(int)$item['id']; $mid=(int)$item['material_id'];
                $qtyReceived=isset($receivedInput[$id]) && is_numeric($receivedInput[$id])?(float)$receivedInput[$id]:(float)$item['quantity_ordered'];
                $cost=isset($costInput[$id]) && is_numeric($costInput[$id])?(float)$costInput[$id]:(float)$item['unit_cost'];
                if($qtyReceived<0 || $qtyReceived>(float)$item['quantity_ordered']+0.0001) throw new RuntimeException('Jumlah diterima untuk '.$item['material_name'].' tidak valid.');
                if($cost<0) throw new RuntimeException('Harga beli batch tidak boleh negatif.');
                $pdo->prepare('UPDATE purchase_order_items SET quantity_received=? WHERE id=?')->execute([$qtyReceived,$id]);
                if($qtyReceived<=0) continue;
                $receivedAnything=true; $billAmount += $qtyReceived*$cost;
                $mat=query_one($pdo,'SELECT physical_stock FROM materials WHERE id=? FOR UPDATE',[$mid]);
                $pdo->prepare('UPDATE materials SET physical_stock=physical_stock+?,purchase_price=? WHERE id=?')->execute([$qtyReceived,$cost,$mid]);
                $batchCode=$po['po_number'].'-'.$item['sku'].'-'.date('His');
                $pdo->prepare('INSERT INTO stock_batches (material_id,purchase_order_item_id,batch_code,unit_cost,initial_qty,remaining_qty,received_at) VALUES (?,?,?,?,?,?,NOW())')
                    ->execute([$mid,$id,$batchCode,$cost,$qtyReceived,$qtyReceived]);
                $pdo->prepare("INSERT INTO inventory_movements (material_id,movement_type,quantity,unit_cost,reference_type,reference_id,note,created_by) VALUES (?,'purchase_in',?,?,'purchase_order',?,?,?)")
                    ->execute([$mid,$qtyReceived,$cost,$poId,'Penerimaan bahan dari '.$po['po_number'],$userId]);
            }
            if(!$receivedAnything) throw new RuntimeException('Masukkan jumlah barang yang diterima minimal satu item.');
            $pdo->prepare("UPDATE purchase_orders SET status='received',received_by=?,received_at=NOW() WHERE id=?")->execute([$userId,$poId]);
            $billNumber='BILL-'.$po['po_number'];
            $pdo->prepare("INSERT INTO supplier_bills (purchase_order_id,supplier_id,bill_number,amount,status) VALUES (?,?,?,?,'unpaid')")
                ->execute([$poId,$po['supplier_id'],$billNumber,$billAmount]);
            audit($pdo,'purchase_received','purchase_order',$poId,'Barang diterima. Tagihan supplier: '.money($billAmount));
            $pdo->commit();
        } catch(Throwable $e) { if($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    }
}
