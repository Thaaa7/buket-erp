<?php
declare(strict_types=1);
final class ProductionController
{
    public static function start(PDO $pdo, array $user): never
    {
        need_role(['admin','production']); OrderModel::startProduction($pdo, (int)($_POST['work_order_id'] ?? 0), (int)$user['id']);
        flash('success', 'Tiket produksi dipindahkan ke status Sedang Dirakit.'); action_redirect('?page=production');
    }

    public static function failQc(PDO $pdo, array $user): never
    {
        need_role(['admin','production']); OrderModel::failQc($pdo, (int)($_POST['work_order_id'] ?? 0), (int)$user['id'], post_str('notes'));
        flash('warning', 'QC belum lolos. Pesanan masuk antrean perakitan ulang. Catat bahan rusak pada pemakaian saat perakitan ulang diselesaikan.'); action_redirect('?page=production');
    }

    public static function complete(PDO $pdo, array $user): never
    {
        need_role(['admin','production']);
        $result = OrderModel::completeProduction($pdo, (int)($_POST['work_order_id'] ?? 0), (int)$user['id'], $_POST['usage'] ?? [], post_str('notes'));
        flash('success', 'Produksi selesai dan lolos QC. Stok, batch FIFO, biaya bahan, susut, dan status pesanan telah diperbarui. HPP bahan tercatat '.money($result['material_cost']).'.'); action_redirect('?page=production');
    }
}
