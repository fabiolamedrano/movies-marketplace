<?php

/*
 * Valores de negocio y límites en un solo lugar, para no tener "números mágicos"
 * repartidos por el código. Se pueden ajustar desde el .env sin tocar el código.
 */
return [

    // Intentos de login/registro por minuto (frena la fuerza bruta).
    // Para correr la colección completa de Postman: AUTH_THROTTLE=60 en el .env
    'auth_attempts_per_minute' => (int) env('AUTH_THROTTLE', 5),

    // Límite general de peticiones por minuto para toda la API
    'api_requests_per_minute' => (int) env('API_THROTTLE', 120),

    // Máximo de copias de una misma película por pedido
    'max_quantity_per_item' => 100,

    // Tamaño de página por defecto y máximo en los listados
    'per_page' => 15,
    'max_per_page' => 50,
];
