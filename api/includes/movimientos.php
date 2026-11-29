<?php
// Movimientos de stock.

function listarMovimientos($filtros) {
    global $config;

    $condiciones = array();
    $parametros = array($config['dni_admin']);

    if (!empty($filtros['tipo'])) {
        $condiciones[] = 'm.Tipo_movimiento = ?';
        $parametros[] = $filtros['tipo'];
    }

    if (!empty($filtros['texto'])) {
        $condiciones[] = "CONCAT(h.Nombre_herramienta, ' ', m.Motivo, ' ', u.Nombre, ' ', u.Apellido) LIKE ?";
        $parametros[] = '%' . $filtros['texto'] . '%';
    }

    $where = '';
    if (count($condiciones) > 0) {
        $where = ' WHERE ' . implode(' AND ', $condiciones);
    }

    $sqlTotal = "SELECT COUNT(*) AS n FROM Movimiento_stock m JOIN Herramientas h ON h.Id_herramienta = m.Id_herramienta JOIN Usuario u ON u.DNI_usuario = m.DNI_usuario $where";
    $parametrosTotal = array_slice($parametros, 1);
    $resultadoTotal = fila($sqlTotal, $parametrosTotal);
    $total = (int) $resultadoTotal['n'];

    if (!empty($filtros['todos'])) {
        $limite = 1000000;
    } else {
        $limite = 50;
        if (isset($filtros['limite'])) {
            $limite = (int) $filtros['limite'];
        }
        if ($limite < 1) {
            $limite = 1;
        }
    }

    $sql = "
        SELECT m.*, h.Nombre_herramienta,
               IF(m.DNI_usuario = ?, 'Administración', CONCAT(u.Nombre, ' ', u.Apellido)) AS Usuario
        FROM Movimiento_stock m
        JOIN Herramientas h ON h.Id_herramienta = m.Id_herramienta
        JOIN Usuario u ON u.DNI_usuario = m.DNI_usuario
        $where
        ORDER BY m.Fecha_hora DESC, m.Id_movimiento DESC
        LIMIT $limite";

    $lista = filas($sql, $parametros);

    foreach ($lista as &$movimiento) {
        $movimiento['turno'] = turnoDe($movimiento['Fecha_hora']);
        $movimiento['Fecha_hora'] = fechaIso($movimiento['Fecha_hora']);

        if (preg_match('/#(\d+)$/', $movimiento['Motivo'], $coincidencia)) {
            $movimiento['Id_prestamo'] = (int) $coincidencia[1];
        } else {
            $movimiento['Id_prestamo'] = null;
        }
    }
    unset($movimiento);

    return array('filas' => $lista, 'total' => $total);
}
