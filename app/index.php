<?php
declare(strict_types=1);

session_set_cookie_params([
    'httponly' => true,
    'samesite' => 'Lax',
    'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    'path' => '/',
]);
session_start();

require_once __DIR__ . '/includes/database.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/categories.php';
require_once __DIR__ . '/includes/products.php';
require_once __DIR__ . '/includes/stock.php';
require_once __DIR__ . '/includes/history.php';
require_once __DIR__ . '/includes/requests.php';
ensureCsrfToken();
enforceSessionTimeout();
touchSessionActivity();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');
    if (in_array($action, ['login', 'logout', 'create_user'], true)) {
        handleAuthPost($db);
    }
    if (!currentUser()) {
        redirect();
    }
    handlePost($db);
}

if (!currentUser()) {
    $message = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    require __DIR__ . '/views/login.php';
    exit;
}

$user = currentUser();
$view = (string) ($_GET['view'] ?? 'products');
if ($view === 'users') {
    requireAdmin();
    $message = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    require __DIR__ . '/views/users.php';
    exit;
}
if ($view !== 'products') {
    http_response_code(404);
    exit('Vista no encontrada.');
}

$search = trim((string) ($_GET['q'] ?? ''));
$products = findProducts($db, $search);
$categories = findCategories($db);
$showAllHistory = ($_GET['history'] ?? '') === 'all';
$historyProductId = filter_input(INPUT_GET, 'history', FILTER_VALIDATE_INT);
$dateFrom = trim((string) ($_GET['date_from'] ?? ''));
$dateTo = trim((string) ($_GET['date_to'] ?? ''));
$history = findHistory(
    $db,
    $showAllHistory,
    $historyProductId !== false && $historyProductId !== null && $historyProductId > 0
        ? $historyProductId
        : null,
    $dateFrom !== '' ? $dateFrom : null,
    $dateTo !== '' ? $dateTo : null
);
$message = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

require __DIR__ . '/views/inventory.php';
