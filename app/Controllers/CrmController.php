<?php
declare(strict_types=1);
final class CrmController
{
    /** Data halaman CRM. */
    public static function index(PDO $pdo): array
    {
        $customers = CrmModel::customersWithRfm($pdo);
        $segment = (string)($_GET['segment'] ?? '');
        $profileId = (int)($_GET['customer'] ?? 0);
        return [
            'customers' => $segment !== '' && isset(CrmModel::SEGMENTS[$segment]) ? array_values(array_filter($customers, fn($c) => $c['segment'] === $segment)) : $customers,
            'segmentFilter' => $segment,
            'summary' => CrmModel::segmentSummary($customers),
            'followups' => CrmModel::dueFollowups($pdo),
            'profile' => $profileId ? CrmModel::customerProfile($pdo, $profileId) : null,
        ];
    }

    public static function saveCustomer(PDO $pdo, array $user): never
    {
        need_role(['admin','sales']);
        $name = post_str('name'); if ($name === '') throw new RuntimeException('Nama pelanggan wajib diisi.');
        $customerId = (int)($_POST['customer_id'] ?? 0);
        $fields = [$name, post_str('phone') ?: null, post_str('email') ?: null, post_str('address') ?: null, post_str('notes') ?: null];
        if ($customerId) $pdo->prepare('UPDATE customers SET name=?,phone=?,email=?,address=?,notes=? WHERE id=?')->execute([...$fields, $customerId]);
        else { $pdo->prepare('INSERT INTO customers (name,phone,email,address,notes) VALUES (?,?,?,?,?)')->execute($fields); $customerId = (int)$pdo->lastInsertId(); }
        audit($pdo, 'customer_saved', 'customer', $customerId, $name); flash('success', 'Data pelanggan berhasil disimpan.'); action_redirect('?page=customers');
    }

    public static function saveInteraction(PDO $pdo, array $user): never
    {
        need_role(['admin','sales']);
        $customerId = (int)($_POST['customer_id'] ?? 0);
        $date = post_str('follow_up_date');
        CrmModel::addInteraction($pdo, $customerId, (int)$user['id'], post_str('channel'), post_str('interaction_type'), post_str('note'), $date !== '' ? $date : null);
        flash('success', 'Interaksi pelanggan tercatat.'); action_redirect('?page=crm&customer='.$customerId);
    }

    public static function completeInteraction(PDO $pdo, array $user): never
    {
        need_role(['admin','sales']);
        $customerId = CrmModel::completeInteraction($pdo, (int)($_POST['interaction_id'] ?? 0));
        flash('success', 'Follow-up ditandai selesai.'); action_redirect('?page=crm&customer='.$customerId);
    }
}
