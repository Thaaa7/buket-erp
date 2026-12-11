<?php
declare(strict_types=1);
/**
 * Router: memetakan ?page= ke view (+ controller data) dan POST action= ke method controller.
 */
final class Router
{
    /** page => [file view, judul, controller penyedia data atau null] */
    public const PAGES = [
        // ERP inti: transaksi, produksi, keuangan
        'dashboard'    => ['erp/dashboard', 'Dashboard', null],
        'orders'       => ['erp/orders', 'Sales & Order', null],
        'new_order'    => ['erp/new_order', 'Buat Pesanan', null],
        'production'   => ['erp/production', 'Production', null],
        'finance'      => ['erp/finance', 'Finance', null],
        'reports'      => ['erp/reports', 'Reports', null],
        // SCM: persediaan, pengadaan, pemasok
        'supply_chain' => ['scm/supply_chain', 'Supply Chain', [ScmController::class, 'index']],
        'inventory'    => ['scm/inventory', 'Inventory', null],
        'materials'    => ['scm/materials', 'Bahan Baku', null],
        'products'     => ['scm/products', 'Produk & Resep', null],
        'purchasing'   => ['scm/purchasing', 'Purchasing', null],
        'suppliers'    => ['scm/suppliers', 'Supplier', null],
        // CRM
        'crm'          => ['crm/crm', 'CRM Pelanggan', [CrmController::class, 'index']],
        'customers'    => ['crm/customers', 'Pelanggan', null],
        // BI & DSS
        'analytics'    => ['bi/analytics', 'Business Intelligence', [BiController::class, 'index']],
        'decision'     => ['dss/decision', 'Decision Support', [DssController::class, 'index']],
        // Admin
        'users'        => ['admin/users', 'Pengguna', null],
        'settings'     => ['admin/settings', 'Pengaturan', null],
    ];

    /** action => [Controller, method] */
    private const ACTIONS = [
        'save_customer'          => [CrmController::class, 'saveCustomer'],
        'save_interaction'       => [CrmController::class, 'saveInteraction'],
        'complete_interaction'   => [CrmController::class, 'completeInteraction'],
        'save_supplier'          => [PurchasingController::class, 'saveSupplier'],
        'save_purchase_order'    => [PurchasingController::class, 'savePurchaseOrder'],
        'receive_purchase_order' => [PurchasingController::class, 'receivePurchaseOrder'],
        'save_material'          => [InventoryController::class, 'saveMaterial'],
        'stock_adjustment'       => [InventoryController::class, 'adjustStock'],
        'save_product'           => [ProductController::class, 'saveProduct'],
        'save_recipe'            => [ProductController::class, 'saveRecipe'],
        'save_service_fee'       => [AdminController::class, 'saveServiceFee'],
        'save_user'              => [AdminController::class, 'saveUser'],
        'save_order'             => [SalesController::class, 'saveOrder'],
        'add_balance_payment'    => [SalesController::class, 'addBalancePayment'],
        'order_deliver'          => [SalesController::class, 'deliver'],
        'order_cancel'           => [SalesController::class, 'cancel'],
        'verify_payment'         => [FinanceController::class, 'verifyPayment'],
        'reject_payment'         => [FinanceController::class, 'rejectPayment'],
        'pay_supplier_bill'      => [FinanceController::class, 'paySupplierBill'],
        'record_expense'         => [FinanceController::class, 'recordExpense'],
        'production_start'       => [ProductionController::class, 'start'],
        'production_qc_fail'     => [ProductionController::class, 'failQc'],
        'production_complete'    => [ProductionController::class, 'complete'],
    ];

    public static function handleAction(PDO $pdo): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['action'])) return;
        try { verify_csrf(); } catch (Throwable $e) { flash('error', $e->getMessage()); action_redirect(current_user() ? '?page=dashboard' : '?page=login'); }
        $action = post_str('action');
        if ($action === 'login') AuthController::login($pdo);
        if ($action === 'logout') AuthController::logout();

        try {
            $user = current_user();
            if (!$user) throw new RuntimeException('Sesi login berakhir. Silakan login kembali.');
            $handler = self::ACTIONS[$action] ?? null;
            if (!$handler) throw new RuntimeException('Aksi tidak dikenal.');
            // Snapshot stok bebas; halaman berikutnya membandingkannya untuk peringatan stok kritis.
            $_SESSION['_stock_before'] = InventoryModel::freeStockMap($pdo);
            [$class, $method] = $handler;
            $class::$method($pdo, $user);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            flash('error', $e->getMessage());
            action_redirect(current_user() ? '?page=dashboard' : '?page=login');
        }
    }
}
