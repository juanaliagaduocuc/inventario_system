# Inventario + Wasmer

Este ejemplo muestra cómo ejecutar una aplicación sencilla de **PHP** en **Wasmer Edge** usando el servidor integrado de PHP.

## Demo

`https://inventario-system.wasmer.app/index.php`

## Cómo funciona

El archivo principal es `app/index.php`:

* Contiene la lógica de inicio de sesión, productos, categorías, stock e historial.
* Se conecta a SQLite o a MySQL cuando están configuradas las variables `DB_*`.
* Wasmer ejecuta el archivo PHP para cada solicitud.

## Ejecutarlo en tu computadora

```bash
php -t app -S 127.0.0.1:8080
```

Abre `http://127.0.0.1:8080/` en el navegador. Puedes editar los archivos dentro de `app/` y recargar la página para ver los cambios.

## Pruebas con el navegador

Antes de ejecutar todas las pruebas con Selenium, define la cuenta de prueba que ya existe en la aplicación:

```powershell
$env:WEBTEST_USERNAME = "admin"
$env:WEBTEST_PASSWORD = Read-Host "Contraseña de prueba"
python tests/test_web.py
```

## Desplegar en Wasmer

1. Incluye la carpeta `app/` y sus archivos PHP en el despliegue.
2. Configura PHP para publicar esa carpeta, por ejemplo: `php -t app -S 0.0.0.0:$PORT`.
3. Ejecuta `wasmer deploy` y abre la dirección que aparezca en Wasmer.
