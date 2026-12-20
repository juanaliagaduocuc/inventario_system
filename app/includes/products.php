<?php
declare(strict_types=1);

function saveProduct(PDO $db): void
{
    $id = (int) ($_POST['id'] ?? 0);
    $code = requiredText('code', 'código', 60);
    $name = requiredText('name', 'nombre', 120);
    $price = filter_var($_POST['price'] ?? null, FILTER_VALIDATE_INT);
    if ($price === false || $price < 0) {
        throw new InvalidArgumentException('El precio debe ser un número entero mayor o igual a cero.');
    }
    $categoryId = filter_var($_POST['category_id'] ?? null, FILTER_VALIDATE_INT);
    if ($categoryId === false || $categoryId < 1) {
        throw new InvalidArgumentException('Seleccione una categoría válida.');
    }

    $duplicate = $db->prepare(
        'SELECT id FROM products
         WHERE (code = :code OR name = :name) AND id != :id LIMIT 1'
    );
    $duplicate->execute(['code' => $code, 'name' => $name, 'id' => $id]);
    if ($duplicate->fetchColumn() !== false) {
        throw new InvalidArgumentException('El código y el nombre del producto deben ser únicos.');
    }

    if ($id > 0) {
        $statement = $db->prepare(
            'UPDATE products SET code = ?, name = ?, price = ?, category_id = ? WHERE id = ?'
        );
        $statement->execute([$code, $name, $price, $categoryId, $id]);
        flash('Producto actualizado.');
        return;
    }

    $statement = $db->prepare(
        'INSERT INTO products (code, name, price, category_id) VALUES (?, ?, ?, ?)'
    );
    $statement->execute([$code, $name, $price, $categoryId]);
    flash('Producto agregado.');
}

function deleteProduct(PDO $db): void
{
    $statement = $db->prepare('DELETE FROM products WHERE id = ?');
    $statement->execute([(int) ($_POST['id'] ?? 0)]);
    flash('Producto eliminado. Su historial se conserva.');
}

function findProducts(PDO $db, string $search): array
{
    $statement = $db->prepare(
        'SELECT p.id, p.code, p.name, p.price, p.stock, p.category_id, c.name AS category
         FROM products p JOIN categories c ON c.id = p.category_id
         WHERE p.code LIKE :search_code OR p.name LIKE :search_name
         ORDER BY p.name'
    );
    $pattern = '%' . $search . '%';
    $statement->execute(['search_code' => $pattern, 'search_name' => $pattern]);
    return $statement->fetchAll(PDO::FETCH_ASSOC);
}
