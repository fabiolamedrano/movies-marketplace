<?php

namespace App\Models;

use App\Enums\OrderStatus;
use App\Enums\ShipmentStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    use HasFactory;

    protected $fillable = ['user_id', 'total_amount', 'status', 'payment_reference', 'paid_at'];

    protected function casts(): array
    {
        return [
            'status'       => OrderStatus::class,
            'total_amount' => 'decimal:2',
            'paid_at'      => 'datetime',
        ];
    }

    public function buyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function movies(): BelongsToMany
    {
        // withTrashed: si el vendedor elimina la publicación, el historial del pedido se conserva
        return $this->belongsToMany(Movie::class, 'order_movie')
            ->withTrashed()
            ->withPivot(['quantity', 'price_at_purchase']);
    }

    public function shipments(): HasMany
    {
        return $this->hasMany(OrderShipment::class);
    }

    /**
     * Recalcula el estado general del pedido a partir del estado de cada paquete.
     * Se llama cada vez que un paquete cambia (enviado, recibido).
     */
    public function refreshStatus(): void
    {
        $statuses = $this->shipments()->get()->map(fn (OrderShipment $s) => $s->status);

        $this->status = match (true) {
            // Todos recibidos
            $statuses->every(fn ($s) => $s === ShipmentStatus::Completado) => OrderStatus::Completado,
            // Ninguno pendiente: todos enviados (algunos quizá ya recibidos)
            $statuses->every(fn ($s) => $s !== ShipmentStatus::Pendiente) => OrderStatus::Enviado,
            // Al menos uno ya salió, pero otros siguen pendientes
            $statuses->contains(fn ($s) => $s !== ShipmentStatus::Pendiente) => OrderStatus::Parcial,
            default => OrderStatus::Pendiente,
        };

        $this->save();
    }
}
