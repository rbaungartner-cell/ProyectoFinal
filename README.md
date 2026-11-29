# Sistema de gestión del pañol

Proyecto con frontend (HTML, CSS y JavaScript) y API (PHP + MySQL) en un mismo directorio.

## Ver la parte visual en GitHub Pages

1. Subí el contenido completo de este repositorio a GitHub.
2. Entrá en **Settings → Pages**.
3. En **Build and deployment**, elegí **Deploy from a branch**.
4. Seleccioná la rama `main` y la carpeta `/ (root)`.
5. Guardá. GitHub te va a mostrar el enlace público.

GitHub Pages solamente publica archivos estáticos. Sirve para mostrar la pantalla de acceso y el diseño, pero no ejecuta PHP ni MySQL; por eso el inicio de sesión y las funciones que consultan la API no van a funcionar desde ese enlace.

## Instalar el sistema completo con XAMPP

1. Copiá la carpeta `Sistema-Panol` dentro de `C:\\xampp\\htdocs\\`.
2. Iniciá Apache y MySQL desde el panel de XAMPP.
3. Abrí `http://localhost/phpmyadmin/`.
4. Importá el archivo `api/base_de_datos.sql`.
5. Revisá la conexión en `api/config.php` si tu usuario o contraseña de MySQL son distintos a los valores por defecto de XAMPP.
6. Abrí `http://localhost/Sistema-Panol/`.

La API queda disponible en `http://localhost/Sistema-Panol/api/index.php`. Al abrir esa dirección se muestra el listado de rutas en JSON.

## Cómo está organizado el código

- `index.html` y `panel.html`: las dos pantallas principales.
- `css/`: estilos del login y del panel.
- `js/login.js`: inicio de sesión.
- `js/panel-base.js`: funciones comunes y comunicación con la API.
- `js/panel-prestamos.js`: préstamos y devoluciones.
- `js/panel-inventario.js`: inventario y personal.
- `js/panel-historial.js`: historial y arranque del panel.
- `img/`: imágenes y logos.
- `api/index.php`: recibe las rutas y decide qué función ejecutar.
- `api/includes/comunes.php`: conexión, consultas y funciones compartidas.
- `api/includes/inventario.php`: herramientas y equipos.
- `api/includes/prestamos.php`: préstamos y devoluciones.
- `api/includes/movimientos.php`: movimientos de stock.
- `api/includes/personal.php`: altas y bajas del personal.
- `api/includes/rutas.php`: resumen y listado de rutas.

El código usa condiciones `if/else` con bloques separados y nombres de variables descriptivos. Los comentarios se dejaron cortos, solo para indicar qué hace cada parte.

## Importante

La dirección de la API está configurada como ruta relativa (`api/index.php`) para que funcione al instalar el proyecto dentro de `htdocs`, sin tener que separar frontend y backend.
