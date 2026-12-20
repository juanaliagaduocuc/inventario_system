<?php
declare(strict_types=1);

function findHistory(PDO $db, bool $showAll, ?int $productId, ?string $dateFrom = null, ?string $dateTo = null): array
{
    $conditions = [];
    $parameters = [];
    if (!$showAll && $productId !== null) {
        $conditions[] = 'product_id = ?';
        $parameters[] = $productId;
    }
    if ($showAll && $dateFrom !== null) {
        $conditions[] = 'date(created_at) >= ?';
        $parameters[] = $dateFrom;
    }
    if ($showAll && $dateTo !== null) {
        $conditions[] = 'date(created_at) <= ?';
        $parameters[] = $dateTo;
    }
    if (!$showAll && $productId === null) {
        return [];
    }

    $sql = 'SELECT product_code, product_name, movement, quantity, balance, note, created_at
            FROM inventory_history';
    if ($conditions !== []) {
        $sql .= ' WHERE ' . implode(' AND ', $conditions);
    }
    $sql .= ' ORDER BY id DESC';
    $statement = $db->prepare($sql);
    $statement->execute($parameters);
    return $statement->fetchAll(PDO::FETCH_ASSOC);
}
