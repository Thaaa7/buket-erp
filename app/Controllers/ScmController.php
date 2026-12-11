<?php
declare(strict_types=1);
final class ScmController
{
    public static function index(PDO $pdo): array
    {
        return [
            'plan' => ScmModel::reorderPlan($pdo),
            'suppliers' => ScmModel::supplierPerformance($pdo),
            'batches' => ScmModel::perishableBatches($pdo),
        ];
    }
}
