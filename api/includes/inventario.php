<?php

const SQL_HERRAMIENTAS = "
    SELECT h.*, u.Nombre_panel AS Ubicacion,
        (SELECT COALESCE(SUM(d.Cantidad_prestada - d.Cantidad_devuelta), 0)
         FROM Detalle_prestamo d
         LEFT JOIN Ejemplar_Individual e ON e.Id_ejemplar = d.Id_ejemplar
         WHERE COALESCE(d.Id_herramienta, e.Id_herramienta) = h.Id_herramienta) AS Sin_devolver,
        (SELECT COUNT(*) FROM Ejemplar_Individual e
         WHERE e.Id_herramienta = h.Id_herramienta AND e.Estado_actual = 'Faltante') AS Faltantes
    FROM Herramientas h
    LEFT JOIN Ubicacion u ON u.Id_ubicacion = h.Id_ubicacion";

function armarHerramienta($herramienta) {
    $herramienta['Consumible'] = (bool) $herramienta['Consumible'];
    $herramienta['Individual'] = (bool) $herramienta['Es_individual'];
    $herramienta['Bajo_stock'] = $herramienta['Cantidad_disponible'] <= $herramienta['Stock_minimo'];
    $herramienta['En_reparacion'] = max(0, $herramienta['Cantidad_total'] - $herramienta['Cantidad_disponible'] - $herramienta['Sin_devolver'] - $herramienta['Faltantes']);
    return $herramienta;
}

function listarHerramientas() {
    $lista = filas(SQL_HERRAMIENTAS . ' ORDER BY h.Nombre_herramienta');
    $resultado = array();
    foreach ($lista as $herramienta) {
        $resultado[] = armarHerramienta($herramienta);
    }
    return $resultado;
}

function buscarHerramienta($id) {
    $herramienta = fila('SELECT * FROM Herramientas WHERE Id_herramienta = ? FOR UPDATE', array($id));
    if ($herramienta === null) {
        falla('No se encontró la herramienta.', 404);
    }
    return $herramienta;
}

function registrarMovimiento($usuario, $idHerramienta, $tipo, $cantidad, $motivo) {
    consultar('INSERT INTO Movimiento_stock (Id_movimiento, Id_herramienta, DNI_usuario, Fecha_hora, Motivo, Tipo_movimiento, Cantidad) VALUES (?, ?, ?, ?, ?, ?, ?)', array(nuevoId('Movimiento_stock', 'Id_movimiento'), $idHerramienta, $usuario['DNI_usuario'], ahora(), $motivo, $tipo, $cantidad));
}

function crearEjemplares($herramienta, $cantidad, $datos = array()) {
    if (!esIndividual($herramienta)) {
        return;
    }
    for ($i = 0; $i < $cantidad; $i++) {
        $marca = isset($datos['Marca']) ? trim($datos['Marca']) : '';
        $modelo = isset($datos['Modelo']) ? trim($datos['Modelo']) : '';
        if ($marca === '') { $marca = null; }
        if ($modelo === '') { $modelo = $herramienta['Nombre_herramienta'] . ' #' . (int) fila('SELECT COUNT(*) AS n FROM Ejemplar_Individual WHERE Id_herramienta = ?', array($herramienta['Id_herramienta']))['n'] + 1; }
        consultar("INSERT INTO Ejemplar_Individual (Id_ejemplar, Id_herramienta, Modelo, Estado_actual, Marca) VALUES (?, ?, ?, 'Disponible', ?)", array(nuevoId('Ejemplar_Individual', 'Id_ejemplar'), $herramienta['Id_herramienta'], $modelo, $marca));
    }
}

function crearHerramienta($usuario, $datos) {
    global $pdo;
    $nombre = trim($datos['Nombre_herramienta'] ?? '');
    $categoria = trim($datos['Categoria'] ?? '');
    $cantidad = $datos['Cantidad'] ?? null;
    $idUbicacion = (int) ($datos['Id_ubicacion'] ?? 0);
    $individual = !empty($datos['Es_individual']) ? 1 : 0;
    if ($nombre === '' || $categoria === '') { falla('Completá nombre y categoría.'); }
    if (!esCantidad($cantidad)) { falla('Ingresá una cantidad válida.'); }
    if (!fila('SELECT Id_ubicacion FROM Ubicacion WHERE Id_ubicacion = ?', array($idUbicacion))) { falla('Elegí una ubicación.'); }
    if ($individual && ($cantidad !== 1 || empty($datos['Marca']) || empty($datos['Modelo']))) { falla('Cada equipo necesita marca y modelo. Cargalos de a uno.'); }
    $pdo->beginTransaction();
    try {
        $id = nuevoId('Herramientas', 'Id_herramienta');
        $consumible = minusculas($categoria) === 'consumibles' ? 1 : 0;
        consultar('INSERT INTO Herramientas (Id_herramienta, Id_ubicacion, Categoria, Consumible, Nombre_herramienta, Cantidad_disponible, Cantidad_total, Stock_minimo, Es_individual) VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?)', array($id, $idUbicacion, $categoria, $consumible, $nombre, $cantidad, $cantidad, $individual));
        $herramienta = buscarHerramienta($id);
        crearEjemplares($herramienta, $individual ? 1 : 0, $datos);
        registrarMovimiento($usuario, $id, 'Ingreso', $cantidad, 'Alta de herramienta');
        $pdo->commit();
        return array('Id_herramienta' => $id);
    } catch (Throwable $error) {
        $pdo->rollBack();
        throw $error;
    }
}

function editarHerramienta($id, $datos) {
    $herramienta = buscarHerramienta($id);
    $nombre = trim($datos['Nombre_herramienta'] ?? $herramienta['Nombre_herramienta']);
    $categoria = trim($datos['Categoria'] ?? $herramienta['Categoria']);
    $ubicacion = (int) ($datos['Id_ubicacion'] ?? $herramienta['Id_ubicacion']);
    $minimo = (int) ($datos['Stock_minimo'] ?? $herramienta['Stock_minimo']);
    if ($nombre === '' || $categoria === '' || $minimo < 0) { falla('Revisá los datos ingresados.'); }
    if (!fila('SELECT Id_ubicacion FROM Ubicacion WHERE Id_ubicacion = ?', array($ubicacion))) { falla('Elegí una ubicación válida.'); }
    if (isset($datos['Es_individual']) && (int) $herramienta['Es_individual'] !== (int) !empty($datos['Es_individual'])) { falla('No se puede cambiar el tipo de inventario.'); }
    $consumible = minusculas($categoria) === 'consumibles' ? 1 : 0;
    consultar('UPDATE Herramientas SET Nombre_herramienta = ?, Categoria = ?, Consumible = ?, Id_ubicacion = ?, Stock_minimo = ? WHERE Id_herramienta = ?', array($nombre, $categoria, $consumible, $ubicacion, $minimo, $id));
}

function reponerHerramienta($usuario, $id, $datos) {
    global $pdo;
    $cantidad = $datos['Cantidad'] ?? null;
    if (!esCantidad($cantidad)) { falla('Ingresá una cantidad válida.'); }
    $pdo->beginTransaction();
    try {
        $herramienta = buscarHerramienta($id);
        if (esIndividual($herramienta) && ($cantidad !== 1 || empty($datos['Marca']) || empty($datos['Modelo']))) { falla('Reponé los equipos de a uno con marca y modelo.'); }
        consultar('UPDATE Herramientas SET Cantidad_disponible = Cantidad_disponible + ?, Cantidad_total = Cantidad_total + ? WHERE Id_herramienta = ?', array($cantidad, $cantidad, $id));
        if (esIndividual($herramienta)) {
            crearEjemplares($herramienta, 1, $datos);
        }
        registrarMovimiento($usuario, $id, 'Ingreso', $cantidad, 'Reposición');
        $pdo->commit();
    } catch (Throwable $error) { $pdo->rollBack(); throw $error; }
}

function sacarDeDisponibles($usuario, $id, $datos, $estadoNuevo, $baja) {
    global $pdo;
    $cantidad = $datos['Cantidad'] ?? null;
    if (!esCantidad($cantidad)) { falla('Ingresá una cantidad válida.'); }
    $pdo->beginTransaction();
    try {
        $herramienta = buscarHerramienta($id);
        if ($cantidad > $herramienta['Cantidad_disponible']) { falla('No hay suficiente stock disponible.'); }
        if (esIndividual($herramienta)) {
            $equipos = filas("SELECT Id_ejemplar FROM Ejemplar_Individual WHERE Id_herramienta = ? AND Estado_actual = 'Disponible' ORDER BY Id_ejemplar LIMIT $cantidad FOR UPDATE", array($id));
            if (count($equipos) !== $cantidad) { falla('No hay suficientes equipos disponibles.'); }
            foreach ($equipos as $equipo) { consultar('UPDATE Ejemplar_Individual SET Estado_actual = ? WHERE Id_ejemplar = ?', array($estadoNuevo, $equipo['Id_ejemplar'])); }
        }
        $bajaTotal = $baja ? $cantidad : 0;
        consultar('UPDATE Herramientas SET Cantidad_disponible = Cantidad_disponible - ?, Cantidad_total = Cantidad_total - ? WHERE Id_herramienta = ?', array($cantidad, $bajaTotal, $id));
        registrarMovimiento($usuario, $id, $baja ? 'Egreso' : 'Ajuste', $cantidad, $baja ? 'Baja' : 'Enviada a reparación');
        $pdo->commit();
    } catch (Throwable $error) { $pdo->rollBack(); throw $error; }
}

function devolverDeReparacion($usuario, $id, $datos) {
    global $pdo;
    $cantidad = $datos['Cantidad'] ?? null;
    if (!esCantidad($cantidad)) { falla('Ingresá una cantidad válida.'); }
    $pdo->beginTransaction();
    try {
        $herramienta = buscarHerramienta($id);
        if (esIndividual($herramienta)) {
            $equipos = filas("SELECT Id_ejemplar FROM Ejemplar_Individual WHERE Id_herramienta = ? AND Estado_actual = 'En reparacion' LIMIT $cantidad FOR UPDATE", array($id));
            if (count($equipos) !== $cantidad) { falla('No hay tantos equipos en reparación.'); }
            foreach ($equipos as $equipo) { consultar("UPDATE Ejemplar_Individual SET Estado_actual = 'Disponible' WHERE Id_ejemplar = ?", array($equipo['Id_ejemplar'])); }
        }
        consultar('UPDATE Herramientas SET Cantidad_disponible = Cantidad_disponible + ? WHERE Id_herramienta = ?', array($cantidad, $id));
        registrarMovimiento($usuario, $id, 'Ingreso', $cantidad, 'Regreso de reparación');
        $pdo->commit();
    } catch (Throwable $error) { $pdo->rollBack(); throw $error; }
}

function eliminarHerramienta($id) {
    global $pdo;
    $pdo->beginTransaction();
    try {
        buscarHerramienta($id);
        $usada = fila('SELECT Id_detalle_prestamo FROM Detalle_prestamo WHERE Id_herramienta = ? OR Id_ejemplar IN (SELECT Id_ejemplar FROM Ejemplar_Individual WHERE Id_herramienta = ?) LIMIT 1', array($id, $id));
        if ($usada) { falla('No se puede eliminar: tiene historial de préstamos.'); }
        consultar('DELETE FROM Movimiento_stock WHERE Id_herramienta = ?', array($id));
        consultar('DELETE FROM Ejemplar_Individual WHERE Id_herramienta = ?', array($id));
        consultar('DELETE FROM Herramientas WHERE Id_herramienta = ?', array($id));
        $pdo->commit();
    } catch (Throwable $error) { $pdo->rollBack(); throw $error; }
}

function listarEjemplares() {
    $equipos = filas("SELECT e.Id_ejemplar, e.Id_herramienta, e.Modelo, e.Estado_actual, e.Marca, h.Nombre_herramienta, h.Categoria, h.Es_individual AS Individual, COALESCE(e.Modelo, h.Nombre_herramienta) AS Nombre, IF(e.Estado_actual = 'Disponible', 1, 0) AS Prestable FROM Ejemplar_Individual e JOIN Herramientas h ON h.Id_herramienta = e.Id_herramienta WHERE h.Es_individual = 1 ORDER BY h.Nombre_herramienta, e.Id_ejemplar");
    $comunes = filas("SELECT -Id_herramienta AS Id_ejemplar, Id_herramienta, NULL AS Modelo, NULL AS Marca, 'Stock' AS Estado_actual, Nombre_herramienta, Categoria, 0 AS Individual, Nombre_herramienta AS Nombre, Cantidad_disponible AS Prestable FROM Herramientas WHERE Es_individual = 0 AND Cantidad_disponible > 0 ORDER BY Nombre_herramienta");
    return array_merge($equipos, $comunes);
}

function cambiarEstadoEjemplar($usuario, $id, $datos) {
    global $config, $pdo;
    $nuevoEstado = $datos['Estado_actual'] ?? '';
    if (!in_array($nuevoEstado, $config['estados_ejemplar'], true) || $nuevoEstado === 'Prestada') { falla('Estado no válido.'); }
    $pdo->beginTransaction();
    try {
        $ejemplar = fila('SELECT * FROM Ejemplar_Individual WHERE Id_ejemplar = ? FOR UPDATE', array($id));
        if (!$ejemplar) { falla('No se encontró el equipo.', 404); }
        if ($ejemplar['Estado_actual'] === 'Prestada') { falla('Está prestado.'); }
        $herramienta = buscarHerramienta($ejemplar['Id_herramienta']);
        if ($ejemplar['Estado_actual'] !== $nuevoEstado) {
            $disponible = ($nuevoEstado === 'Disponible' ? 1 : 0) - ($ejemplar['Estado_actual'] === 'Disponible' ? 1 : 0);
            $total = ($ejemplar['Estado_actual'] === 'Dada de baja' ? 1 : 0) - ($nuevoEstado === 'Dada de baja' ? 1 : 0);
            consultar('UPDATE Ejemplar_Individual SET Estado_actual = ? WHERE Id_ejemplar = ?', array($nuevoEstado, $id));
            consultar('UPDATE Herramientas SET Cantidad_disponible = Cantidad_disponible + ?, Cantidad_total = Cantidad_total + ? WHERE Id_herramienta = ?', array($disponible, $total, $herramienta['Id_herramienta']));
            registrarMovimiento($usuario, $herramienta['Id_herramienta'], 'Ajuste', 1, $ejemplar['Modelo'] . ': ' . $ejemplar['Estado_actual'] . ' a ' . $nuevoEstado);
        }
        $pdo->commit();
    } catch (Throwable $error) { $pdo->rollBack(); throw $error; }
}
