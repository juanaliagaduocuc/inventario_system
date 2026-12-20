<?php
declare(strict_types=1);

function handlePost(PDO $db): never
{
    if (!hash_equals($_SESSION['csrf'], (string) ($_POST['csrf'] ?? ''))) {
        http_response_code(403);
        exit('Solicitud no válida. Recargue la página e inténtelo de nuevo.');
    }

    try {
        $action = (string) ($_POST['action'] ?? '');
        if ($action === 'add_category') {
            addCategory($db);
        } elseif ($action === 'save_product') {
            saveProduct($db);
        } elseif ($action === 'delete_product') {
            deleteProduct($db);
        } elseif ($action === 'adjust_stock') {
            adjustStock($db);
        } else {
            throw new InvalidArgumentException('La acción solicitada no es válida.');
        }
    } catch (InvalidArgumentException $exception) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        flash($exception->getMessage(), 'error');
    } catch (PDOException $exception) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        $driverCode = (int) ($exception->errorInfo[1] ?? 0);
        if (in_array($driverCode, [1062, 1452, 3819, 19], true)) {
            flash('No se pudo guardar: verifique que la categoría exista y que los nombres y códigos no se repitan.', 'error');
        } else {
            throw $exception;
        }
    }
    redirect();
}
