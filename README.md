# Inventario "System"

Aplicación PHP desplegada en Wasmer para el sistema de inventario "System".

## Despliegue

`https://inventario-system.wasmer.app/index.php`

## Pruebas con Selenium

Define la cuenta de prueba y ejecuta:

```powershell
$env:WEBTEST_USERNAME = "admin"
$env:WEBTEST_PASSWORD = Read-Host "Contraseña de prueba"
python tests/test_web.py
```

Cada ejecución guarda el registro en `tests/logs/test_web.log`. Puedes cambiar la ruta con:

```powershell
$env:WEBTEST_LOG_FILE = "C:\temp\inventario_web_tests.log"
python tests/test_web.py
```

El registro incluye el inicio de la ejecución, cada prueba, su resultado, la duración y el número final de pruebas exitosas, fallidas, con error u omitidas.
