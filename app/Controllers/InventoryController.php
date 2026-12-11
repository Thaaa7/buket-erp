<?php
declare(strict_types=1);
final class InventoryController
{
    public static function saveMaterial(PDO $pdo, array $user): never
    {
        need_role(['admin','inventory']);
        $name = post_str('name'); $sku = post_str('sku'); $unit = post_str('unit');
        if ($name === '' || $sku === '' || $unit === '') throw new RuntimeException('SKU, nama bahan, dan satuan wajib diisi.');
        $category = post_str('category','other'); $allowed = ['flower','filler','foliage','wrapping','ribbon','card','basket','foam','accessory','other'];
        if (!in_array($category, $allowed, true)) $category = 'other';
        $mid = (int)($_POST['material_id'] ?? 0); $purchase = max(0, post_num('purchase_price')); $sale = max(0, post_num('sale_price')); $min = max(0, post_num('min_stock')); $perishable = (int)isset($_POST['is_perishable']); $active = (int)isset($_POST['is_active']);
        if ($mid) $pdo->prepare('UPDATE materials SET sku=?,name=?,category=?,unit=?,purchase_price=?,sale_price=?,min_stock=?,is_perishable=?,is_active=? WHERE id=?')->execute([$sku,$name,$category,$unit,$purchase,$sale,$min,$perishable,$active,$mid]);
        else { $pdo->prepare('INSERT INTO materials (sku,name,category,unit,purchase_price,sale_price,min_stock,is_perishable,is_active,physical_stock) VALUES (?,?,?,?,?,?,?,?,?,0)')->execute([$sku,$name,$category,$unit,$purchase,$sale,$min,$perishable,$active]); $mid = (int)$pdo->lastInsertId(); }
        audit($pdo, 'material_saved', 'material', $mid, $name); flash('success', 'Data bahan baku berhasil disimpan.'); action_redirect('?page=materials');
    }

    public static function adjustStock(PDO $pdo, array $user): never
    {
        need_role(['admin']);
        InventoryModel::adjustStock($pdo, (int)($_POST['material_id'] ?? 0), post_num('delta'), post_str('reason'), (int)$user['id']);
        flash('success', 'Penyesuaian stok telah disetujui Owner/Admin dan dicatat pada mutasi.'); action_redirect('?page=inventory');
    }
}
