<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Gestión de inventario</title>
    <style>
        body{font:16px system-ui,sans-serif;max-width:1100px;margin:2rem auto;padding:0 1rem;color:#20242a}
        h1,h2{margin-bottom:.6rem} section{margin:2rem 0;padding:1rem;border:1px solid #d5d9df;border-radius:8px}
        form.inline{display:inline-flex;gap:.4rem;align-items:center;flex-wrap:wrap}
        input,select,button{padding:.45rem;margin:.2rem} table{width:100%;border-collapse:collapse}
        th,td{text-align:left;padding:.6rem;border-bottom:1px solid #ddd;vertical-align:top}
        .message{padding:.8rem;background:#e8f5e9}.error{background:#ffebee}
        details{margin-top:.5rem} .muted{color:#5c6570}
    </style>
</head>
<body>
<h1>Gestión de inventario</h1>
<p>Sesión: <?= h($user['username']) ?> (<?= h($user['role']) ?>)</p>
<nav>
    <a href="index.php">Productos</a>
    <?php if ($user['role'] === 'admin'): ?> | <a href="index.php?view=users">Crear usuarios</a><?php endif; ?>
</nav>
<form method="post" class="inline">
    <?= csrfField() ?><input type="hidden" name="action" value="logout">
    <button type="submit">Cerrar sesión</button>
</form>
<form id="inactivityLogoutForm" method="post" hidden>
    <?= csrfField() ?><input type="hidden" name="action" value="logout">
</form>
<script>
(() => {
    const inactivityMinutes = 10;
    const inactivityLimit = inactivityMinutes * 60 * 1000;
    let inactivityTimer;

    const logout = () => {
        document.getElementById('inactivityLogoutForm').requestSubmit();
    };

    const resetTimer = () => {
        window.clearTimeout(inactivityTimer);
        inactivityTimer = window.setTimeout(logout, inactivityLimit);
    };

    ['mousedown', 'mousemove', 'keydown', 'scroll', 'touchstart', 'click'].forEach((eventName) => {
        window.addEventListener(eventName, resetTimer, { passive: true });
    });

    resetTimer();
})();
</script>
<?php if ($message): ?>
    <p class="message <?= h($message['kind']) ?>"><?= h($message['message']) ?></p>
<?php endif; ?>

<section>
    <h2>Agregar producto</h2>
    <form method="post">
        <?= csrfField() ?><input type="hidden" name="action" value="save_product">
        <label>Código <input name="code" maxlength="60" required></label>
        <label>Nombre <input name="name" maxlength="120" required></label>
        <label>Precio <input type="number" name="price" min="0" step="1" required></label>
        <label>Categoría
            <select name="category_id" required>
                <?php foreach ($categories as $category): ?>
                    <option value="<?= (int) $category['id'] ?>"><?= h($category['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <button type="submit">Agregar</button>
    </form>
</section>

<section>
    <h2>Categorías</h2>
    <form method="post">
        <?= csrfField() ?><input type="hidden" name="action" value="add_category">
        <label>Nueva categoría <input name="category_name" maxlength="80" required></label>
        <button type="submit">Agregar categoría</button>
    </form>
</section>

<section>
    <h2>Productos</h2>
    <p><a href="?history=all">Ver historial completo</a></p>
    <form method="get">
        <label>Buscar por código o nombre
            <input name="q" value="<?= h($search) ?>">
        </label>
        <button type="submit">Buscar</button>
        <?php if ($search !== ''): ?><a href="index.php">Limpiar</a><?php endif; ?>
    </form>
    <table>
        <thead><tr><th>Código</th><th>Nombre</th><th>Precio</th><th>Categoría</th><th>Stock</th><th>Acciones</th></tr></thead>
        <tbody>
        <?php foreach ($products as $product): ?>
            <tr>
                <td><?= h($product['code']) ?></td>
                <td><?= h($product['name']) ?></td>
                <td><?= (int) $product['price'] ?></td>
                <td><?= h($product['category']) ?></td>
                <td><?= (int) $product['stock'] ?></td>
                <td>
                    <details>
                        <summary>Modificar</summary>
                        <form method="post">
                            <?= csrfField() ?><input type="hidden" name="action" value="save_product">
                            <input type="hidden" name="id" value="<?= (int) $product['id'] ?>">
                            <label>Código <input name="code" value="<?= h($product['code']) ?>" maxlength="60" required></label>
                            <label>Nombre <input name="name" value="<?= h($product['name']) ?>" maxlength="120" required></label>
                            <label>Precio <input type="number" name="price" value="<?= (int) $product['price'] ?>" min="0" step="1" required></label>
                            <label>Categoría <select name="category_id" required>
                                <?php foreach ($categories as $category): ?>
                                    <option value="<?= (int) $category['id'] ?>" <?= (int) $category['id'] === (int) $product['category_id'] ? 'selected' : '' ?>><?= h($category['name']) ?></option>
                                <?php endforeach; ?>
                            </select></label>
                            <button type="submit">Guardar</button>
                        </form>
                    </details>
                    <form method="post" class="inline">
                        <?= csrfField() ?><input type="hidden" name="action" value="adjust_stock">
                        <input type="hidden" name="id" value="<?= (int) $product['id'] ?>">
                        <select name="movement" aria-label="Tipo de movimiento">
                            <option value="Entrada">Agregar stock</option>
                            <option value="Salida">Eliminar stock</option>
                        </select>
                        <input type="number" name="quantity" min="1" required aria-label="Cantidad">
                        <input name="note" maxlength="255" placeholder="Nota opcional" aria-label="Nota">
                        <button type="submit">Actualizar stock</button>
                    </form>
                    <a href="?history=<?= (int) $product['id'] ?>">Historial</a>
                    <form method="post" class="inline" onsubmit="return confirm('¿Eliminar este producto?')">
                        <?= csrfField() ?><input type="hidden" name="action" value="delete_product">
                        <input type="hidden" name="id" value="<?= (int) $product['id'] ?>">
                        <button type="submit">Eliminar</button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$products): ?><tr><td colspan="6" class="muted">No hay productos para mostrar.</td></tr><?php endif; ?>
        </tbody>
    </table>
</section>

<?php if ($showAllHistory || ($historyProductId !== false && $historyProductId !== null && $historyProductId > 0)): ?>
<section>
    <h2>Historial de inventario</h2>
    <p><a href="index.php">Volver a todos los productos</a></p>
    <?php if ($showAllHistory): ?>
    <form method="get">
        <input type="hidden" name="history" value="all">
        <label>Desde <input type="date" name="date_from" value="<?= h($dateFrom) ?>"></label>
        <label>Hasta <input type="date" name="date_to" value="<?= h($dateTo) ?>"></label>
        <button type="submit">Filtrar fechas</button>
    </form>
    <?php endif; ?>
    <table>
        <thead><tr><th>Fecha</th><th>Producto</th><th>Movimiento</th><th>Cantidad</th><th>Saldo</th><th>Nota</th></tr></thead>
        <tbody>
        <?php foreach ($history as $entry): ?>
            <tr>
                <td><?= h($entry['created_at']) ?></td>
                <td><?= h($entry['product_code'] . ' - ' . $entry['product_name']) ?></td>
                <td><?= h($entry['movement']) ?></td>
                <td><?= (int) $entry['quantity'] ?></td>
                <td><?= (int) $entry['balance'] ?></td>
                <td><?= h($entry['note']) ?></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$history): ?><tr><td colspan="6" class="muted">Este producto aún no tiene movimientos.</td></tr><?php endif; ?>
        </tbody>
    </table>
</section>
<?php endif; ?>
</body>
</html>
