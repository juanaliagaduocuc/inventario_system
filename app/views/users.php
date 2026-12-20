<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Crear usuarios - Gestión de inventario</title>
    <style>
        body{font:16px system-ui,sans-serif;max-width:1100px;margin:2rem auto;padding:0 1rem;color:#20242a}
        h1,h2{margin-bottom:.6rem} section{margin:2rem 0;padding:1rem;border:1px solid #d5d9df;border-radius:8px}
        form.inline{display:inline-flex;gap:.4rem;align-items:center;flex-wrap:wrap}
        input,button{padding:.45rem;margin:.2rem}
        .message{padding:.8rem;background:#e8f5e9}.error{background:#ffebee}
    </style>
</head>
<body>
<h1>Crear usuarios</h1>
<p>Sesión: <?= h($user['username']) ?> (<?= h($user['role']) ?>)</p>
<nav><a href="index.php">Productos</a> | <a href="index.php?view=users">Crear usuarios</a></nav>
<form method="post" class="inline">
    <?= csrfField() ?><input type="hidden" name="action" value="logout">
    <button type="submit">Cerrar sesión</button>
</form>
<form id="inactivityLogoutForm" method="post" hidden>
    <?= csrfField() ?><input type="hidden" name="action" value="logout">
</form>
<script>
(() => {
    const inactivityLimit = 10 * 60 * 1000;
    let inactivityTimer;

    const resetTimer = () => {
        window.clearTimeout(inactivityTimer);
        inactivityTimer = window.setTimeout(() => {
            document.getElementById('inactivityLogoutForm').requestSubmit();
        }, inactivityLimit);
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
    <h2>Crear usuario</h2>
    <form method="post">
        <?= csrfField() ?><input type="hidden" name="action" value="create_user">
        <label>Usuario <input name="username" minlength="3" maxlength="40" autocomplete="off" required></label>
        <label>Contraseña <input type="password" name="password" minlength="8" maxlength="72" autocomplete="new-password" required></label>
        <button type="submit">Crear usuario</button>
    </form>
</section>
</body>
</html>
