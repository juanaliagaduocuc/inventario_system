<?php
declare(strict_types=1);

function currentUser(): ?array
{
    $user = $_SESSION['user'] ?? null;
    return is_array($user) && isset($user['id'], $user['username'], $user['role'])
        ? $user
        : null;
}

function enforceSessionTimeout(int $timeoutSeconds = 600): void
{
    if (!currentUser()) {
        unset($_SESSION['last_activity']);
        return;
    }

    $lastActivity = (int) ($_SESSION['last_activity'] ?? 0);
    if ($lastActivity > 0 && time() - $lastActivity > $timeoutSeconds) {
        session_regenerate_id(true);
        unset($_SESSION['user'], $_SESSION['last_activity']);
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
        flash('Sesión cerrada por inactividad.', 'error');
    }
}

function touchSessionActivity(): void
{
    if (currentUser()) {
        $_SESSION['last_activity'] = time();
    }
}

function requireAdmin(): void
{
    if ((currentUser()['role'] ?? null) !== 'admin') {
        http_response_code(403);
        exit('Solo el administrador puede crear usuarios.');
    }
}

function createUser(PDO $db): void
{
    requireAdmin();
    $username = requiredText('username', 'nombre de usuario', 40);
    $password = (string) ($_POST['password'] ?? '');
    if (strlen($username) < 3) {
        throw new InvalidArgumentException('El nombre de usuario debe tener al menos 3 caracteres.');
    }
    if (strlen($password) < 8 || strlen($password) > 72) {
        throw new InvalidArgumentException('La contraseña debe tener entre 8 y 72 caracteres.');
    }

    $statement = $db->prepare(
        'INSERT INTO users (username, password_hash, role) VALUES (?, ?, ?)'
    );
    $statement->execute([$username, password_hash($password, PASSWORD_DEFAULT), 'user']);
    flash('Usuario creado.');
}

function handleAuthPost(PDO $db): never
{
    if (!hash_equals($_SESSION['csrf'], (string) ($_POST['csrf'] ?? ''))) {
        http_response_code(403);
        exit('Solicitud no válida. Recargue la página e inténtelo de nuevo.');
    }

    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'login') {
        $username = trim((string) ($_POST['username'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $statement = $db->prepare('SELECT id, username, password_hash, role FROM users WHERE username = ?');
        $statement->execute([$username]);
        $user = $statement->fetch(PDO::FETCH_ASSOC);
        if ($user && password_verify($password, $user['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['user'] = [
                'id' => (int) $user['id'],
                'username' => $user['username'],
                'role' => $user['role'],
            ];
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
            $_SESSION['last_activity'] = time();
            flash('Sesión iniciada.');
        } else {
            flash('Usuario o contraseña incorrectos.', 'error');
        }
        redirect();
    }

    if ($action === 'logout') {
        session_regenerate_id(true);
        unset($_SESSION['user'], $_SESSION['last_activity']);
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
        flash('Sesión cerrada.');
        redirect();
    }

    if ($action !== 'create_user') {
        throw new InvalidArgumentException('La acción de autenticación no es válida.');
    }

    requireAdmin();
    try {
        createUser($db);
    } catch (InvalidArgumentException $exception) {
        flash($exception->getMessage(), 'error');
    } catch (PDOException $exception) {
        $driverCode = (int) ($exception->errorInfo[1] ?? 0);
        if (in_array($driverCode, [1062, 19], true)) {
            flash('Ese nombre de usuario ya está registrado.', 'error');
        } else {
            throw $exception;
        }
    }
    redirect('view=users');
}
