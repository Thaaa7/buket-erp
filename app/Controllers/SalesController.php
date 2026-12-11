<?php
declare(strict_types=1);
final class SalesController
{
    public static function saveOrder(PDO $pdo, array $user): never
    {
        need_role(['admin','sales']);
        $data = $_POST; $data['reference_image'] = self::uploadReferenceImage();
        $orderId = OrderModel::create($pdo, $data, (int)$user['id']);
        flash('success', 'Pesanan berhasil dibuat dan stok bebas bahan sudah dipotong (direservasi). Tiket produksi dibuat setelah Finance memverifikasi pembayaran.');
        action_redirect('?page=orders&view='.$orderId);
    }

    public static function addBalancePayment(PDO $pdo, array $user): never
    {
        need_role(['admin','sales','finance']);
        OrderModel::addBalancePayment($pdo, (int)($_POST['order_id'] ?? 0), post_num('amount'), post_str('method','bank_transfer'), (int)$user['id']);
        flash('success', 'Pembayaran pelunasan tercatat dan menunggu verifikasi Finance.'); action_redirect('?page=orders&view='.(int)($_POST['order_id'] ?? 0));
    }

    public static function deliver(PDO $pdo, array $user): never
    {
        need_role(['admin','sales','finance']); OrderModel::deliver($pdo, (int)($_POST['order_id'] ?? 0), (int)$user['id']);
        flash('success', 'Buket diserahkan kepada pelanggan dan pesanan ditandai selesai.'); action_redirect('?page=orders&view='.(int)($_POST['order_id'] ?? 0));
    }

    public static function cancel(PDO $pdo, array $user): never
    {
        need_role(['admin','sales']); OrderModel::cancel($pdo, (int)($_POST['order_id'] ?? 0), (int)$user['id'], post_str('reason'));
        flash('success', 'Pesanan dibatalkan sebelum produksi. Reservasi dilepas dan refund (bila ada pembayaran terverifikasi) menunggu Finance.'); action_redirect('?page=orders');
    }

    private static function uploadReferenceImage(): string
    {
        if (empty($_FILES['reference_image']['name']) || !is_uploaded_file($_FILES['reference_image']['tmp_name'])) return '';
        if ((int)$_FILES['reference_image']['size'] > 3*1024*1024) throw new RuntimeException('Gambar referensi maksimal 3 MB.');
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($_FILES['reference_image']['tmp_name']);
        $types = ['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];
        if (!isset($types[$mime])) throw new RuntimeException('Format gambar harus JPG, PNG, atau WebP.');
        $name = 'ref-'.bin2hex(random_bytes(12)).'.'.$types[$mime];
        $dir = BASE_PATH.'/storage/uploads';
        if (!is_dir($dir) && !mkdir($dir, 0755, true)) throw new RuntimeException('Folder upload tidak dapat dibuat.');
        if (!move_uploaded_file($_FILES['reference_image']['tmp_name'], $dir.'/'.$name)) throw new RuntimeException('Gagal menyimpan gambar referensi.');
        return 'storage/uploads/'.$name;
    }
}
