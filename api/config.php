<?php
// Valores que se pueden cambiar sin tocar el resto de la API.

return [
    // Conexión a MySQL (por defecto de XAMPP)
    'db' => [
        'host'    => 'localhost',
        'nombre'  => 'pañol',
        'usuario' => 'root',
        'clave'   => '',
    ],

    'zona_horaria' => 'America/Argentina/Buenos_Aires',

    // Todo préstamo vence a esta hora del día en que se retira.
    // Si se retira después de esa hora, vence a la misma hora del día siguiente.
    'hora_limite' => '12:00',

    'turnos' => [
        ['nombre' => 'Mañana', 'desde' => '07:30', 'hasta' => '13:00'],
        ['nombre' => 'Tarde',  'desde' => '13:15', 'hasta' => '17:30'],
        ['nombre' => 'Noche',  'desde' => '18:30', 'hasta' => '22:40'],
    ],

    // Usuario de administración (está en la tabla Usuario con este DNI).
    // Los pañoleros entran con su DNI como usuario y contraseña.
    'dni_admin'   => 'admin',
    'clave_admin' => 'panol2026',

    // Las herramientas de estas categorías se identifican una por una (tabla Ejemplar_Individual)
    'categorias_individuales' => ['Eléctricas'],

    // Estados posibles de un equipo
    'estados_ejemplar' => ['Disponible', 'Prestada', 'Faltante', 'En reparacion', 'Dada de baja'],
];
