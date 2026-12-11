<?php
declare(strict_types=1);
final class PurchasingController
{
    public static function saveSupplier(PDO $pdo, array $user): never
    {
        need_role(['admin','purchasing']);
        $name = post_str('name'); if ($name === '') throw new RuntimeException('Nama supplier wajib diisi.');
        $sid = (int)($_POST['supplier_id'] ?? 0);
        if ($sid) $pdo->prepare('UPDATE suppliers SET name=?,contact_person=?,phone=?,email=?,address=?,is_active=? WHERE id=?')->execute([$name,post_str('contact_person')?:null,post_str('phone')?:null,post_str('email')?:null,post_str('address')?:null,(int)isset($_POST['is_active']),$sid]);
        else { $pdo->prepare('INSERT INTO suppliers (name,contact_person,phone,email,address) VALUES (?,?,?,?,?)')->execute([$name,post_str('contact_person')?:null,post_str('phone')?:null,post_str('email')?:null,post_str('address')?:null]); $sid = (int)$pdo->lastInsertId(); }
        audit($pdo, 'supplier_saved', 'supplier', $sid, $name); flash('success', 'Data supplier berhasil disimpan.'); action_redirect('?page=suppliers');
    }

    public static function savePurchaseOrder(PDO $pdo, array $user): never
    {
        need_role(['admin','purchasing']);
        $poId = PurchasingModel::create($pdo, (int)($_POST['supplier_id'] ?? 0), $_POST['items'] ?? [], post_str('notes'), (int)$user['id']);
        flash('success', 'Purchase Order berhasil dibuat. Stok bertambah setelah barang diterima dan dikonfirmasi.'); action_redirect('?page=purchasing&view='.$poId);
    }

    public static function receivePurchaseOrder(PDO $pdo, array $user): never
    {
        need_role(['admin','purchasing','inventory']);
        PurchasingModel::receive($pdo, (int)($_POST['purchase_order_id'] ?? 0), $_POST['received'] ?? [], $_POST['cost'] ?? [], (int)$user['id']);
        flash('success', 'Penerimaan bahan dikonfirmasi. Stok fisik, batch FIFO, mutasi, dan tagihan supplier diperbarui.'); action_redirect('?page=purchasing');
    }
}
