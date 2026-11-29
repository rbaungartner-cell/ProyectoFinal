<?php
// Funciones que usa toda la API.

session_start();
header('Content-Type: application/json; charset=utf-8');

$config = require dirname(__DIR__) . '/config.php';
date_default_timezone_set($config['zona_horaria']);

function falla($mensaje, $codigo = 400) {
    throw new Exception($mensaje, $codigo);
}

function responder($datos, $codigo = 200) {
    http_response_code($codigo);
    echo json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_PARTIAL_OUTPUT_ON_ERROR);
    exit;
}

function conectar($config) {
    $db = $config['db'];
    $conexion = new PDO(
        "mysql:host=" . $db['host'] . ";dbname=" . $db['nombre'] . ";charset=utf8mb4",
        $db['usuario'],
        $db['clave'],
        array(
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false
        )
    );

    return $conexion;
}

function consultar($sql, $parametros = array()) {
    global $pdo;
    $consulta = $pdo->prepare($sql);
    $consulta->execute($parametros);
    return $consulta;
}

function filas($sql, $parametros = array()) {
    $consulta = consultar($sql, $parametros);
    return $consulta->fetchAll();
}

function fila($sql, $parametros = array()) {
    $consulta = consultar($sql, $parametros);
    $resultado = $consulta->fetch();

    if ($resultado === false) {
        return null;
    }

    return $resultado;
}

// Las tablas usan el último número más uno como nuevo ID.
function nuevoId($tabla, $columna) {
    global $pdo;
    $consulta = $pdo->query("SELECT COALESCE(MAX($columna), 0) + 1 FROM $tabla FOR UPDATE");
    return (int) $consulta->fetchColumn();
}

function fechaIso($texto) {
    if ($texto === null || $texto === '') {
        return null;
    }

    $fecha = new DateTime($texto);
    return $fecha->format('c');
}

function ahora() {
    return date('Y-m-d H:i:s');
}

function esCantidad($numero) {
    if (!is_int($numero)) {
        return false;
    }

    if ($numero < 1) {
        return false;
    }

    return true;
}

function minusculas($texto) {
    if (function_exists('mb_strtolower')) {
        return mb_strtolower($texto);
    }

    return strtolower($texto);
}

function vacio($texto) {
    if (!is_string($texto)) {
        return true;
    }

    if (trim($texto) === '') {
        return true;
    }

    return false;
}

// Reglas de turnos y fechas.
function turnoDe($fecha) {
    global $config;
    $hora = (new DateTime($fecha))->format('H:i');

    foreach ($config['turnos'] as $turno) {
        if ($hora >= $turno['desde'] && $hora <= $turno['hasta']) {
            return $turno['nombre'];
        }
    }

    return 'Fuera de turno';
}

function limiteDe($retiro) {
    global $config;
    $limite = new DateTime($retiro);
    $partesHora = explode(':', $config['hora_limite']);
    $hora = (int) $partesHora[0];
    $minutos = (int) $partesHora[1];

    $limite->setTime($hora, $minutos, 0);

    if ($limite <= new DateTime($retiro)) {
        $limite->modify('+1 day');
    }

    return $limite->format('Y-m-d H:i:s');
}

function esIndividual($categoria) {
    global $config;

    foreach ($config['categorias_individuales'] as $categoriaIndividual) {
        if (minusculas($categoriaIndividual) === minusculas(trim($categoria))) {
            return true;
        }
    }

    return false;
}

function nombreCompleto($usuario) {
    global $config;

    if ($usuario['DNI_usuario'] === $config['dni_admin']) {
        return 'Administración';
    }

    return trim($usuario['Nombre'] . ' ' . $usuario['Apellido']);
}

// Sesión y permisos.
function usuarioActual() {
    if (empty($_SESSION['dni'])) {
        falla('Iniciá sesión para continuar.', 401);
    }

    $usuario = fila('SELECT * FROM Usuario WHERE DNI_usuario = ?', array($_SESSION['dni']));

    if ($usuario === null) {
        falla('Iniciá sesión para continuar.', 401);
    }

    return $usuario;
}

function datosSesion($usuario) {
    global $config;

    $esAdmin = false;
    if ($usuario['DNI_usuario'] === $config['dni_admin']) {
        $esAdmin = true;
    }

    return array(
        'DNI_usuario' => $usuario['DNI_usuario'],
        'Apellido' => $usuario['Apellido'],
        'Nombre' => $usuario['Nombre'],
        'Turno' => $usuario['Turno'],
        'nombre_completo' => nombreCompleto($usuario),
        'es_admin' => $esAdmin
    );
}

function soloAdmin($usuario) {
    global $config;

    if ($usuario['DNI_usuario'] !== $config['dni_admin']) {
        falla('Esta acción es solo para administración.', 403);
    }
}

function iniciarSesion($datos) {
    global $config;

    $dni = '';
    if (isset($datos['usuario'])) {
        $dni = trim($datos['usuario']);
    }

    $clave = '';
    if (isset($datos['password'])) {
        $clave = (string) $datos['password'];
    }

    if ($dni === '') {
        falla('Usuario o contraseña incorrectos.', 401);
    }

    $usuario = fila('SELECT * FROM Usuario WHERE DNI_usuario = ?', array($dni));

    if ($usuario === null) {
        falla('Usuario o contraseña incorrectos.', 401);
    }

    // Administración usa una clave fija; el resto usa su DNI.
    if ($usuario['DNI_usuario'] === $config['dni_admin']) {
        $claveCorrecta = $config['clave_admin'];
    } else {
        $claveCorrecta = $usuario['DNI_usuario'];
    }

    if (!hash_equals((string) $claveCorrecta, $clave)) {
        falla('Usuario o contraseña incorrectos.', 401);
    }

    session_regenerate_id(true);
    $_SESSION['dni'] = $usuario['DNI_usuario'];

    return datosSesion($usuario);
}
