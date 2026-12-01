<?php

function agregarPersonal($datos) {
    global $config;
    $dni = trim($datos['DNI_usuario'] ?? '');
    $apellido = trim($datos['Apellido'] ?? '');
    $nombre = trim($datos['Nombre'] ?? '');
    $telefono = trim($datos['Telefono'] ?? '');
    $turno = $datos['Turno'] ?? '';
    $clave = (string) ($datos['Password'] ?? '');
    if ($apellido === '' || $nombre === '') { falla('Completá apellido y nombre.'); }
    if (!preg_match('/^\d{7,8}$/', $dni)) { falla('El DNI debe tener 7 u 8 números.'); }
    if (strlen($clave) < 6) { falla('La contraseña debe tener seis caracteres.'); }
    if (!in_array($turno, array_column($config['turnos'], 'nombre'), true)) { falla('Elegí un turno válido.'); }
    if (fila('SELECT DNI_usuario FROM Usuario WHERE DNI_usuario = ?', array($dni))) { falla('Ese DNI ya está registrado.'); }
    consultar('INSERT INTO Usuario (DNI_usuario, Apellido, Nombre, Telefono, Turno, Password_hash, Rol) VALUES (?, ?, ?, ?, ?, ?, ?)', array($dni, $apellido, $nombre, $telefono ?: null, $turno, password_hash($clave, PASSWORD_DEFAULT), 'panolero'));
}

function editarPersonal($dni, $datos) {
    global $config;
    $persona = fila('SELECT * FROM Usuario WHERE DNI_usuario = ?', array($dni));
    if (!$persona) { falla('No se encontró a la persona.', 404); }
    if ($persona['Rol'] === 'admin') { falla('No se modifica esta cuenta.'); }
    $apellido = trim($datos['Apellido'] ?? $persona['Apellido']);
    $nombre = trim($datos['Nombre'] ?? $persona['Nombre']);
    $telefono = trim($datos['Telefono'] ?? (string) $persona['Telefono']);
    $turno = $datos['Turno'] ?? $persona['Turno'];
    if ($apellido === '' || $nombre === '') { falla('Completá apellido y nombre.'); }
    if (!in_array($turno, array_column($config['turnos'], 'nombre'), true)) { falla('Elegí un turno válido.'); }
    consultar('UPDATE Usuario SET Apellido = ?, Nombre = ?, Telefono = ?, Turno = ? WHERE DNI_usuario = ?', array($apellido, $nombre, $telefono ?: null, $turno, $dni));
    if (!empty($datos['Password'])) {
        if (strlen($datos['Password']) < 6) { falla('La contraseña debe tener seis caracteres.'); }
        consultar('UPDATE Usuario SET Password_hash = ? WHERE DNI_usuario = ?', array(password_hash($datos['Password'], PASSWORD_DEFAULT), $dni));
    }
}

function eliminarPersonal($usuario, $dni) {
    if ($dni === $usuario['DNI_usuario']) { falla('No podés eliminar tu propia cuenta.'); }
    $persona = fila('SELECT Rol FROM Usuario WHERE DNI_usuario = ?', array($dni));
    if (!$persona) { falla('No se encontró a la persona.', 404); }
    if ($persona['Rol'] === 'admin') { falla('No se elimina administración.'); }
    $tiene = fila('SELECT Id_prestamo AS id FROM Prestamo WHERE DNI_usuario = ? UNION SELECT Id_movimiento FROM Movimiento_stock WHERE DNI_usuario = ? LIMIT 1', array($dni, $dni));
    if ($tiene) { falla('La persona tiene movimientos registrados.'); }
    consultar('DELETE FROM Usuario WHERE DNI_usuario = ?', array($dni));
}

function crearProfesor($datos) {
    $apellido = trim($datos['Apellido'] ?? '');
    $nombre = trim($datos['Nombre'] ?? '');
    if ($apellido === '' || $nombre === '') { falla('Completá apellido y nombre.'); }
    if (fila('SELECT Id_profesor FROM Profesor WHERE Apellido = ? AND Nombre = ?', array($apellido, $nombre))) { falla('El profesor ya existe.'); }
    $id = nuevoId('Profesor', 'Id_profesor');
    consultar('INSERT INTO Profesor (Id_profesor, Apellido, Nombre) VALUES (?, ?, ?)', array($id, $apellido, $nombre));
    return array('Id_profesor' => $id);
}

function editarProfesor($id, $datos) {
    $apellido = trim($datos['Apellido'] ?? '');
    $nombre = trim($datos['Nombre'] ?? '');
    if ($apellido === '' || $nombre === '') { falla('Completá apellido y nombre.'); }
    consultar('UPDATE Profesor SET Apellido = ?, Nombre = ? WHERE Id_profesor = ?', array($apellido, $nombre, $id));
}

function eliminarProfesor($id) {
    if (fila('SELECT Id_prestamo FROM Prestamo WHERE Id_profesor = ? LIMIT 1', array($id))) { falla('El profesor tiene préstamos registrados.'); }
    consultar('DELETE FROM Profesor WHERE Id_profesor = ?', array($id));
}
