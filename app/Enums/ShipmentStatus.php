<?php

namespace App\Enums;

/** Estado de UN paquete: lo que un vendedor envía dentro de un pedido. */
enum ShipmentStatus: string
{
    case Pendiente  = 'pendiente';
    case Enviado    = 'enviado';
    case Completado = 'completado'; // el comprador confirmó que lo recibió
    case Cancelado  = 'cancelado';
}
