<?php

namespace App\Services;

use App\Enums\OrderStatus;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class ReportService
{
    /**
     * Informe de ventas de UN vendedor (caso de uso "Generar informes de ventas").
     * Los pedidos cancelados no cuentan. Incluye ventas de películas ya eliminadas,
     * porque la consulta va directo a la tabla pivote.
     *
     * @return array<string, mixed>
     */
    public function salesForSeller(int $sellerId, ?string $from = null, ?string $to = null): array
    {
        // Consulta base reutilizable: líneas vendidas de este vendedor, en el rango pedido
        $base = fn (): Builder => DB::table('order_movie')
            ->join('orders', 'orders.id', '=', 'order_movie.order_id')
            ->join('movies', 'movies.id', '=', 'order_movie.movie_id')
            ->where('movies.user_id', $sellerId)
            ->where('orders.status', '!=', OrderStatus::Cancelado->value)
            ->when($from, fn ($q, $v) => $q->whereDate('orders.created_at', '>=', $v))
            ->when($to, fn ($q, $v) => $q->whereDate('orders.created_at', '<=', $v));

        $totals = $base()->selectRaw(
            'COUNT(DISTINCT orders.id) as orders_count,
             COALESCE(SUM(order_movie.quantity), 0) as units_sold,
             COALESCE(SUM(order_movie.quantity * order_movie.price_at_purchase), 0) as revenue'
        )->first();

        $top = $base()
            ->selectRaw(
                'movies.id, movies.title,
                 SUM(order_movie.quantity) as units,
                 SUM(order_movie.quantity * order_movie.price_at_purchase) as revenue'
            )
            ->groupBy('movies.id', 'movies.title')
            ->orderByDesc('units')
            ->limit(5)
            ->get()
            ->map(fn ($row) => [
                'movie_id' => (int) $row->id,
                'title'    => $row->title,
                'units'    => (int) $row->units,
                'revenue'  => round((float) $row->revenue, 2),
            ])
            ->all();

        // Cuántos paquetes están en cada estado (por enviar, enviados, recibidos...)
        $byStatus = DB::table('order_shipments')
            ->where('seller_id', $sellerId)
            ->when($from, fn ($q, $v) => $q->whereDate('created_at', '>=', $v))
            ->when($to, fn ($q, $v) => $q->whereDate('created_at', '<=', $v))
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->map(fn ($n) => (int) $n)
            ->all();

        return [
            'from'                => $from,
            'to'                  => $to,
            'orders_count'        => (int) $totals->orders_count,
            'units_sold'          => (int) $totals->units_sold,
            'revenue'             => round((float) $totals->revenue, 2),
            'top_movies'          => $top,
            'shipments_by_status' => $byStatus,
        ];
    }
}
