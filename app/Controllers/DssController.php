<?php
declare(strict_types=1);
final class DssController
{
    public static function index(PDO $pdo): array
    {
        return DssModel::overview($pdo);
    }
}
