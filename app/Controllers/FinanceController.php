<?php
declare(strict_types=1);
final class FinanceController
{
    public static function verifyPayment(PDO $pdo, array $user): never
    {
        need_role(['admin','finance']);
        OrderModel::verifyPayment($pdo, (int)($_POST['payment_id'] ?? 0), (int)$user['id']);
        flash('success', 'Pembayaran berhasil diverifikasi. Status pesanan, tiket produksi, dan kas masuk telah disinkronkan.'); action_redirect('?page=finance');
    }

    public static function rejectPayment(PDO $pdo, array $user): never
    {
        need_role(['admin','finance']); OrderModel::rejectPayment($pdo, (int)($_POST['payment_id'] ?? 0), (int)$user['id'], post_str('reason'));
        flash('success', 'Pembayaran ditolak dan alasannya dicatat. Jika ini pembayaran awal, pesanan dibatalkan dan stok dikembalikan.'); action_redirect('?page=finance');
    }

    public static function paySupplierBill(PDO $pdo, array $user): never
    {
        need_role(['admin','finance']); FinanceModel::paySupplierBill($pdo, (int)($_POST['bill_id'] ?? 0), post_num('amount'), post_str('method','bank_transfer'), post_str('reference'), (int)$user['id']);
        flash('success', 'Pembayaran tagihan supplier berhasil dicatat dan saldo kas keluar diperbarui.'); action_redirect('?page=finance');
    }

    public static function recordExpense(PDO $pdo, array $user): never
    {
        need_role(['admin','finance']); FinanceModel::recordExpense($pdo, post_str('expense_date', date('Y-m-d')), post_str('category'), post_str('description'), post_num('amount'), post_str('method','cash'), (int)$user['id']);
        flash('success', 'Pengeluaran operasional berhasil dicatat.'); action_redirect('?page=finance');
    }
}
