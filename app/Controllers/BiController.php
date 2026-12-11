<?php
declare(strict_types=1);
final class BiController
{
    public static function index(PDO $pdo): array
    {
        $from = (string)($_GET['from'] ?? date('Y-m-01', strtotime('-2 months')));
        $to = (string)($_GET['to'] ?? date('Y-m-d'));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) $from = date('Y-m-01', strtotime('-2 months'));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) $to = date('Y-m-d');
        if ($from > $to) [$from, $to] = [$to, $from];
        return [
            'from' => $from, 'to' => $to,
            'kpi' => BiModel::kpis($pdo, $from, $to),
            'trend' => BiModel::monthlyTrend($pdo),
            'topProducts' => BiModel::topProducts($pdo, $from, $to),
            'materialUsage' => BiModel::materialUsage($pdo, $from, $to),
            'orderMix' => BiModel::orderMix($pdo, $from, $to),
        ];
    }
}
