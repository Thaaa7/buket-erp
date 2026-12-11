<?php
declare(strict_types=1);
function e(mixed $value): string { return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function money(mixed $value): string { return 'Rp ' . number_format((float)$value, 0, ',', '.'); }
function qty(mixed $value, int $precision = 3): string {
    $n = (float)$value;
    return number_format($n, $precision, ',', '.');
}
function redirect(string $url = '?page=dashboard'): never {
    if (!str_starts_with($url, '?') && !str_starts_with($url, '/')) $url = '?page=dashboard';
    header('Location: ' . $url);
    exit;
}
function flash(string $type, string $message): void { $_SESSION['_flash'] = ['type' => $type, 'message' => $message]; }
function pull_flash(): ?array { $data = $_SESSION['_flash'] ?? null; unset($_SESSION['_flash']); return $data; }
function csrf_token(): string {
    if (empty($_SESSION['_csrf'])) $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    return (string)$_SESSION['_csrf'];
}
function csrf_field(): string { return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">'; }
function verify_csrf(): void {
    $given = (string)($_POST['_csrf'] ?? '');
    if ($given === '' || !hash_equals((string)($_SESSION['_csrf'] ?? ''), $given)) {
        throw new RuntimeException('Sesi formulir tidak valid atau sudah kedaluwarsa. Muat ulang halaman lalu coba lagi.');
    }
}
function current_user(): ?array { return Auth::user(); }
function can_access(string $page, string $role): bool {
    $access = [
        'dashboard' => ['admin','sales','inventory','production','purchasing','finance'],
        'orders' => ['admin','sales','finance'], 'new_order' => ['admin','sales'],
        'customers' => ['admin','sales'], 'materials' => ['admin','inventory','purchasing','sales','production'],
        'products' => ['admin','sales','production'], 'suppliers' => ['admin','purchasing'],
        'inventory' => ['admin','inventory','purchasing'], 'production' => ['admin','production'],
        'purchasing' => ['admin','purchasing','inventory'], 'finance' => ['admin','finance'],
        'reports' => ['admin','finance'], 'users' => ['admin'], 'settings' => ['admin'],
        'crm' => ['admin','sales'], 'supply_chain' => ['admin','inventory','purchasing'],
        'analytics' => ['admin','finance'], 'decision' => ['admin','finance','purchasing'],
    ];
    return in_array($role, $access[$page] ?? [], true);
}
function require_page_access(string $page): void {
    $user = current_user();
    if (!$user) redirect('?page=login');
    if (!can_access($page, $user['role'])) { flash('error', 'Akun Anda tidak memiliki akses ke modul tersebut.'); redirect('?page=dashboard'); }
}
function audit(PDO $pdo, string $action, ?string $entityType = null, ?int $entityId = null, ?string $details = null): void {
    $user = current_user();
    $stmt = $pdo->prepare('INSERT INTO audit_logs (user_id,action,entity_type,entity_id,details) VALUES (?,?,?,?,?)');
    $stmt->execute([$user['id'] ?? null, $action, $entityType, $entityId, $details]);
}
function query_all(PDO $pdo, string $sql, array $params = []): array { $s=$pdo->prepare($sql); $s->execute($params); return $s->fetchAll(); }
function query_one(PDO $pdo, string $sql, array $params = []): ?array { $s=$pdo->prepare($sql); $s->execute($params); $row=$s->fetch(); return $row ?: null; }
function post_str(string $key, string $default = ''): string { return trim((string)($_POST[$key] ?? $default)); }
function post_num(string $key, float $default = 0): float { $raw = $_POST[$key] ?? $default; return is_numeric($raw) ? (float)$raw : $default; }
function date_label(?string $date): string { return $date ? date('d M Y H:i', strtotime($date)) : '—'; }
function role_label(string $role): string { return ['admin'=>'Owner / Admin','sales'=>'Sales / Kasir','inventory'=>'Inventory / Gudang','production'=>'Production / Florist','purchasing'=>'Purchasing','finance'=>'Finance'][$role] ?? $role; }
function status_label(string $status): string {
    return [
      'pending_payment'=>'Menunggu Pembayaran','confirmed'=>'Terkonfirmasi','waiting_production'=>'Menunggu Produksi','in_production'=>'Sedang Dirakit','rework'=>'Perakitan Ulang','ready'=>'Siap Diserahkan','delivered'=>'Selesai','cancelled'=>'Dibatalkan','stock_issue'=>'Kendala Stok',
      'unpaid'=>'Belum Bayar','pending_verification'=>'Menunggu Verifikasi','dp'=>'DP Dibayar','paid'=>'Lunas','pending'=>'Menunggu Verifikasi','verified'=>'Terverifikasi','rejected'=>'Ditolak',
      'waiting'=>'Menunggu','assembling'=>'Sedang Dirakit','completed'=>'Selesai Dirakit','failed'=>'Gagal QC','passed'=>'Lolos QC','ordered'=>'Dipesan','received'=>'Diterima','draft'=>'Draft','partially_paid'=>'Dibayar Sebagian','active'=>'Aktif','released'=>'Dilepas','consumed'=>'Terpakai','opening'=>'Saldo awal','purchase_in'=>'Barang masuk','production_use'=>'Pemakaian produksi','waste'=>'Rusak / susut','adjustment_in'=>'Penyesuaian masuk','adjustment_out'=>'Penyesuaian keluar','reservation'=>'Reservasi bahan','reservation_release'=>'Reservasi dilepas'
    ][$status] ?? ucfirst(str_replace('_',' ',$status));
}
function status_class(string $status): string {
    return match($status) {
        'paid','delivered','ready','completed','verified','passed','received' => 'success',
        'dp','pending_verification','refund_pending','pending','waiting','waiting_production','pending_payment','ordered','partially_paid' => 'warning',
        'cancelled','rejected','stock_issue','failed','rework' => 'danger',
        'assembling','in_production','confirmed' => 'info', default => 'muted'
    };
}
function action_redirect(string $fallback): never {
    $to=(string)($_POST['return_to']??$fallback);
    if (!str_starts_with($to,'?page=') && !str_starts_with($to,'/')) $to=$fallback;
    redirect($to);
}
function need_role(array $roles): array {
    $user=current_user();
    if(!$user) throw new RuntimeException('Silakan login terlebih dahulu.');
    if(!in_array($user['role'],$roles,true)) throw new RuntimeException('Anda tidak memiliki izin untuk melakukan tindakan ini.');
    return $user;
}
function percent(?float $ratio, int $precision = 0): string { return $ratio === null ? '—' : number_format($ratio * 100, $precision, ',', '.') . '%'; }
