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
        switch ($action) {
            case 'add_category':
                addCategory($db);
                break;
            case 'save_product':
                saveProduct($db);
                break;
            case 'delete_product':
                deleteProduct($db);
                break;
            case 'adjust_stock':
                adjustStock($db);
                break;
            default:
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
