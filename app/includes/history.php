<?php
declare(strict_types=1);

function findHistory(PDO $db, bool $showAll, ?int $productId): array
{
    if ($showAll) {
        return $db->query(
            'SELECT product_code, product_name, movement, quantity, balance, note, created_at
             FROM inventory_history ORDER BY id DESC'
        )->fetchAll(PDO::FETCH_ASSOC);
    }
    if ($productId === null) {
        return [];
    }

    $statement = $db->prepare(
        'SELECT product_code, product_name, movement, quantity, balance, note, created_at
         FROM inventory_history WHERE product_id = ? ORDER BY id DESC'
    );
    $statement->execute([$productId]);
    return $statement->fetchAll(PDO::FETCH_ASSOC);
}
