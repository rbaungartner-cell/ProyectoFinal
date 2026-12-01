<?php

return [
    'db' => [
        'host' => 'localhost',
        'nombre'  => 'pañol',
        'usuario' => 'root',
        'clave'   => '',
    ],

    'zona_horaria' => 'America/Argentina/Buenos_Aires',

    'hora_limite' => '12:00',

    'turnos' => [
        ['nombre' => 'Mañana', 'desde' => '07:30', 'hasta' => '13:00'],
        ['nombre' => 'Tarde',  'desde' => '13:15', 'hasta' => '17:30'],
        ['nombre' => 'Noche',  'desde' => '18:30', 'hasta' => '22:40'],
    ],

    'dni_admin' => 'admin',

    'estados_ejemplar' => ['Disponible', 'Prestada', 'Faltante', 'En reparacion', 'Dada de baja'],
];
