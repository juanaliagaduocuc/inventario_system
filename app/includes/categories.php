<?php
declare(strict_types=1);

function addCategory(PDO $db): void
{
    $name = requiredText('category_name', 'categoría', 80);
    $statement = $db->prepare('INSERT INTO categories (name) VALUES (?)');
    $statement->execute([$name]);
    flash('Categoría agregada.');
}

function findCategories(PDO $db): array
{
    return $db->query('SELECT id, name FROM categories ORDER BY name')->fetchAll(PDO::FETCH_ASSOC);
}
