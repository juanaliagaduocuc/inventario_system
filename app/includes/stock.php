<?php
declare(strict_types=1);

function adjustStock(PDO $db): void
{
    $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
    $quantity = filter_var($_POST['quantity'] ?? null, FILTER_VALIDATE_INT);
    $movement = (string) ($_POST['movement'] ?? '');
    $note = trim((string) ($_POST['note'] ?? ''));
    if ($id === false || $id < 1 || $quantity === false || $quantity < 1 || !in_array($movement, ['Entrada', 'Salida'], true)) {
        throw new InvalidArgumentException('Indique un producto, movimiento y cantidad válida.');
    }

    $db->beginTransaction();
    $statement = $db->prepare('SELECT code, name, stock FROM products WHERE id = ?');
    $statement->execute([$id]);
    $product = $statement->fetch(PDO::FETCH_ASSOC);
    if (!$product) {
        throw new InvalidArgumentException('El producto seleccionado no existe.');
    }
    $balance = (int) $product['stock'] + ($movement === 'Entrada' ? $quantity : -$quantity);
    if ($balance < 0) {
        throw new InvalidArgumentException('No hay stock suficiente para realizar esa salida.');
    }

    $statement = $db->prepare('UPDATE products SET stock = ? WHERE id = ?');
    $statement->execute([$balance, $id]);
    $statement = $db->prepare(
        'INSERT INTO inventory_history
         (product_id, product_code, product_name, movement, quantity, balance, note)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $statement->execute([$id, $product['code'], $product['name'], $movement, $quantity, $balance, $note]);
    $db->commit();
    flash('Stock actualizado.');
}
