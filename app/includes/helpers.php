<?php
declare(strict_types=1);

function h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function redirect(string $query = ''): never
{
    header('Location: index.php' . ($query === '' ? '' : '?' . $query));
    exit;
}

function flash(string $message, string $kind = 'success'): void
{
    $_SESSION['flash'] = ['message' => $message, 'kind' => $kind];
}

function requiredText(string $key, string $label, int $maxLength): string
{
    $value = trim((string) ($_POST[$key] ?? ''));
    $length = preg_match_all('/./us', $value);
    if ($value === '' || $length === false || $length > $maxLength) {
        throw new InvalidArgumentException("El campo {$label} es obligatorio y admite hasta {$maxLength} caracteres.");
    }
    return $value;
}

function csrfField(): string
{
    return '<input type="hidden" name="csrf" value="' . h($_SESSION['csrf']) . '">';
}

function ensureCsrfToken(): void
{
    if (!isset($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
}
