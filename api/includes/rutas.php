<?php

function resumen() {
    $abiertos = (int) fila("SELECT COUNT(*) AS n FROM Prestamo WHERE Estado_prestamo = 'Activo'")['n'];
    $vencidos = (int) fila("SELECT COUNT(*) AS n FROM Prestamo WHERE Estado_prestamo = 'Activo' AND Fecha_limite_devolucion < ?", array(ahora()))['n'];
    $reponer = (int) fila('SELECT COUNT(*) AS n FROM Herramientas WHERE Cantidad_disponible <= Stock_minimo')['n'];

    return array(
        'prestadosAhora' => $abiertos,
        'vencidos' => $vencidos,
        'paraReponer' => $reponer
    );
}

function listaDeRutas() {
    $base = dirname($_SERVER['SCRIPT_NAME']) . '/index.php';
    $rutas = array(
        array('GET', '/configuracion', 'Hora límite, turnos y estados'),
        array('POST', '/login', 'Iniciar sesión {usuario, password}'),
        array('POST', '/logout', 'Cerrar sesión'),
        array('GET', '/sesion', 'Quién tiene la sesión abierta'),
        array('GET', '/resumen', 'Números del menú'),
        array('GET', '/ubicaciones', 'Tabla Ubicacion'),
        array('GET', '/profesores', 'Tabla Profesor'),
        array('GET', '/herramientas', 'Tabla Herramientas (con ubicación y stock)'),
        array('POST', '/herramientas', 'Agregar herramienta'),
        array('POST', '/herramientas/{id}/reposicion', 'Reponer {Cantidad}'),
        array('POST', '/herramientas/{id}/reparacion', 'Enviar a reparación {Cantidad}'),
        array('POST', '/herramientas/{id}/reparacion-devolucion', 'Registrar regreso de reparación {Cantidad}'),
        array('POST', '/herramientas/{id}/baja', 'Dar de baja {Cantidad}'),
        array('DELETE', '/herramientas/{id}', 'Eliminar (si nunca se prestó)'),
        array('GET', '/ejemplares', 'Tabla Ejemplar_Individual'),
        array('PATCH', '/ejemplares/{id}', 'Cambiar estado {Estado_actual}'),
        array('GET', '/prestamos', 'Préstamos con filtros'),
        array('GET', '/prestamos/{id}', 'Un préstamo con su detalle e historia'),
        array('POST', '/prestamos', 'Nuevo préstamo {profesor, items}'),
        array('POST', '/prestamos/{id}/devoluciones', 'Registrar devolución {lineas}'),
        array('POST', '/prestamos/{id}/herramientas', 'Agregar herramienta al préstamo'),
        array('GET', '/movimientos', 'Movimientos de stock con filtros'),
        array('GET', '/personal', 'Lista de personal (solo administración)'),
        array('POST', '/personal', 'Agregar pañolero (solo administración)'),
        array('DELETE', '/personal/{dni}', 'Eliminar pañolero (solo administración)')
    );

    $listaFinal = array();
    foreach ($rutas as $ruta) {
        $listaFinal[] = array(
            'metodo' => $ruta[0],
            'ruta' => $base . $ruta[1],
            'descripcion' => $ruta[2]
        );
    }

    return array(
        'sistema' => 'Pañol E.E.S.T. N°4 «Antártida»',
        'aviso' => 'Para ver los datos, primero iniciá sesión en el panel desde este mismo navegador.',
        'ejemplo' => $base . '/herramientas',
        'rutas' => $listaFinal
    );
}
