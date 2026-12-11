<?php
declare(strict_types=1);
final class FinanceModel
{
    public static function recordExpense(PDO $pdo, string $date, string $category, string $description, float $amount, string $method, int $userId): void
    {
        if($amount<=0) throw new RuntimeException('Nominal pengeluaran harus lebih besar dari nol.');
        if($category==='') throw new RuntimeException('Pilih kategori pengeluaran.');
        if($description==='') throw new RuntimeException('Deskripsi pengeluaran wajib diisi.');
        $pdo->beginTransaction();
        try {
            $pdo->prepare('INSERT INTO expenses (expense_date,category,description,amount,method,recorded_by) VALUES (?,?,?,?,?,?)')->execute([$date?:date('Y-m-d'),$category,$description,$amount,$method,$userId]);
            $id=(int)$pdo->lastInsertId();
            $pdo->prepare("INSERT INTO cash_transactions (direction,category,description,amount,reference_type,reference_id,recorded_by) VALUES ('out','operational_expense',?,?, 'expense',?,?)")
                ->execute([$description,$amount,$id,$userId]);
            audit($pdo,'expense_recorded','expense',$id,$description.' — '.money($amount));
            $pdo->commit();
        } catch(Throwable $e) { if($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    }

    public static function paySupplierBill(PDO $pdo, int $billId, float $amount, string $method, string $reference, int $userId): void
    {
        if($amount<=0) throw new RuntimeException('Nominal pembayaran supplier harus lebih besar dari nol.');
        $pdo->beginTransaction();
        try {
            $bill=query_one($pdo,'SELECT sb.*,s.name AS supplier_name FROM supplier_bills sb JOIN suppliers s ON s.id=sb.supplier_id WHERE sb.id=? FOR UPDATE',[$billId]);
            if(!$bill) throw new RuntimeException('Tagihan supplier tidak ditemukan.');
            $remaining=(float)$bill['amount']-(float)$bill['paid_amount'];
            if($remaining<=0.0001) throw new RuntimeException('Tagihan supplier sudah lunas.');
            if($amount>$remaining+0.0001) throw new RuntimeException('Pembayaran melebihi sisa tagihan '.money($remaining).'.');
            $pdo->prepare('INSERT INTO supplier_bill_payments (supplier_bill_id,amount,method,reference,paid_by) VALUES (?,?,?,?,?)')->execute([$billId,$amount,$method,$reference,$userId]);
            $newPaid=(float)$bill['paid_amount']+$amount;
            $status=$newPaid+0.0001 >= (float)$bill['amount']?'paid':'partially_paid';
            $pdo->prepare('UPDATE supplier_bills SET paid_amount=?,status=? WHERE id=?')->execute([$newPaid,$status,$billId]);
            $pdo->prepare("INSERT INTO cash_transactions (direction,category,description,amount,reference_type,reference_id,recorded_by) VALUES ('out','supplier_payment',?,?, 'supplier_bill',?,?)")
                ->execute(['Pembayaran supplier '.$bill['supplier_name'].' / '.$bill['bill_number'],$amount,$billId,$userId]);
            audit($pdo,'supplier_bill_paid','supplier_bill',$billId,'Pembayaran '.money($amount).' untuk '.$bill['bill_number']);
            $pdo->commit();
        } catch(Throwable $e) { if($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    }
}
