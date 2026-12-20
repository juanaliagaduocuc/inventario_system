<?php
declare(strict_types=1);

$mysqlHost = getenv('DB_HOST');

if ($mysqlHost !== false && $mysqlHost !== '') {
    $host = $mysqlHost;
    $port = getenv('DB_PORT') ?: '3306';
    $databaseName = getenv('DB_NAME') ?: 'inventario';
    $username = getenv('DB_USER') ?: 'root';
    $password = getenv('DB_PASSWORD');

    try {
        $db = new PDO(
            "mysql:host={$host};port={$port};dbname={$databaseName};charset=utf8mb4",
            $username,
            $password === false ? '' : $password,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]
        );

        $schema = [
            'CREATE TABLE IF NOT EXISTS categories (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(80) NOT NULL,
                UNIQUE KEY uq_categories_name (name)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
            'CREATE TABLE IF NOT EXISTS products (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                code VARCHAR(60) NOT NULL,
                name VARCHAR(120) NOT NULL,
                price INT UNSIGNED NOT NULL DEFAULT 0,
                category_id INT UNSIGNED NOT NULL,
                stock INT UNSIGNED NOT NULL DEFAULT 0,
                UNIQUE KEY uq_products_code (code),
                UNIQUE KEY uq_products_name (name),
                CONSTRAINT fk_products_category FOREIGN KEY (category_id)
                    REFERENCES categories(id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
            'CREATE TABLE IF NOT EXISTS inventory_history (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                product_id INT UNSIGNED NULL,
                product_code VARCHAR(60) NOT NULL,
                product_name VARCHAR(120) NOT NULL,
                movement ENUM(\'Entrada\', \'Salida\') NOT NULL,
                quantity INT UNSIGNED NOT NULL,
                balance INT UNSIGNED NOT NULL,
                note TEXT NOT NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                CONSTRAINT fk_history_product FOREIGN KEY (product_id)
                    REFERENCES products(id) ON DELETE SET NULL,
                CONSTRAINT chk_history_quantity CHECK (quantity > 0)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
            'CREATE TABLE IF NOT EXISTS users (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                username VARCHAR(40) NOT NULL,
                password_hash VARCHAR(255) NOT NULL,
                role ENUM(\'admin\', \'user\') NOT NULL,
                UNIQUE KEY uq_users_username (username)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        ];
    } catch (PDOException $exception) {
        $mysqlHost = false;
        error_log('MySQL unavailable; falling back to SQLite.');
    }
}

if ($mysqlHost === false) {
    $databasePath = getenv('DB_PATH');
    if ($databasePath === false || $databasePath === '') {
        $databasePath = __DIR__ . '/../inventory.sqlite';
    }

    $db = new PDO(
        'sqlite:' . $databasePath,
        null,
        null,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
    $db->exec('PRAGMA foreign_keys = ON');

    $schema = [
        'CREATE TABLE IF NOT EXISTS categories (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL UNIQUE
        )',
        'CREATE TABLE IF NOT EXISTS products (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            code TEXT NOT NULL UNIQUE,
            name TEXT NOT NULL UNIQUE,
            price INTEGER NOT NULL DEFAULT 0 CHECK (price >= 0),
            category_id INTEGER NOT NULL,
            stock INTEGER NOT NULL DEFAULT 0,
            FOREIGN KEY (category_id) REFERENCES categories(id)
        )',
        'CREATE TABLE IF NOT EXISTS inventory_history (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            product_id INTEGER NULL,
            product_code TEXT NOT NULL,
            product_name TEXT NOT NULL,
            movement TEXT NOT NULL,
            quantity INTEGER NOT NULL CHECK (quantity > 0),
            balance INTEGER NOT NULL,
            note TEXT NOT NULL,
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE SET NULL
        )',
        'CREATE TABLE IF NOT EXISTS users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            username TEXT NOT NULL UNIQUE,
            password_hash TEXT NOT NULL,
            role TEXT NOT NULL CHECK (role IN (\'admin\', \'user\'))
        )',
    ];
}

foreach ($schema as $statement) {
    $db->exec($statement);
}

if ($mysqlHost === false) {
    $priceColumn = $db->query("PRAGMA table_info(products)")
        ->fetchAll(PDO::FETCH_ASSOC);
    $hasPrice = false;
    foreach ($priceColumn as $column) {
        if (($column['name'] ?? '') === 'price') {
            $hasPrice = true;
            break;
        }
    }
    if (!$hasPrice) {
        $db->exec('ALTER TABLE products ADD COLUMN price INTEGER NOT NULL DEFAULT 0');
    }
} else {
    $priceColumn = $db->query("SHOW COLUMNS FROM products LIKE 'price'")
        ->fetchAll(PDO::FETCH_ASSOC);
    if ($priceColumn === []) {
        $db->exec('ALTER TABLE products ADD COLUMN price INT UNSIGNED NOT NULL DEFAULT 0');
    }
}

if ((int) $db->query('SELECT COUNT(*) FROM categories')->fetchColumn() === 0) {
    try {
        $db->exec("INSERT INTO categories (name) VALUES ('General')");
    } catch (PDOException $exception) {
        $driverCode = (int) ($exception->errorInfo[1] ?? 0);
        if (!in_array($driverCode, [1062, 19], true)) {
            throw $exception;
        }
    }
}

$adminUsername = getenv('ADMIN_USERNAME');
$adminPassword = getenv('ADMIN_PASSWORD');
if ($adminUsername !== false && $adminUsername !== '' && $adminPassword !== false && $adminPassword !== '') {
    $statement = $db->prepare('SELECT COUNT(*) FROM users WHERE username = ?');
    $statement->execute([$adminUsername]);
    if ((int) $statement->fetchColumn() === 0) {
        $statement = $db->prepare(
            'INSERT INTO users (username, password_hash, role) VALUES (?, ?, ?)'
        );
        try {
            $statement->execute([$adminUsername, password_hash($adminPassword, PASSWORD_DEFAULT), 'admin']);
        } catch (PDOException $exception) {
            $driverCode = (int) ($exception->errorInfo[1] ?? 0);
            if (!in_array($driverCode, [1062, 19], true)) {
                throw $exception;
            }
        }
    }
}
