<?php
// Personal del pañol.

function agregarPersonal($datos) {
    global $config;

    $dni = '';
    $apellido = '';
    $nombre = '';
    $telefono = '';
    $turno = '';

    if (isset($datos['DNI_usuario'])) {
        $dni = trim($datos['DNI_usuario']);
    }
    if (isset($datos['Apellido'])) {
        $apellido = trim($datos['Apellido']);
    }
    if (isset($datos['Nombre'])) {
        $nombre = trim($datos['Nombre']);
    }
    if (isset($datos['Telefono'])) {
        $telefono = trim($datos['Telefono']);
    }
    if (isset($datos['Turno'])) {
        $turno = $datos['Turno'];
    }

    if ($apellido === '' || $nombre === '') {
        falla('Completá el apellido y el nombre.');
    }

    if (!preg_match('/^\d{7,8}$/', $dni)) {
        falla('El DNI tiene que tener 7 u 8 números.');
    }

    $turnosPermitidos = array_column($config['turnos'], 'nombre');
    if (!in_array($turno, $turnosPermitidos, true)) {
        falla('Elegí un turno.');
    }

    if (fila('SELECT DNI_usuario FROM Usuario WHERE DNI_usuario = ?', array($dni))) {
        falla('Ya hay una persona con ese DNI.');
    }

    if ($telefono === '') {
        $telefono = null;
    }

    consultar(
        'INSERT INTO Usuario (DNI_usuario, Apellido, Nombre, Telefono, Turno) VALUES (?, ?, ?, ?, ?)',
        array($dni, $apellido, $nombre, $telefono, $turno)
    );
}

function eliminarPersonal($usuario, $dni) {
    global $config;

    if ($dni === $config['dni_admin']) {
        falla('No se puede eliminar la cuenta de administración.');
    }

    if ($dni === $usuario['DNI_usuario']) {
        falla('No podés eliminar tu propia cuenta.');
    }

    if (!fila('SELECT DNI_usuario FROM Usuario WHERE DNI_usuario = ?', array($dni))) {
        falla('No se encontró a la persona.', 404);
    }

    $tiene = fila(
        'SELECT Id_prestamo AS id FROM Prestamo WHERE DNI_usuario = ? UNION SELECT Id_movimiento FROM Movimiento_stock WHERE DNI_usuario = ? LIMIT 1',
        array($dni, $dni)
    );

    if ($tiene) {
        falla('No se puede eliminar: ya registró préstamos o movimientos.');
    }

    consultar('DELETE FROM Usuario WHERE DNI_usuario = ?', array($dni));
}
