<?php
// Herramientas y equipos individuales.

const SQL_HERRAMIENTAS = "
    SELECT h.*, u.Nombre_panel AS Ubicacion,
        (SELECT COALESCE(SUM(d.Cantidad_prestada - d.Cantidad_devuelta), 0)
           FROM Detalle_prestamo d JOIN Ejemplar_Individual e ON e.Id_ejemplar = d.Id_ejemplar
          WHERE e.Id_herramienta = h.Id_herramienta) AS Sin_devolver,
        (SELECT COUNT(*) FROM Ejemplar_Individual e
          WHERE e.Id_herramienta = h.Id_herramienta AND e.Estado_actual = 'Faltante') AS Faltantes
    FROM Herramientas h
    LEFT JOIN Ubicacion u ON u.Id_ubicacion = h.Id_ubicacion";

function armarHerramienta($herramienta) {
    $herramienta['Consumible'] = (bool) $herramienta['Consumible'];
    $herramienta['Individual'] = esIndividual($herramienta['Categoria']);
    $herramienta['Bajo_stock'] = $herramienta['Cantidad_disponible'] <= $herramienta['Stock_minimo'];

    // Lo que no está disponible, prestado o faltante está en reparación.
    $herramienta['En_reparacion'] = max(
        0,
        $herramienta['Cantidad_total'] - $herramienta['Cantidad_disponible'] - $herramienta['Sin_devolver'] - $herramienta['Faltantes']
    );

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
    consultar(
        'INSERT INTO Movimiento_stock (Id_movimiento, Id_herramienta, DNI_usuario, Fecha_hora, Motivo, Tipo_movimiento, Cantidad)
         VALUES (?, ?, ?, ?, ?, ?, ?)',
        array(nuevoId('Movimiento_stock', 'Id_movimiento'), $idHerramienta, $usuario['DNI_usuario'], ahora(), $motivo, $tipo, $cantidad)
    );
}

function crearEjemplares($herramienta, $cantidad) {
    if (!esIndividual($herramienta['Categoria'])) {
        $yaExiste = fila('SELECT Id_ejemplar FROM Ejemplar_Individual WHERE Id_herramienta = ?', array($herramienta['Id_herramienta']));

        if ($yaExiste) {
            return;
        }

        $cantidad = 1;
        $nombres = array(null);
    } else {
        $resultado = fila('SELECT COUNT(*) AS n FROM Ejemplar_Individual WHERE Id_herramienta = ?', array($herramienta['Id_herramienta']));
        $existentes = (int) $resultado['n'];
        $nombres = array();

        for ($i = 1; $i <= $cantidad; $i++) {
            $nombres[] = $herramienta['Nombre_herramienta'] . ' #' . ($existentes + $i);
        }
    }

    foreach ($nombres as $nombre) {
        consultar(
            "INSERT INTO Ejemplar_Individual (Id_ejemplar, Id_herramienta, Modelo, Estado_actual, Marca) VALUES (?, ?, ?, 'Disponible', NULL)",
            array(nuevoId('Ejemplar_Individual', 'Id_ejemplar'), $herramienta['Id_herramienta'], $nombre)
        );
    }
}

function crearHerramienta($usuario, $datos) {
    global $pdo;

    $nombre = '';
    $categoria = '';
    $cantidad = null;
    $idUbicacion = null;

    if (isset($datos['Nombre_herramienta'])) {
        $nombre = trim($datos['Nombre_herramienta']);
    }
    if (isset($datos['Categoria'])) {
        $categoria = trim($datos['Categoria']);
    }
    if (isset($datos['Cantidad'])) {
        $cantidad = $datos['Cantidad'];
    }
    if (isset($datos['Id_ubicacion'])) {
        $idUbicacion = $datos['Id_ubicacion'];
    }

    if ($nombre === '') { falla('Falta el nombre de la herramienta.'); }
    if ($categoria === '') { falla('Elegí o escribí una categoría.'); }
    if (!esCantidad($cantidad)) { falla('Ingresá una cantidad válida.'); }
    if (!fila('SELECT Id_ubicacion FROM Ubicacion WHERE Id_ubicacion = ?', array($idUbicacion))) { falla('Elegí una ubicación.'); }

    $pdo->beginTransaction();
    try {
        $id = nuevoId('Herramientas', 'Id_herramienta');
        $consumible = 0;
        if (minusculas($categoria) === 'consumibles') { $consumible = 1; }

        consultar(
            'INSERT INTO Herramientas (Id_herramienta, Id_ubicacion, Categoria, Consumible, Nombre_herramienta, Cantidad_disponible, Cantidad_total, Stock_minimo)
             VALUES (?, ?, ?, ?, ?, ?, ?, 1)',
            array($id, $idUbicacion, $categoria, $consumible, $nombre, $cantidad, $cantidad)
        );

        crearEjemplares(buscarHerramienta($id), $cantidad);
        registrarMovimiento($usuario, $id, 'Ingreso', $cantidad, 'Herramienta agregada');
        $pdo->commit();

        return array('Id_herramienta' => $id);
    } catch (Throwable $error) {
        $pdo->rollBack();
        throw $error;
    }
}

function reponerHerramienta($usuario, $id, $datos) {
    global $pdo;

    $cantidad = null;
    if (isset($datos['Cantidad'])) {
        $cantidad = $datos['Cantidad'];
    }
    if (!esCantidad($cantidad)) { falla('Ingresá una cantidad válida.'); }

    $pdo->beginTransaction();
    try {
        $herramienta = buscarHerramienta($id);
        consultar(
            'UPDATE Herramientas SET Cantidad_disponible = Cantidad_disponible + ?, Cantidad_total = Cantidad_total + ? WHERE Id_herramienta = ?',
            array($cantidad, $cantidad, $id)
        );

        if (esIndividual($herramienta['Categoria'])) {
            crearEjemplares($herramienta, $cantidad);
        }

        registrarMovimiento($usuario, $id, 'Ingreso', $cantidad, 'Reposición');
        $pdo->commit();
    } catch (Throwable $error) {
        $pdo->rollBack();
        throw $error;
    }
}

function sacarDeDisponibles($usuario, $id, $datos, $estadoNuevo, $baja) {
    global $pdo;

    $cantidad = null;
    if (isset($datos['Cantidad'])) {
        $cantidad = $datos['Cantidad'];
    }
    if (!esCantidad($cantidad)) { falla('Ingresá una cantidad válida.'); }

    $pdo->beginTransaction();
    try {
        $herramienta = buscarHerramienta($id);

        if ($cantidad > $herramienta['Cantidad_disponible']) {
            falla('Solo hay ' . $herramienta['Cantidad_disponible'] . ' disponibles.');
        }

        if (esIndividual($herramienta['Categoria'])) {
            $equipos = filas(
                "SELECT Id_ejemplar FROM Ejemplar_Individual WHERE Id_herramienta = ? AND Estado_actual = 'Disponible' ORDER BY Id_ejemplar LIMIT $cantidad",
                array($id)
            );

            foreach ($equipos as $equipo) {
                consultar('UPDATE Ejemplar_Individual SET Estado_actual = ? WHERE Id_ejemplar = ?', array($estadoNuevo, $equipo['Id_ejemplar']));
            }
        }

        $cantidadBaja = 0;
        if ($baja) { $cantidadBaja = $cantidad; }

        consultar(
            'UPDATE Herramientas SET Cantidad_disponible = Cantidad_disponible - ?, Cantidad_total = Cantidad_total - ? WHERE Id_herramienta = ?',
            array($cantidad, $cantidadBaja, $id)
        );

        if ($baja) {
            registrarMovimiento($usuario, $id, 'Egreso', $cantidad, 'Baja');
        } else {
            registrarMovimiento($usuario, $id, 'Ajuste', $cantidad, 'Enviada a reparación');
        }

        $pdo->commit();
    } catch (Throwable $error) {
        $pdo->rollBack();
        throw $error;
    }
}

function eliminarHerramienta($id) {
    global $pdo;

    $pdo->beginTransaction();
    try {
        buscarHerramienta($id);

        $prestada = fila(
            'SELECT d.Id_detalle_prestamo FROM Detalle_prestamo d JOIN Ejemplar_Individual e ON e.Id_ejemplar = d.Id_ejemplar WHERE e.Id_herramienta = ? LIMIT 1',
            array($id)
        );

        if ($prestada) {
            falla('No se puede eliminar: tiene préstamos en el historial. Podés darla de baja.');
        }

        consultar('DELETE FROM Movimiento_stock WHERE Id_herramienta = ?', array($id));
        consultar('DELETE FROM Ejemplar_Individual WHERE Id_herramienta = ?', array($id));
        consultar('DELETE FROM Herramientas WHERE Id_herramienta = ?', array($id));
        $pdo->commit();
    } catch (Throwable $error) {
        $pdo->rollBack();
        throw $error;
    }
}

// Equipos individuales.
function listarEjemplares() {
    $lista = filas("
        SELECT e.*, h.Nombre_herramienta, h.Categoria, h.Cantidad_disponible,
               COALESCE(e.Modelo, h.Nombre_herramienta) AS Nombre
        FROM Ejemplar_Individual e
        JOIN Herramientas h ON h.Id_herramienta = e.Id_herramienta
        ORDER BY h.Nombre_herramienta, e.Id_ejemplar");

    foreach ($lista as &$ejemplar) {
        $ejemplar['Individual'] = esIndividual($ejemplar['Categoria']);

        if ($ejemplar['Individual']) {
            if ($ejemplar['Estado_actual'] === 'Disponible') {
                $ejemplar['Prestable'] = 1;
            } else {
                $ejemplar['Prestable'] = 0;
            }
        } else {
            $ejemplar['Prestable'] = (int) $ejemplar['Cantidad_disponible'];
        }
    }
    unset($ejemplar);

    return $lista;
}

function cambiarEstadoEjemplar($usuario, $id, $datos) {
    global $config, $pdo;

    $nuevoEstado = '';
    if (isset($datos['Estado_actual'])) {
        $nuevoEstado = $datos['Estado_actual'];
    }

    if (!in_array($nuevoEstado, $config['estados_ejemplar'], true) || $nuevoEstado === 'Prestada') {
        falla('Estado no válido.');
    }

    $pdo->beginTransaction();
    try {
        $ejemplar = fila('SELECT * FROM Ejemplar_Individual WHERE Id_ejemplar = ? FOR UPDATE', array($id));

        if ($ejemplar === null) { falla('No se encontró el equipo.', 404); }
        if ($ejemplar['Estado_actual'] === 'Prestada') { falla('Está prestado: cambia de estado al devolverlo.'); }

        if ($ejemplar['Estado_actual'] === $nuevoEstado) {
            $pdo->commit();
            return;
        }

        $herramienta = buscarHerramienta($ejemplar['Id_herramienta']);
        $cambioDisponible = 0;
        $cambioTotal = 0;

        if ($nuevoEstado === 'Disponible') { $cambioDisponible++; }
        if ($ejemplar['Estado_actual'] === 'Disponible') { $cambioDisponible--; }
        if ($ejemplar['Estado_actual'] === 'Dada de baja') { $cambioTotal++; }
        if ($nuevoEstado === 'Dada de baja') { $cambioTotal--; }

        consultar('UPDATE Ejemplar_Individual SET Estado_actual = ? WHERE Id_ejemplar = ?', array($nuevoEstado, $id));
        consultar(
            'UPDATE Herramientas SET Cantidad_disponible = Cantidad_disponible + ?, Cantidad_total = Cantidad_total + ? WHERE Id_herramienta = ?',
            array($cambioDisponible, $cambioTotal, $herramienta['Id_herramienta'])
        );

        $nombre = $ejemplar['Modelo'];
        if ($nombre === null || $nombre === '') { $nombre = $herramienta['Nombre_herramienta']; }

        $motivo = $nombre . ': ' . $ejemplar['Estado_actual'] . ' a ' . $nuevoEstado;
        registrarMovimiento($usuario, $herramienta['Id_herramienta'], 'Ajuste', 1, $motivo);
        $pdo->commit();
    } catch (Throwable $error) {
        $pdo->rollBack();
        throw $error;
    }
}
