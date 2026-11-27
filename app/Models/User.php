<?php

namespace App\Models;

use App\Enums\SellerType;
use App\Enums\UserRole;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    // 'role' y 'suspended_at' NO son fillable: un usuario no puede asignárselos por la API
    protected $fillable = ['name', 'email', 'password', 'seller_type'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password'          => 'hashed',
            'seller_type'       => SellerType::class,
            'role'              => UserRole::class,
            'suspended_at'      => 'datetime',
        ];
    }

    public function isAdmin(): bool
    {
        return $this->role === UserRole::Admin;
    }

    public function isSuspended(): bool
    {
        return $this->suspended_at !== null;
    }

    public function movies(): HasMany
    {
        return $this->hasMany(Movie::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /** Paquetes que este usuario debe enviar como vendedor */
    public function shipments(): HasMany
    {
        return $this->hasMany(OrderShipment::class, 'seller_id');
    }
}
