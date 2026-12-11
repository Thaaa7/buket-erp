<?php
declare(strict_types=1);
/* Front controller: semua request masuk lewat file ini (pola MVC). */
require __DIR__.'/app/Core/bootstrap.php';

Router::handleAction($pdo);

$page = trim((string)($_GET['page'] ?? (current_user() ? 'dashboard' : 'login')));
if ($page !== 'login' && !isset(Router::PAGES[$page])) $page = 'dashboard';

if ($page === 'login') {
    if (current_user()) redirect('?page=dashboard');
    require VIEW_PATH.'/auth/login.php';
    exit;
}
if (!current_user()) redirect('?page=login');
require_page_access($page);

if ($page === 'reports' && (string)($_GET['export'] ?? '') === 'csv') ReportController::exportCsv($pdo);

[$view, $title, $controller] = Router::PAGES[$page];
if ($controller) extract($controller($pdo), EXTR_SKIP);
$flashMessage = pull_flash();
$criticalStock = InventoryModel::criticalMaterials($pdo);
$stockAlerts = InventoryModel::newlyCritical($criticalStock, $_SESSION['_stock_before'] ?? []);
unset($_SESSION['_stock_before']);
require VIEW_PATH.'/layouts/app.php';
