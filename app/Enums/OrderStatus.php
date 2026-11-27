<?php

namespace App\Enums;

/**
 * Estado GENERAL del pedido. Se calcula a partir de los paquetes:
 *  - pendiente:  ningún vendedor ha enviado
 *  - parcial:    algunos paquetes enviados, otros no
 *  - enviado:    todos los paquetes enviados (falta que el comprador confirme)
 *  - completado: el comprador recibió todos los paquetes
 *  - cancelado:  el comprador canceló antes de que se enviara nada
 */
enum OrderStatus: string
{
    case Pendiente  = 'pendiente';
    case Parcial    = 'parcial';
    case Enviado    = 'enviado';
    case Completado = 'completado';
    case Cancelado  = 'cancelado';
}
