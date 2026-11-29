<?php
// Préstamos y devoluciones.

const SQL_PRESTAMOS = "
    SELECT p.*, CONCAT(pr.Apellido, ', ', pr.Nombre) AS Profesor,
           IF(p.DNI_usuario = ?, 'Administración', CONCAT(u.Nombre, ' ', u.Apellido)) AS Usuario
    FROM Prestamo p
    JOIN Profesor pr ON pr.Id_profesor = p.Id_profesor
    JOIN Usuario u ON u.DNI_usuario = p.DNI_usuario";

function armarPrestamos($prestamos, $conHistoria = false) {
    if (count($prestamos) === 0) {
        return array();
    }

    $ids = array_column($prestamos, 'Id_prestamo');
    $marcas = implode(',', array_fill(0, count($ids), '?'));

    $detalles = filas("
        SELECT d.*, e.Id_herramienta, h.Nombre_herramienta, COALESCE(e.Modelo, h.Nombre_herramienta) AS Nombre
        FROM Detalle_prestamo d
        JOIN Ejemplar_Individual e ON e.Id_ejemplar = d.Id_ejemplar
        JOIN Herramientas h ON h.Id_herramienta = e.Id_herramienta
        WHERE d.Id_prestamo IN ($marcas)
        ORDER BY d.Id_detalle_prestamo", $ids);

    $detallesPorPrestamo = array();
    foreach ($detalles as $detalle) {
        $idPrestamo = $detalle['Id_prestamo'];
        if (!isset($detallesPorPrestamo[$idPrestamo])) {
            $detallesPorPrestamo[$idPrestamo] = array();
        }
        $detallesPorPrestamo[$idPrestamo][] = $detalle;
    }

    $fechaActual = new DateTime();

    foreach ($prestamos as &$prestamo) {
        $idPrestamo = $prestamo['Id_prestamo'];
        $detalle = array();
        if (isset($detallesPorPrestamo[$idPrestamo])) {
            $detalle = $detallesPorPrestamo[$idPrestamo];
        }

        $items = array();

        foreach ($detalle as $filaDetalle) {
            $idEjemplar = $filaDetalle['Id_ejemplar'];

            if (!isset($items[$idEjemplar])) {
                $items[$idEjemplar] = array(
                    'Id_ejemplar' => $filaDetalle['Id_ejemplar'],
                    'Id_herramienta' => $filaDetalle['Id_herramienta'],
                    'Nombre' => $filaDetalle['Nombre'],
                    'pedidas' => 0,
                    'devueltas' => 0,
                    'rotas' => 0,
                    'pendientes' => 0
                );
            }

            $items[$idEjemplar]['pedidas'] += $filaDetalle['Cantidad_prestada'];

            if ($filaDetalle['Estado_devolucion'] === 'Rota') {
                $items[$idEjemplar]['rotas'] += $filaDetalle['Cantidad_devuelta'];
            } else {
                $items[$idEjemplar]['devueltas'] += $filaDetalle['Cantidad_devuelta'];
            }
        }

        foreach ($items as &$item) {
            $item['pendientes'] = $item['pedidas'] - $item['devueltas'] - $item['rotas'];
        }
        unset($item);

        $totalRotas = 0;
        foreach ($items as $item) {
            $totalRotas += $item['rotas'];
        }

        if ($prestamo['Estado_prestamo'] === 'Finalizado') {
            if ($totalRotas > 0) {
                $estado = 'Finalizado con roturas';
            } else {
                $estado = 'Finalizado';
            }
        } else {
            $fechaLimite = new DateTime($prestamo['Fecha_limite_devolucion']);
            if ($fechaLimite < $fechaActual) {
                $estado = 'Vencido';
            } else {
                $estado = 'Activo';
            }
        }

        $prestamo['turno'] = turnoDe($prestamo['Fecha_hora_prestamo']);
        $prestamo['estado'] = $estado;
        $prestamo['Fecha_hora_prestamo'] = fechaIso($prestamo['Fecha_hora_prestamo']);
        $prestamo['Fecha_limite_devolucion'] = fechaIso($prestamo['Fecha_limite_devolucion']);
        $prestamo['items'] = array_values($items);

        $detalleFinal = array();
        foreach ($detalle as $filaDetalle) {
            $filaDetalle['Fecha_hora_devolucion'] = fechaIso($filaDetalle['Fecha_hora_devolucion']);
            $detalleFinal[] = $filaDetalle;
        }
        $prestamo['detalle'] = $detalleFinal;
    }
    unset($prestamo);

    if ($conHistoria) {
        global $config;

        foreach ($prestamos as &$prestamo) {
            $prestamo['historia'] = filas("
                SELECT m.Fecha_hora, m.Tipo_movimiento, m.Cantidad, m.Motivo, h.Nombre_herramienta,
                       IF(m.DNI_usuario = ?, 'Administración', CONCAT(u.Nombre, ' ', u.Apellido)) AS Usuario
                FROM Movimiento_stock m
                JOIN Herramientas h ON h.Id_herramienta = m.Id_herramienta
                LEFT JOIN Usuario u ON u.DNI_usuario = m.DNI_usuario
                WHERE m.Motivo LIKE ?
                ORDER BY m.Fecha_hora, m.Id_movimiento",
                array($config['dni_admin'], '%#' . $prestamo['Id_prestamo'])
            );

            foreach ($prestamo['historia'] as &$movimiento) {
                $movimiento['Fecha_hora'] = fechaIso($movimiento['Fecha_hora']);
            }
            unset($movimiento);
        }
        unset($prestamo);
    }

    return $prestamos;
}

function listarPrestamos($filtros) {
    global $config;

    $condiciones = array();
    $parametros = array($config['dni_admin']);

    if (!empty($filtros['abiertos'])) {
        $condiciones[] = "p.Estado_prestamo = 'Activo'";
    }
    if (!empty($filtros['profesor'])) {
        $condiciones[] = 'p.Id_profesor = ?';
        $parametros[] = (int) $filtros['profesor'];
    }
    if (!empty($filtros['desde'])) {
        $condiciones[] = 'p.Fecha_hora_prestamo >= ?';
        $parametros[] = $filtros['desde'] . ' 00:00:00';
    }
    if (!empty($filtros['hasta'])) {
        $condiciones[] = 'p.Fecha_hora_prestamo <= ?';
        $parametros[] = $filtros['hasta'] . ' 23:59:59';
    }

    $where = '';
    if (count($condiciones) > 0) {
        $where = ' WHERE ' . implode(' AND ', $condiciones);
    }

    $sql = SQL_PRESTAMOS . $where . ' ORDER BY p.Id_prestamo DESC';
    $lista = armarPrestamos(filas($sql, $parametros));
    $listaFiltrada = array();

    // Algunos filtros usan datos que se calculan después de consultar la base.
    foreach ($lista as $prestamo) {
        if (!empty($filtros['estado']) && $prestamo['estado'] !== $filtros['estado']) {
            continue;
        }
        if (!empty($filtros['turno']) && $prestamo['turno'] !== $filtros['turno']) {
            continue;
        }

        if (!empty($filtros['texto'])) {
            $nombres = array_column($prestamo['items'], 'Nombre');
            $datosBusqueda = array(
                $prestamo['Profesor'],
                '#' . $prestamo['Id_prestamo'],
                $prestamo['Usuario']
            );
            $datosBusqueda = array_merge($datosBusqueda, $nombres);
            $contenido = minusculas(implode(' ', $datosBusqueda));

            if (strpos($contenido, minusculas($filtros['texto'])) === false) {
                continue;
            }
        }

        $listaFiltrada[] = $prestamo;
    }

    return paginar($listaFiltrada, $filtros);
}

function paginar($lista, $filtros) {
    $limite = 50;
    if (isset($filtros['limite'])) {
        $limite = (int) $filtros['limite'];
    }

    if ($limite < 1) {
        $limite = 50;
    }

    if (!empty($filtros['todos'])) {
        $filasPagina = $lista;
    } else {
        $filasPagina = array_slice($lista, 0, $limite);
    }

    return array('filas' => $filasPagina, 'total' => count($lista));
}

function obtenerPrestamo($id) {
    global $config;

    $sql = SQL_PRESTAMOS . ' WHERE p.Id_prestamo = ?';
    $prestamos = filas($sql, array($config['dni_admin'], $id));
    $prestamos = armarPrestamos($prestamos, true);

    if (count($prestamos) === 0) {
        falla('No se encontró el préstamo.', 404);
    }

    return $prestamos[0];
}

function buscarPrestamoAbierto($id) {
    $prestamo = fila('SELECT * FROM Prestamo WHERE Id_prestamo = ? FOR UPDATE', array($id));

    if ($prestamo === null) {
        falla('No se encontró el préstamo.', 404);
    }
    if ($prestamo['Estado_prestamo'] !== 'Activo') { falla('Este préstamo ya está finalizado.'); }

    return $prestamo;
}

function revisarEjemplar($idEjemplar, $cantidad) {
    if (!esCantidad($cantidad)) {
        falla('Ingresá cantidades válidas.');
    }

    $ejemplar = fila('SELECT * FROM Ejemplar_Individual WHERE Id_ejemplar = ? FOR UPDATE', array($idEjemplar));
    if ($ejemplar === null) {
        falla('Una de las herramientas ya no existe.');
    }

    $herramienta = buscarHerramienta($ejemplar['Id_herramienta']);
    $nombre = $ejemplar['Modelo'];
    if ($nombre === null || $nombre === '') {
        $nombre = $herramienta['Nombre_herramienta'];
    }

    if (esIndividual($herramienta['Categoria'])) {
        if ($cantidad !== 1) {
            falla($nombre . ' se presta de a una unidad.');
        }
        if ($ejemplar['Estado_actual'] !== 'Disponible') {
            falla($nombre . ' no está disponible.');
        }
    } else {
        if ($cantidad > $herramienta['Cantidad_disponible']) {
            falla('Solo hay ' . $herramienta['Cantidad_disponible'] . ' disponibles de ' . $herramienta['Nombre_herramienta'] . '.');
        }
    }

    return array('ejemplar' => $ejemplar, 'herramienta' => $herramienta);
}

function retirarDelStock($usuario, $revision, $cantidad, $motivo) {
    $ejemplar = $revision['ejemplar'];
    $herramienta = $revision['herramienta'];

    consultar(
        'UPDATE Herramientas SET Cantidad_disponible = Cantidad_disponible - ? WHERE Id_herramienta = ?',
        array($cantidad, $herramienta['Id_herramienta'])
    );

    if (esIndividual($herramienta['Categoria'])) {
        consultar("UPDATE Ejemplar_Individual SET Estado_actual = 'Prestada' WHERE Id_ejemplar = ?", array($ejemplar['Id_ejemplar']));
    }

    registrarMovimiento($usuario, $herramienta['Id_herramienta'], 'Egreso', $cantidad, $motivo);
}

function agruparItems($items) {
    if (!is_array($items) || count($items) === 0) {
        falla('Agregá al menos una herramienta.');
    }

    $pedidas = array();

    foreach ($items as $item) {
        $idEjemplar = 0;
        $cantidad = 0;

        if (isset($item['Id_ejemplar'])) {
            $idEjemplar = (int) $item['Id_ejemplar'];
        }
        if (isset($item['cantidad'])) {
            $cantidad = $item['cantidad'];
        }

        if (!isset($pedidas[$idEjemplar])) {
            $pedidas[$idEjemplar] = 0;
        }
        $pedidas[$idEjemplar] += $cantidad;
    }

    return $pedidas;
}

function buscarOCrearProfesor($texto) {
    if (vacio($texto)) {
        falla('Completá el profesor responsable.');
    }

    $partes = explode(',', $texto, 2);
    if (count($partes) < 2) {
        falla('Escribí el profesor como "Apellido, Nombre".');
    }

    $apellido = trim($partes[0]);
    $nombre = trim($partes[1]);

    if ($apellido === '' || $nombre === '') {
        falla('Escribí el profesor como "Apellido, Nombre".');
    }

    $profesor = fila(
        'SELECT Id_profesor FROM Profesor WHERE Apellido = ? AND Nombre = ?',
        array($apellido, $nombre)
    );

    if ($profesor !== null) {
        return (int) $profesor['Id_profesor'];
    }

    $id = nuevoId('Profesor', 'Id_profesor');
    consultar(
        'INSERT INTO Profesor (Id_profesor, Apellido, Nombre) VALUES (?, ?, ?)',
        array($id, $apellido, $nombre)
    );

    return $id;
}

function crearPrestamo($usuario, $datos) {
    global $pdo;

    $items = null;
    if (isset($datos['items'])) {
        $items = $datos['items'];
    }
    $pedidas = agruparItems($items);

    $textoProfesor = '';
    if (isset($datos['profesor'])) {
        $textoProfesor = $datos['profesor'];
    }

    $pdo->beginTransaction();
    try {
        $idProfesor = buscarOCrearProfesor($textoProfesor);
        $revisiones = array();

        foreach ($pedidas as $idEjemplar => $cantidad) {
            $revisiones[$idEjemplar] = revisarEjemplar($idEjemplar, $cantidad);
        }

        $idPrestamo = nuevoId('Prestamo', 'Id_prestamo');
        $retiro = ahora();

        consultar(
            "INSERT INTO Prestamo (Id_prestamo, DNI_usuario, Id_profesor, Fecha_limite_devolucion, Fecha_hora_prestamo, Estado_prestamo) VALUES (?, ?, ?, ?, ?, 'Activo')",
            array($idPrestamo, $usuario['DNI_usuario'], $idProfesor, limiteDe($retiro), $retiro)
        );

        foreach ($pedidas as $idEjemplar => $cantidad) {
            consultar(
                "INSERT INTO Detalle_prestamo (Id_detalle_prestamo, Id_prestamo, Id_ejemplar, Observaciones, Cantidad_devuelta, Estado_devolucion, Fecha_hora_devolucion, Cantidad_prestada) VALUES (?, ?, ?, NULL, 0, 'Pendiente', NULL, ?)",
                array(nuevoId('Detalle_prestamo', 'Id_detalle_prestamo'), $idPrestamo, $idEjemplar, $cantidad)
            );

            retirarDelStock($usuario, $revisiones[$idEjemplar], $cantidad, 'Préstamo #' . $idPrestamo);
        }

        $pdo->commit();
        return array('Id_prestamo' => $idPrestamo);
    } catch (Throwable $error) {
        $pdo->rollBack();
        throw $error;
    }
}

function agregarAlPrestamo($usuario, $id, $datos) {
    global $pdo;

    $idEjemplar = 0;
    $cantidad = null;
    if (isset($datos['Id_ejemplar'])) {
        $idEjemplar = (int) $datos['Id_ejemplar'];
    }
    if (isset($datos['cantidad'])) {
        $cantidad = $datos['cantidad'];
    }

    $pdo->beginTransaction();
    try {
        buscarPrestamoAbierto($id);
        $revision = revisarEjemplar($idEjemplar, $cantidad);

        $pendiente = fila(
            "SELECT Id_detalle_prestamo FROM Detalle_prestamo WHERE Id_prestamo = ? AND Id_ejemplar = ? AND Estado_devolucion <> 'Rota' AND Cantidad_devuelta < Cantidad_prestada LIMIT 1",
            array($id, $idEjemplar)
        );

        if ($pendiente !== null) {
            consultar(
                'UPDATE Detalle_prestamo SET Cantidad_prestada = Cantidad_prestada + ? WHERE Id_detalle_prestamo = ?',
                array($cantidad, $pendiente['Id_detalle_prestamo'])
            );
        } else {
            consultar(
                "INSERT INTO Detalle_prestamo (Id_detalle_prestamo, Id_prestamo, Id_ejemplar, Observaciones, Cantidad_devuelta, Estado_devolucion, Fecha_hora_devolucion, Cantidad_prestada) VALUES (?, ?, ?, NULL, 0, 'Pendiente', NULL, ?)",
                array(nuevoId('Detalle_prestamo', 'Id_detalle_prestamo'), $id, $idEjemplar, $cantidad)
            );
        }

        retirarDelStock($usuario, $revision, $cantidad, 'Se agregó al préstamo #' . $id);
        $pdo->commit();
    } catch (Throwable $error) {
        $pdo->rollBack();
        throw $error;
    }
}

function registrarDevolucion($usuario, $id, $datos) {
    global $pdo;

    $lineas = array();
    if (isset($datos['lineas']) && is_array($datos['lineas'])) {
        $lineas = $datos['lineas'];
    }

    $pdo->beginTransaction();
    try {
        buscarPrestamoAbierto($id);
        $huboDevolucion = false;

        foreach ($lineas as $linea) {
            $bien = 0;
            $rotas = 0;
            if (isset($linea['bien'])) {
                $bien = (int) $linea['bien'];
            }
            if (isset($linea['rotas'])) {
                $rotas = (int) $linea['rotas'];
            }

            if ($bien === 0 && $rotas === 0) {
                continue;
            }
            if ($bien < 0 || $rotas < 0) {
                falla('Las cantidades no pueden ser negativas.');
            }

            $idEjemplar = (int) $linea['Id_ejemplar'];
            $detalle = fila(
                "SELECT d.*, e.Id_herramienta, e.Modelo, h.Nombre_herramienta, h.Categoria
                 FROM Detalle_prestamo d
                 JOIN Ejemplar_Individual e ON e.Id_ejemplar = d.Id_ejemplar
                 JOIN Herramientas h ON h.Id_herramienta = e.Id_herramienta
                 WHERE d.Id_prestamo = ? AND d.Id_ejemplar = ? AND d.Estado_devolucion <> 'Rota' AND d.Cantidad_devuelta < d.Cantidad_prestada
                 LIMIT 1 FOR UPDATE",
                array($id, $idEjemplar)
            );

            if ($detalle === null) {
                falla('Esa herramienta no tiene nada pendiente en el préstamo.');
            }

            $faltan = $detalle['Cantidad_prestada'] - $detalle['Cantidad_devuelta'];
            $nombre = $detalle['Modelo'];
            if ($nombre === null || $nombre === '') {
                $nombre = $detalle['Nombre_herramienta'];
            }

            if ($bien + $rotas > $faltan) {
                falla('De ' . $nombre . ' solo faltan ' . $faltan . '.');
            }

            $individual = esIndividual($detalle['Categoria']);
            $devueltas = $detalle['Cantidad_devuelta'] + $bien;
            $prestadas = $detalle['Cantidad_prestada'] - $rotas;
            $huboDevolucion = true;

            if ($bien > 0) {
                consultar(
                    'UPDATE Herramientas SET Cantidad_disponible = Cantidad_disponible + ? WHERE Id_herramienta = ?',
                    array($bien, $detalle['Id_herramienta'])
                );

                if ($individual) {
                    consultar("UPDATE Ejemplar_Individual SET Estado_actual = 'Disponible' WHERE Id_ejemplar = ?", array($idEjemplar));
                }

                registrarMovimiento($usuario, $detalle['Id_herramienta'], 'Ingreso', $bien, 'Devolución #' . $id);
            }

            if ($rotas > 0) {
                consultar(
                    "INSERT INTO Detalle_prestamo (Id_detalle_prestamo, Id_prestamo, Id_ejemplar, Observaciones, Cantidad_devuelta, Estado_devolucion, Fecha_hora_devolucion, Cantidad_prestada) VALUES (?, ?, ?, 'Devuelta rota', ?, 'Rota', ?, ?)",
                    array(nuevoId('Detalle_prestamo', 'Id_detalle_prestamo'), $id, $idEjemplar, $rotas, ahora(), $rotas)
                );

                if ($individual) {
                    consultar("UPDATE Ejemplar_Individual SET Estado_actual = 'En reparacion' WHERE Id_ejemplar = ?", array($idEjemplar));
                }

                registrarMovimiento($usuario, $detalle['Id_herramienta'], 'Ajuste', $rotas, 'Devuelta rota #' . $id);
            }

            if ($prestadas === 0) {
                consultar('DELETE FROM Detalle_prestamo WHERE Id_detalle_prestamo = ?', array($detalle['Id_detalle_prestamo']));
            } else {
                if ($devueltas >= $prestadas) {
                    $estado = 'Completa';
                } elseif ($devueltas > 0) {
                    $estado = 'Parcial';
                } else {
                    $estado = 'Pendiente';
                }

                $fechaDevolucion = $detalle['Fecha_hora_devolucion'];
                if ($bien > 0) {
                    $fechaDevolucion = ahora();
                }

                consultar(
                    'UPDATE Detalle_prestamo SET Cantidad_prestada = ?, Cantidad_devuelta = ?, Estado_devolucion = ?, Fecha_hora_devolucion = ? WHERE Id_detalle_prestamo = ?',
                    array($prestadas, $devueltas, $estado, $fechaDevolucion, $detalle['Id_detalle_prestamo'])
                );
            }
        }

        if (!$huboDevolucion) {
            falla('Indicá cuántas herramientas vuelven.');
        }

        $resultado = fila(
            'SELECT COALESCE(SUM(Cantidad_prestada - Cantidad_devuelta), 0) AS n FROM Detalle_prestamo WHERE Id_prestamo = ?',
            array($id)
        );
        $cantidadPendiente = (int) $resultado['n'];

        if ($cantidadPendiente === 0) {
            consultar("UPDATE Prestamo SET Estado_prestamo = 'Finalizado' WHERE Id_prestamo = ?", array($id));
        }

        $pdo->commit();
    } catch (Throwable $error) {
        $pdo->rollBack();
        throw $error;
    }
}
