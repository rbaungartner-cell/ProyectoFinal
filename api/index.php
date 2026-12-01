<?php

require_once __DIR__ . '/includes/comunes.php';
require_once __DIR__ . '/includes/inventario.php';
require_once __DIR__ . '/includes/prestamos.php';
require_once __DIR__ . '/includes/movimientos.php';
require_once __DIR__ . '/includes/personal.php';
require_once __DIR__ . '/includes/rutas.php';

$metodo = $_SERVER['REQUEST_METHOD'];
$ruta = '';

if (isset($_SERVER['PATH_INFO'])) {
    $ruta = $_SERVER['PATH_INFO'];
} elseif (isset($_GET['ruta'])) {
    $ruta = $_GET['ruta'];
}

$ruta = trim($ruta, '/');
$partes = array();
if ($ruta !== '') {
    $partes = explode('/', $ruta);
}

$datos = json_decode(file_get_contents('php://input'), true);
if (!is_array($datos)) {
    $datos = array();
}

$recurso = '';
$id = 0;
$accion = '';

if (isset($partes[0])) {
    $recurso = $partes[0];
}
if (isset($partes[1])) {
    $id = (int) $partes[1];
}
if (isset($partes[2])) {
    $accion = $partes[2];
}

try {
    if ($recurso === '') {
        responder(listaDeRutas());
    }

    $pdo = conectar($config);

    if ($recurso === 'login' && $metodo === 'POST') {
        responder(iniciarSesion($datos));
    }

    if ($recurso === 'logout' && $metodo === 'POST') {
        $_SESSION = array();
        session_destroy();
        responder(array('ok' => true));
    }

    $usuario = usuarioActual();

    switch ($recurso) {
        case 'sesion':
            responder(datosSesion($usuario));
            break;

        case 'configuracion':
            responder(array(
                'hora_limite' => $config['hora_limite'],
                'turnos' => $config['turnos'],
                'estados_ejemplar' => $config['estados_ejemplar']
            ));
            break;

        case 'resumen':
            responder(resumen());
            break;

        case 'ubicaciones':
            responder(filas('SELECT * FROM Ubicacion ORDER BY Id_ubicacion'));
            break;

        case 'profesores':
            if ($metodo === 'GET') { responder(filas('SELECT * FROM Profesor ORDER BY Apellido, Nombre')); }
            soloAdmin($usuario);
            if ($metodo === 'POST') { responder(crearProfesor($datos), 201); }
            if ($metodo === 'PATCH' && $id > 0) { editarProfesor($id, $datos); responder(array('ok' => true)); }
            if ($metodo === 'DELETE' && $id > 0) { eliminarProfesor($id); responder(array('ok' => true)); }
            break;

        case 'categorias':
            responder(array_column(filas('SELECT DISTINCT Categoria FROM Herramientas ORDER BY Categoria'), 'Categoria'));
            break;

        case 'herramientas':
            if ($metodo === 'GET') {
                responder(listarHerramientas());
            }
            if ($metodo === 'POST' && $id === 0) {
                responder(crearHerramienta($usuario, $datos), 201);
            }
            if ($metodo === 'PATCH' && $id > 0 && $accion === '') {
                soloAdmin($usuario); editarHerramienta($id, $datos); responder(array('ok' => true));
            }
            if ($metodo === 'POST' && $accion === 'reposicion') {
                reponerHerramienta($usuario, $id, $datos);
                responder(array('ok' => true));
            }
            if ($metodo === 'POST' && $accion === 'reparacion') {
                sacarDeDisponibles($usuario, $id, $datos, 'En reparacion', false);
                responder(array('ok' => true));
            }
            if ($metodo === 'POST' && $accion === 'reparacion-devolucion') {
                devolverDeReparacion($usuario, $id, $datos);
                responder(array('ok' => true));
            }
            if ($metodo === 'POST' && $accion === 'baja') {
                sacarDeDisponibles($usuario, $id, $datos, 'Dada de baja', true);
                responder(array('ok' => true));
            }
            if ($metodo === 'DELETE' && $id > 0) {
                eliminarHerramienta($id);
                responder(array('ok' => true));
            }
            break;

        case 'ejemplares':
            if ($metodo === 'GET') {
                responder(listarEjemplares());
            }
            if ($metodo === 'PATCH' && $id > 0) {
                cambiarEstadoEjemplar($usuario, $id, $datos);
                responder(array('ok' => true));
            }
            break;

        case 'prestamos':
            if ($metodo === 'GET' && $id === 0) {
                responder(listarPrestamos($_GET));
            }
            if ($metodo === 'GET' && $id > 0) {
                responder(obtenerPrestamo($id));
            }
            if ($metodo === 'POST' && $id === 0) {
                responder(crearPrestamo($usuario, $datos), 201);
            }
            if ($metodo === 'POST' && $accion === 'devoluciones') {
                registrarDevolucion($usuario, $id, $datos);
                responder(array('ok' => true));
            }
            if ($metodo === 'POST' && $accion === 'herramientas') {
                agregarAlPrestamo($usuario, $id, $datos);
                responder(array('ok' => true));
            }
            break;

        case 'movimientos':
            if ($metodo === 'GET') {
                responder(listarMovimientos($_GET));
            }
            break;

        case 'personal':
            soloAdmin($usuario);
            if ($metodo === 'GET') {
                responder(filas('SELECT DNI_usuario, Apellido, Nombre, Telefono, Turno FROM Usuario ORDER BY Apellido, Nombre'));
            }
            if ($metodo === 'POST') {
                agregarPersonal($datos);
                responder(array('ok' => true), 201);
            }
            if ($metodo === 'PATCH' && isset($partes[1])) {
                editarPersonal(urldecode($partes[1]), $datos);
                responder(array('ok' => true));
            }
            if ($metodo === 'DELETE' && isset($partes[1])) {
                eliminarPersonal($usuario, urldecode($partes[1]));
                responder(array('ok' => true));
            }
            break;
    }

    falla('Esa ruta no existe.', 404);

} catch (PDOException $error) {
    error_log($error->getMessage());
    responder(array(
        'mensaje' => 'No se pudo usar la base de datos. Revisá que MySQL esté encendido en XAMPP y que se haya importado base_de_datos.sql.',
        'detalle' => $error->getMessage()
    ), 500);

} catch (Exception $error) {
    $codigo = $error->getCode();
    if ($codigo === 0) {
        $codigo = 400;
    }
    responder(array('mensaje' => $error->getMessage()), $codigo);

} catch (Throwable $error) {
    error_log($error->getMessage());
    responder(array(
        'mensaje' => 'Ocurrió un error inesperado en el servidor.',
        'detalle' => $error->getMessage()
    ), 500);
}
