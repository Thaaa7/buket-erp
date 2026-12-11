<?php
declare(strict_types=1);
final class ProductController
{
    public static function saveProduct(PDO $pdo, array $user): never
    {
        need_role(['admin']);
        $sku = post_str('sku'); $name = post_str('name'); $size = post_str('size','M'); $price = post_num('sale_price');
        if ($sku === '' || $name === '' || $price < 0) throw new RuntimeException('SKU, nama produk, dan harga valid wajib diisi.');
        if (!in_array($size, ['S','M','L','Vase'], true)) $size = 'M';
        $pid = (int)($_POST['product_id'] ?? 0); $active = (int)isset($_POST['is_active']);
        if ($pid) $pdo->prepare('UPDATE products SET sku=?,name=?,description=?,size=?,sale_price=?,is_active=? WHERE id=?')->execute([$sku,$name,post_str('description')?:null,$size,$price,$active,$pid]);
        else { $pdo->prepare('INSERT INTO products (sku,name,description,size,sale_price,is_active) VALUES (?,?,?,?,?,?)')->execute([$sku,$name,post_str('description')?:null,$size,$price,$active]); $pid = (int)$pdo->lastInsertId(); }
        audit($pdo, 'product_saved', 'product', $pid, $name); flash('success', 'Produk katalog berhasil disimpan. Tambahkan resep BOM sebelum menerima pesanan.'); action_redirect('?page=products');
    }

    public static function saveRecipe(PDO $pdo, array $user): never
    {
        need_role(['admin']);
        $pid = (int)($_POST['product_id'] ?? 0); if (!query_one($pdo, 'SELECT id FROM products WHERE id=?', [$pid])) throw new RuntimeException('Pilih produk valid.');
        $clean = []; foreach ($_POST['items'] ?? [] as $row) { $mid = (int)($row['material_id'] ?? 0); $q = (float)($row['quantity'] ?? 0); if ($mid > 0 && $q > 0) $clean[$mid] = ($clean[$mid] ?? 0) + $q; }
        if (!$clean) throw new RuntimeException('Resep harus mempunyai minimal satu bahan dengan jumlah lebih dari nol.');
        $pdo->beginTransaction();
        try { $pdo->prepare('DELETE FROM product_bom WHERE product_id=?')->execute([$pid]); $st = $pdo->prepare('INSERT INTO product_bom (product_id,material_id,quantity) VALUES (?,?,?)'); foreach ($clean as $mid => $q) $st->execute([$pid,$mid,$q]); audit($pdo, 'recipe_saved', 'product', $pid, 'Resep BOM diperbarui.'); $pdo->commit(); }
        catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
        flash('success', 'Resep BOM produk berhasil disimpan.'); action_redirect('?page=products');
    }
}
