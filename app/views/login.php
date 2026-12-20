<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Iniciar sesión - Gestión de inventario</title>
    <style>
        body{font:16px system-ui,sans-serif;max-width:480px;margin:3rem auto;padding:0 1rem;color:#20242a}
        label{display:block;margin:1rem 0}input,button{padding:.55rem;width:100%;box-sizing:border-box}
        .message{padding:.8rem;background:#e8f5e9}.error{background:#ffebee}
    </style>
</head>
<body>
<h1>Iniciar sesión</h1>
<?php if ($message): ?>
    <p class="message <?= h($message['kind']) ?>"><?= h($message['message']) ?></p>
<?php endif; ?>
<form method="post">
    <?= csrfField() ?><input type="hidden" name="action" value="login">
    <label>Usuario <input name="username" autocomplete="username" required autofocus></label>
    <label>Contraseña <input type="password" name="password" autocomplete="current-password" required></label>
    <button type="submit">Entrar</button>
</form>
</body>
</html>
