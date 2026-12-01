<?php

const SQL_PRESTAMOS = "SELECT p.*, CONCAT(pr.Apellido, ', ', pr.Nombre) AS Profesor, IF(u.Rol = 'admin', 'Administración', CONCAT(u.Nombre, ' ', u.Apellido)) AS Usuario FROM Prestamo p JOIN Profesor pr ON pr.Id_profesor = p.Id_profesor JOIN Usuario u ON u.DNI_usuario = p.DNI_usuario";

function armarPrestamos($prestamos, $conHistoria = false) {
    if (!$prestamos) { return array(); }
    $ids = array_column($prestamos, 'Id_prestamo');
    $marcas = implode(',', array_fill(0, count($ids), '?'));
    $detalles = filas("SELECT d.*, COALESCE(d.Id_herramienta, e.Id_herramienta) AS Herramienta_id, h.Nombre_herramienta, e.Modelo, e.Marca, h.Es_individual FROM Detalle_prestamo d LEFT JOIN Ejemplar_Individual e ON e.Id_ejemplar = d.Id_ejemplar JOIN Herramientas h ON h.Id_herramienta = COALESCE(d.Id_herramienta, e.Id_herramienta) WHERE d.Id_prestamo IN ($marcas) ORDER BY d.Id_detalle_prestamo", $ids);
    $porPrestamo = array();
    foreach ($detalles as $d) { $porPrestamo[$d['Id_prestamo']][] = $d; }
    foreach ($prestamos as &$p) {
        $items = array();
        $detalleFinal = array();
        $detalle = $porPrestamo[$p['Id_prestamo']] ?? array();
        foreach ($detalle as $d) {
            $clave = $d['Id_ejemplar'] ? 'e' . $d['Id_ejemplar'] : 'h' . $d['Herramienta_id'];
            if (!isset($items[$clave])) {
                $nombre = $d['Nombre_herramienta'];
                if (!empty($d['Modelo'])) { $nombre .= ' - ' . $d['Modelo']; }
                $items[$clave] = array('Id_ejemplar' => $d['Id_ejemplar'] ? (int) $d['Id_ejemplar'] : -(int) $d['Herramienta_id'], 'Id_herramienta' => $d['Herramienta_id'], 'Individual' => (bool) $d['Es_individual'], 'Nombre' => $nombre, 'pedidas' => 0, 'devueltas' => 0, 'rotas' => 0, 'pendientes' => 0);
            }
            $items[$clave]['pedidas'] += (int) $d['Cantidad_prestada'];
            if ($d['Estado_devolucion'] === 'Rota') { $items[$clave]['rotas'] += (int) $d['Cantidad_devuelta']; }
            else { $items[$clave]['devueltas'] += (int) $d['Cantidad_devuelta']; }
            $d['Fecha_hora_devolucion'] = fechaIso($d['Fecha_hora_devolucion']);
            $detalleFinal[] = $d;
        }
        foreach ($items as &$item) { $item['pendientes'] = $item['pedidas'] - $item['devueltas'] - $item['rotas']; }
        unset($item);
        $p['turno'] = turnoDe($p['Fecha_hora_prestamo']);
        $p['estado'] = $p['Estado_prestamo'];
        if ($p['Estado_prestamo'] === 'Activo' && new DateTime($p['Fecha_limite_devolucion']) < new DateTime()) { $p['estado'] = 'Vencido'; }
        if ($p['Estado_prestamo'] === 'Finalizado') {
            $rotas = array_sum(array_column($items, 'rotas'));
            if ($rotas > 0) { $p['estado'] = 'Finalizado con roturas'; }
        }
        $p['Fecha_hora_prestamo'] = fechaIso($p['Fecha_hora_prestamo']);
        $p['Fecha_limite_devolucion'] = fechaIso($p['Fecha_limite_devolucion']);
        $p['items'] = array_values($items);
        $p['detalle'] = $detalleFinal ?? array();
        unset($detalleFinal);
        if ($conHistoria) {
            $p['historia'] = filas("SELECT m.Fecha_hora, m.Tipo_movimiento, m.Cantidad, m.Motivo, h.Nombre_herramienta, IF(u.Rol = 'admin', 'Administración', CONCAT(u.Nombre, ' ', u.Apellido)) AS Usuario FROM Movimiento_stock m JOIN Herramientas h ON h.Id_herramienta = m.Id_herramienta LEFT JOIN Usuario u ON u.DNI_usuario = m.DNI_usuario WHERE m.Motivo LIKE ? ORDER BY m.Fecha_hora, m.Id_movimiento", array('%#' . $p['Id_prestamo']));
            foreach ($p['historia'] as &$m) { $m['Fecha_hora'] = fechaIso($m['Fecha_hora']); }
            unset($m);
        }
    }
    unset($p);
    return $prestamos;
}

function listarPrestamos($filtros) {
    $condiciones = array(); $parametros = array();
    if (!empty($filtros['abiertos'])) { $condiciones[] = "p.Estado_prestamo = 'Activo'"; }
    if (!empty($filtros['profesor'])) { $condiciones[] = 'p.Id_profesor = ?'; $parametros[] = (int) $filtros['profesor']; }
    if (!empty($filtros['desde'])) { $condiciones[] = 'p.Fecha_hora_prestamo >= ?'; $parametros[] = $filtros['desde'] . ' 00:00:00'; }
    if (!empty($filtros['hasta'])) { $condiciones[] = 'p.Fecha_hora_prestamo <= ?'; $parametros[] = $filtros['hasta'] . ' 23:59:59'; }
    $where = $condiciones ? ' WHERE ' . implode(' AND ', $condiciones) : '';
    $lista = armarPrestamos(filas(SQL_PRESTAMOS . $where . ' ORDER BY p.Id_prestamo DESC', $parametros));
    $salida = array();
    foreach ($lista as $p) {
        if (!empty($filtros['estado']) && $p['estado'] !== $filtros['estado']) { continue; }
        if (!empty($filtros['turno']) && $p['turno'] !== $filtros['turno']) { continue; }
        if (!empty($filtros['texto'])) {
            $texto = minusculas($p['Profesor'] . ' ' . $p['Usuario'] . ' ' . implode(' ', array_column($p['items'], 'Nombre')));
            if (strpos($texto, minusculas($filtros['texto'])) === false) { continue; }
        }
        $salida[] = $p;
    }
    return paginar($salida, $filtros);
}

function paginar($lista, $filtros) {
    $limite = isset($filtros['limite']) ? max(1, (int) $filtros['limite']) : 50;
    $filasPagina = !empty($filtros['todos']) ? $lista : array_slice($lista, 0, $limite);
    return array('filas' => $filasPagina, 'total' => count($lista));
}

function obtenerPrestamo($id) {
    $prestamos = armarPrestamos(filas(SQL_PRESTAMOS . ' WHERE p.Id_prestamo = ?', array($id)), true);
    if (!$prestamos) { falla('No se encontró el préstamo.', 404); }
    return $prestamos[0];
}

function buscarPrestamoAbierto($id) {
    $p = fila('SELECT * FROM Prestamo WHERE Id_prestamo = ? FOR UPDATE', array($id));
    if (!$p) { falla('No se encontró el préstamo.', 404); }
    if ($p['Estado_prestamo'] !== 'Activo') { falla('Este préstamo ya está finalizado.'); }
    return $p;
}

function revisarItem($item) {
    $cantidad = $item['cantidad'] ?? null;
    if (!esCantidad($cantidad)) { falla('Ingresá cantidades válidas.'); }
    if (!empty($item['Id_ejemplar']) && (int) $item['Id_ejemplar'] > 0) {
        $e = fila('SELECT * FROM Ejemplar_Individual WHERE Id_ejemplar = ? FOR UPDATE', array((int) $item['Id_ejemplar']));
        if (!$e) { falla('No se encontró el equipo.'); }
        $h = buscarHerramienta($e['Id_herramienta']);
        if (!esIndividual($h) || $cantidad !== 1 || $e['Estado_actual'] !== 'Disponible') { falla('El equipo no está disponible para préstamo.'); }
        return array('Id_ejemplar' => (int) $e['Id_ejemplar'], 'Id_herramienta' => (int) $h['Id_herramienta'], 'cantidad' => 1, 'Nombre' => $e['Modelo']);
    }
    $id = (int) ($item['Id_herramienta'] ?? 0);
    if ($id < 1 && !empty($item['Id_ejemplar']) && (int) $item['Id_ejemplar'] < 0) { $id = abs((int) $item['Id_ejemplar']); }
    $h = buscarHerramienta($id);
    if (esIndividual($h)) { falla('Seleccioná el ejemplar individual.'); }
    if ($cantidad > (int) $h['Cantidad_disponible']) { falla('No hay suficiente stock disponible de ' . $h['Nombre_herramienta'] . '.'); }
    return array('Id_ejemplar' => null, 'Id_herramienta' => $id, 'cantidad' => $cantidad, 'Nombre' => $h['Nombre_herramienta']);
}

function retirarItem($usuario, $revision, $idPrestamo) {
    consultar('UPDATE Herramientas SET Cantidad_disponible = Cantidad_disponible - ? WHERE Id_herramienta = ?', array($revision['cantidad'], $revision['Id_herramienta']));
    if ($revision['Id_ejemplar']) { consultar("UPDATE Ejemplar_Individual SET Estado_actual = 'Prestada' WHERE Id_ejemplar = ?", array($revision['Id_ejemplar'])); }
    registrarMovimiento($usuario, $revision['Id_herramienta'], 'Egreso', $revision['cantidad'], 'Préstamo #' . $idPrestamo);
}

function buscarOCrearProfesor($texto) {
    if (vacio($texto)) { falla('Completá el profesor responsable.'); }
    $partes = explode(',', $texto, 2);
    if (count($partes) !== 2 || trim($partes[0]) === '' || trim($partes[1]) === '') { falla('Escribí Apellido, Nombre.'); }
    $apellido = trim($partes[0]); $nombre = trim($partes[1]);
    $p = fila('SELECT Id_profesor FROM Profesor WHERE Apellido = ? AND Nombre = ?', array($apellido, $nombre));
    if ($p) { return (int) $p['Id_profesor']; }
    $id = nuevoId('Profesor', 'Id_profesor');
    consultar('INSERT INTO Profesor (Id_profesor, Apellido, Nombre) VALUES (?, ?, ?)', array($id, $apellido, $nombre));
    return $id;
}

function crearPrestamo($usuario, $datos) {
    global $pdo;
    if (empty($datos['items']) || !is_array($datos['items'])) { falla('Agregá herramientas al préstamo.'); }
    $pdo->beginTransaction();
    try {
        $idProfesor = buscarOCrearProfesor($datos['profesor'] ?? '');
        $revisiones = array();
        foreach ($datos['items'] as $item) { $revisiones[] = revisarItem($item); }
        $id = nuevoId('Prestamo', 'Id_prestamo'); $fecha = ahora();
        consultar("INSERT INTO Prestamo (Id_prestamo, DNI_usuario, Id_profesor, Fecha_limite_devolucion, Fecha_hora_prestamo, Estado_prestamo) VALUES (?, ?, ?, ?, ?, 'Activo')", array($id, $usuario['DNI_usuario'], $idProfesor, limiteDe($fecha), $fecha));
        foreach ($revisiones as $r) {
            consultar("INSERT INTO Detalle_prestamo (Id_detalle_prestamo, Id_prestamo, Id_ejemplar, Id_herramienta, Observaciones, Cantidad_devuelta, Estado_devolucion, Fecha_hora_devolucion, Cantidad_prestada) VALUES (?, ?, ?, ?, NULL, 0, 'Pendiente', NULL, ?)", array(nuevoId('Detalle_prestamo', 'Id_detalle_prestamo'), $id, $r['Id_ejemplar'], $r['Id_ejemplar'] ? null : $r['Id_herramienta'], $r['cantidad']));
            retirarItem($usuario, $r, $id);
        }
        $pdo->commit();
        return array('Id_prestamo' => $id);
    } catch (Throwable $error) { $pdo->rollBack(); throw $error; }
}

function agregarAlPrestamo($usuario, $id, $datos) {
    global $pdo;
    $pdo->beginTransaction();
    try {
        buscarPrestamoAbierto($id);
        $r = revisarItem($datos);
        consultar("INSERT INTO Detalle_prestamo (Id_detalle_prestamo, Id_prestamo, Id_ejemplar, Id_herramienta, Observaciones, Cantidad_devuelta, Estado_devolucion, Fecha_hora_devolucion, Cantidad_prestada) VALUES (?, ?, ?, ?, NULL, 0, 'Pendiente', NULL, ?)", array(nuevoId('Detalle_prestamo', 'Id_detalle_prestamo'), $id, $r['Id_ejemplar'], $r['Id_ejemplar'] ? null : $r['Id_herramienta'], $r['cantidad']));
        retirarItem($usuario, $r, $id);
        $pdo->commit();
    } catch (Throwable $error) { $pdo->rollBack(); throw $error; }
}

function registrarDevolucion($usuario, $id, $datos) {
    global $pdo;
    $lineas = $datos['lineas'] ?? array();
    if (!is_array($lineas) || !$lineas) { falla('Indicá qué herramientas vuelven.'); }
    $pdo->beginTransaction();
    try {
        buscarPrestamoAbierto($id);
        $hubo = false;
        foreach ($lineas as $linea) {
            $bien = (int) ($linea['bien'] ?? 0); $rotas = (int) ($linea['rotas'] ?? 0);
            if ($bien === 0 && $rotas === 0) { continue; }
            if ($bien < 0 || $rotas < 0) { falla('Las cantidades no pueden ser negativas.'); }
            $idEjemplar = !empty($linea['Id_ejemplar']) && (int) $linea['Id_ejemplar'] > 0 ? (int) $linea['Id_ejemplar'] : null;
            $idHerramienta = !empty($linea['Id_herramienta']) ? (int) $linea['Id_herramienta'] : 0;
            if (!$idEjemplar && !$idHerramienta && !empty($linea['Id_ejemplar']) && (int) $linea['Id_ejemplar'] < 0) { $idHerramienta = abs((int) $linea['Id_ejemplar']); }
            if ($idEjemplar) {
                $d = fila("SELECT d.*, e.Id_herramienta, e.Modelo, h.Nombre_herramienta, h.Es_individual FROM Detalle_prestamo d JOIN Ejemplar_Individual e ON e.Id_ejemplar = d.Id_ejemplar JOIN Herramientas h ON h.Id_herramienta = e.Id_herramienta WHERE d.Id_prestamo = ? AND d.Id_ejemplar = ? AND d.Estado_devolucion <> 'Rota' AND d.Cantidad_devuelta < d.Cantidad_prestada LIMIT 1 FOR UPDATE", array($id, $idEjemplar));
            } else {
                $d = fila("SELECT d.*, d.Id_herramienta, h.Nombre_herramienta, h.Es_individual FROM Detalle_prestamo d JOIN Herramientas h ON h.Id_herramienta = d.Id_herramienta WHERE d.Id_prestamo = ? AND d.Id_herramienta = ? AND d.Estado_devolucion <> 'Rota' AND d.Cantidad_devuelta < d.Cantidad_prestada LIMIT 1 FOR UPDATE", array($id, $idHerramienta));
            }
            if (!$d) { falla('No hay unidades pendientes para devolver.'); }
            $faltan = (int) $d['Cantidad_prestada'] - (int) $d['Cantidad_devuelta'];
            if ($bien + $rotas > $faltan) { falla('La devolución supera las unidades pendientes.'); }
            $hubo = true;
            if ($bien > 0) {
                consultar('UPDATE Herramientas SET Cantidad_disponible = Cantidad_disponible + ? WHERE Id_herramienta = ?', array($bien, $d['Id_herramienta']));
                if ($idEjemplar) { consultar("UPDATE Ejemplar_Individual SET Estado_actual = 'Disponible' WHERE Id_ejemplar = ?", array($idEjemplar)); }
                registrarMovimiento($usuario, $d['Id_herramienta'], 'Ingreso', $bien, 'Devolución #' . $id);
            }
            if ($rotas > 0) {
                if ($idEjemplar) {
                    consultar("UPDATE Ejemplar_Individual SET Estado_actual = 'En reparacion' WHERE Id_ejemplar = ?", array($idEjemplar));
                } else {
                    consultar('UPDATE Herramientas SET Cantidad_total = Cantidad_total - ? WHERE Id_herramienta = ?', array($rotas, $d['Id_herramienta']));
                }
                consultar("INSERT INTO Detalle_prestamo (Id_detalle_prestamo, Id_prestamo, Id_ejemplar, Id_herramienta, Observaciones, Cantidad_devuelta, Estado_devolucion, Fecha_hora_devolucion, Cantidad_prestada) VALUES (?, ?, ?, ?, 'Devuelta rota', ?, 'Rota', ?, ?)", array(nuevoId('Detalle_prestamo', 'Id_detalle_prestamo'), $id, $idEjemplar, $idEjemplar ? null : $d['Id_herramienta'], $rotas, ahora(), $rotas));
                registrarMovimiento($usuario, $d['Id_herramienta'], 'Ajuste', $rotas, 'Devuelta rota #' . $id);
            }
            $nuevaPrestada = (int) $d['Cantidad_prestada'] - $rotas;
            $nuevaDevuelta = (int) $d['Cantidad_devuelta'] + $bien;
            $estado = 'Pendiente';
            if ($nuevaDevuelta > 0 && $nuevaDevuelta < $nuevaPrestada) { $estado = 'Parcial'; }
            if ($nuevaDevuelta >= $nuevaPrestada) { $estado = 'Completa'; }
            consultar('UPDATE Detalle_prestamo SET Cantidad_prestada = ?, Cantidad_devuelta = ?, Estado_devolucion = ?, Fecha_hora_devolucion = ? WHERE Id_detalle_prestamo = ?', array($nuevaPrestada, $nuevaDevuelta, $estado, $bien > 0 ? ahora() : $d['Fecha_hora_devolucion'], $d['Id_detalle_prestamo']));
        }
        if (!$hubo) { falla('Indicá cuántas herramientas vuelven.'); }
        $pendiente = fila('SELECT COALESCE(SUM(Cantidad_prestada - Cantidad_devuelta), 0) AS n FROM Detalle_prestamo WHERE Id_prestamo = ? AND Estado_devolucion <> \'Rota\'', array($id));
        if ((int) $pendiente['n'] === 0) { consultar("UPDATE Prestamo SET Estado_prestamo = 'Finalizado' WHERE Id_prestamo = ?", array($id)); }
        $pdo->commit();
    } catch (Throwable $error) { $pdo->rollBack(); throw $error; }
}
