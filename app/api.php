<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/includes/database.php';

function jsonResponse(int $status, array $payload): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$configuredToken = getenv('API_TOKEN');
if ($configuredToken === false || trim($configuredToken) === '') {
    jsonResponse(503, [
        'error' => 'API_TOKEN no esta configurado en el despliegue.',
    ]);
}

$authorization = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? '');
$apiKey = $_SERVER['HTTP_X_API_KEY'] ?? '';
if (preg_match('/^Bearer\s+(.+)$/i', $authorization, $matches)) {
    $apiKey = $matches[1];
}

$apiKey = trim((string) $apiKey);
if ($apiKey === '' || !hash_equals($configuredToken, $apiKey)) {
    header('WWW-Authenticate: Bearer');
    jsonResponse(401, ['error' => 'Token API invalido.']);
}

$input = [];
$contentType = (string) ($_SERVER['CONTENT_TYPE'] ?? '');
if (str_contains(strtolower($contentType), 'application/json')) {
    $decoded = json_decode((string) file_get_contents('php://input'), true);
    if (!is_array($decoded)) {
        jsonResponse(400, ['error' => 'El cuerpo JSON no es valido.']);
    }
    $input = $decoded;
} else {
    $input = $_POST;
}

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$resource = trim((string) ($_GET['resource'] ?? ''));
$action = trim((string) ($input['action'] ?? $_GET['action'] ?? ''));

try {
    if ($method === 'GET') {
        switch ($resource) {
            case 'categories':
                $rows = $db->query(
                    'SELECT id, name FROM categories ORDER BY name'
                )->fetchAll(PDO::FETCH_ASSOC);
                jsonResponse(200, ['categories' => $rows]);
                return;

            case 'products':
                $search = trim((string) ($_GET['q'] ?? ''));
                $statement = $db->prepare(
                    'SELECT p.id, p.code, p.name, p.price, p.stock, p.category_id, c.name AS category
                     FROM products p
                     JOIN categories c ON c.id = p.category_id
                     WHERE p.code LIKE :code OR p.name LIKE :name
                     ORDER BY p.name'
                );
                $pattern = '%' . $search . '%';
                $statement->execute(['code' => $pattern, 'name' => $pattern]);
                jsonResponse(200, ['products' => $statement->fetchAll(PDO::FETCH_ASSOC)]);
                return;

            case 'history':
                $productId = filter_var($_GET['product_id'] ?? null, FILTER_VALIDATE_INT);
                $dateFrom = trim((string) ($_GET['date_from'] ?? ''));
                $dateTo = trim((string) ($_GET['date_to'] ?? ''));
                $conditions = [];
                $parameters = [];
                if ($productId !== false && $productId !== null && $productId > 0) {
                    $conditions[] = 'product_id = ?';
                    $parameters[] = $productId;
                }
                if ($dateFrom !== '') {
                    $conditions[] = 'date(created_at) >= ?';
                    $parameters[] = $dateFrom;
                }
                if ($dateTo !== '') {
                    $conditions[] = 'date(created_at) <= ?';
                    $parameters[] = $dateTo;
                }
                $sql = 'SELECT id, product_id, product_code, product_name, movement,
                               quantity, balance, note, created_at
                        FROM inventory_history';
                if ($conditions !== []) {
                    $sql .= ' WHERE ' . implode(' AND ', $conditions);
                }
                $sql .= ' ORDER BY id DESC';
                $statement = $db->prepare($sql);
                $statement->execute($parameters);
                jsonResponse(200, ['history' => $statement->fetchAll(PDO::FETCH_ASSOC)]);
                return;

            case 'users':
                $rows = $db->query(
                    'SELECT id, username, role FROM users ORDER BY username'
                )->fetchAll(PDO::FETCH_ASSOC);
                jsonResponse(200, ['users' => $rows]);
                return;

            default:
                jsonResponse(404, [
                    'error' => 'Recurso no encontrado.',
                    'available' => ['categories', 'products', 'history', 'users'],
                ]);
                return;
        }
    }

    if ($method !== 'POST') {
        jsonResponse(405, ['error' => 'Metodo no permitido.']);
    }

    switch ($action) {
        case 'add_category':
            $name = trim((string) ($input['name'] ?? ''));
            if ($name === '' || strlen($name) > 80) {
                jsonResponse(422, ['error' => 'El nombre de categoria debe tener entre 1 y 80 caracteres.']);
            }
            $statement = $db->prepare('INSERT INTO categories (name) VALUES (?)');
            $statement->execute([$name]);
            jsonResponse(201, ['category' => ['id' => (int) $db->lastInsertId(), 'name' => $name]]);
            return;

        case 'save_product':
            $id = (int) ($input['id'] ?? 0);
            $code = trim((string) ($input['code'] ?? ''));
            $name = trim((string) ($input['name'] ?? ''));
            $price = filter_var($input['price'] ?? null, FILTER_VALIDATE_INT);
            $categoryId = filter_var($input['category_id'] ?? null, FILTER_VALIDATE_INT);

            if ($code === '' || strlen($code) > 60 ||
                $name === '' || strlen($name) > 120 ||
                $price === false || $price < 0 ||
                $categoryId === false || $categoryId < 1) {
                jsonResponse(422, ['error' => 'Codigo, nombre, price y category_id son requeridos.']);
            }

            $duplicate = $db->prepare(
                'SELECT id FROM products
                 WHERE (code = :code OR name = :name) AND id != :id
                 LIMIT 1'
            );
            $duplicate->execute(['code' => $code, 'name' => $name, 'id' => $id]);
            if ($duplicate->fetchColumn() !== false) {
                jsonResponse(409, ['error' => 'El codigo o el nombre ya existen.']);
            }

            if ($id > 0) {
                $statement = $db->prepare(
                    'UPDATE products SET code = ?, name = ?, price = ?, category_id = ? WHERE id = ?'
                );
                $statement->execute([$code, $name, $price, $categoryId, $id]);
                if ($statement->rowCount() === 0) {
                    jsonResponse(404, ['error' => 'Producto no encontrado.']);
                }
                jsonResponse(200, ['message' => 'Producto actualizado.', 'id' => $id]);
                return;
            }

            $statement = $db->prepare(
                'INSERT INTO products (code, name, price, category_id) VALUES (?, ?, ?, ?)'
            );
            $statement->execute([$code, $name, $price, $categoryId]);
            jsonResponse(201, [
                'message' => 'Producto creado.',
                'id' => (int) $db->lastInsertId(),
            ]);
            return;

        case 'delete_product':
            $id = filter_var($input['id'] ?? null, FILTER_VALIDATE_INT);
            if ($id === false || $id < 1) {
                jsonResponse(422, ['error' => 'Se requiere un id valido.']);
            }
            $statement = $db->prepare('DELETE FROM products WHERE id = ?');
            $statement->execute([$id]);
            if ($statement->rowCount() === 0) {
                jsonResponse(404, ['error' => 'Producto no encontrado.']);
            }
            jsonResponse(200, ['message' => 'Producto eliminado.']);
            return;

        case 'adjust_stock':
            $id = filter_var($input['id'] ?? null, FILTER_VALIDATE_INT);
            $quantity = filter_var($input['quantity'] ?? null, FILTER_VALIDATE_INT);
            $movement = (string) ($input['movement'] ?? '');
            $note = trim((string) ($input['note'] ?? ''));

            if ($id === false || $id < 1 || $quantity === false || $quantity < 1 ||
                !in_array($movement, ['Entrada', 'Salida'], true)) {
                jsonResponse(422, ['error' => 'Se requieren id, quantity y movement valido.']);
            }

            $db->beginTransaction();
            $statement = $db->prepare('SELECT code, name, stock FROM products WHERE id = ?');
            $statement->execute([$id]);
            $product = $statement->fetch(PDO::FETCH_ASSOC);
            if (!$product) {
                $db->rollBack();
                jsonResponse(404, ['error' => 'Producto no encontrado.']);
            }

            $balance = (int) $product['stock'] +
                ($movement === 'Entrada' ? (int) $quantity : -(int) $quantity);
            if ($balance < 0) {
                $db->rollBack();
                jsonResponse(422, ['error' => 'No hay stock suficiente para esa salida.']);
            }

            $statement = $db->prepare('UPDATE products SET stock = ? WHERE id = ?');
            $statement->execute([$balance, $id]);
            $statement = $db->prepare(
                'INSERT INTO inventory_history
                 (product_id, product_code, product_name, movement, quantity, balance, note)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            );
            $statement->execute([
                $id,
                $product['code'],
                $product['name'],
                $movement,
                $quantity,
                $balance,
                $note,
            ]);
            $db->commit();
            jsonResponse(200, ['message' => 'Stock actualizado.', 'balance' => $balance]);
            return;

        case 'create_user':
            $username = trim((string) ($input['username'] ?? ''));
            $password = (string) ($input['password'] ?? '');
            $role = (string) ($input['role'] ?? 'user');

            if (strlen($username) < 3 || strlen($username) > 40) {
                jsonResponse(422, ['error' => 'El usuario debe tener entre 3 y 40 caracteres.']);
            }
            if (strlen($password) < 8 || strlen($password) > 72) {
                jsonResponse(422, ['error' => 'La contraseña debe tener entre 8 y 72 caracteres.']);
            }
            if (!in_array($role, ['admin', 'user'], true)) {
                jsonResponse(422, ['error' => 'El rol debe ser admin o user.']);
            }

            $statement = $db->prepare(
                'INSERT INTO users (username, password_hash, role) VALUES (?, ?, ?)'
            );
            $statement->execute([
                $username,
                password_hash($password, PASSWORD_DEFAULT),
                $role,
            ]);
            jsonResponse(201, [
                'user' => [
                    'id' => (int) $db->lastInsertId(),
                    'username' => $username,
                    'role' => $role,
                ],
            ]);
            return;

        default:
            jsonResponse(400, [
                'error' => 'Accion no valida.',
                'available' => [
                    'add_category',
                    'save_product',
                    'delete_product',
                    'adjust_stock',
                    'create_user',
                ],
            ]);
            return;
    }
} catch (PDOException $exception) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    jsonResponse(409, [
        'error' => 'No se pudo completar la operacion.',
        'detail' => getenv('API_DEBUG') === '1' ? $exception->getMessage() : null,
    ]);
}
