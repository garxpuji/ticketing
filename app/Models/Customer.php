<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Customer extends Model
{
    use HasFactory;

    protected $fillable = [
        'billing_node_id',
        'remote_customer_id',
        'no_services',
        'name',
        'phone',
        'address',
        'odp_name',
        'port_number',
        'ip_address',
        'pppoe_user',
        'latitude',
        'longitude',
        'package_name',
        'monthly_fee',
        'status',
    ];

    protected $casts = [
        'remote_customer_id' => 'integer',
        'billing_node_id' => 'integer',
        'port_number' => 'integer',
        'monthly_fee' => 'decimal:2',
    ];

    public static function syncFromBilling(array $rows): void
    {
        // Keep a site visit's coordinates even when billing sends stale or empty GPS values.
        $connection = static::query()->getConnection();
        $incoming = match ($connection->getDriverName()) {
            'mysql', 'mariadb' => $connection->getConfig('use_upsert_alias') ? 'laravel_upsert_alias.%s' : 'VALUES(%s)',
            default => 'excluded.%s',
        };
        $updates = [
            'no_services', 'name', 'phone', 'address', 'odp_name', 'port_number',
            'ip_address', 'pppoe_user', 'package_name', 'monthly_fee', 'status', 'updated_at',
        ];
        foreach (['latitude', 'longitude'] as $field) {
            $value = sprintf($incoming, $field);
            $updates[$field] = $connection->raw("CASE WHEN customers.gps_verified_at IS NULL THEN $value ELSE customers.$field END");
        }

        static::upsert($rows, ['billing_node_id', 'remote_customer_id'], $updates);
    }

    public function billingNode(): BelongsTo
    {
        return $this->belongsTo(BillingInstance::class, 'billing_node_id');
    }

    // Alias for billingNode kept for backwards compatibility.
    public function billingInstance(): BelongsTo
    {
        return $this->belongsTo(BillingInstance::class, 'billing_node_id');
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class, 'no_services', 'no_services');
    }

    public function odp(): BelongsTo
    {
        return $this->belongsTo(Odp::class, 'odp_name', 'code_odp');
    }

    // Scoped to billing_node_id so identical no_services across tenants never leak tickets.
    public function scopedTicketsRelation(): HasMany
    {
        return $this->hasMany(Ticket::class, 'no_services', 'no_services')
            ->where('billing_instance_id', $this->billing_node_id);
    }

    public function scopedTickets()
    {
        return $this->scopedTicketsRelation()->latest()->get();
    }

    public function scopeHasGpsCoordinates(Builder $query): Builder
    {
        return $query->whereNotNull('latitude')
            ->where('latitude', '!=', '')
            ->whereNotNull('longitude')
            ->where('longitude', '!=', '')
            ->where('latitude', '!=', '0')
            ->where('longitude', '!=', '0');
    }

    public function scopeWithoutGpsCoordinates(Builder $query): Builder
    {
        return $query->where(function (Builder $q) {
            $q->whereNull('latitude')
              ->orWhere('latitude', '')
              ->orWhereNull('longitude')
              ->orWhere('longitude', '')
              ->orWhere('latitude', '0')
              ->orWhere('longitude', '0');
        });
    }

    public function scopeSearch(Builder $query, ?string $keyword): Builder
    {
        if (empty($keyword)) {
            return $query;
        }

        $term = trim($keyword);

        return $query->where(function (Builder $q) use ($term) {
            $q->where('no_services', 'like', "%{$term}%")
              ->orWhere('name', 'like', "%{$term}%")
              ->orWhere('phone', 'like', "%{$term}%")
              ->orWhere('address', 'like', "%{$term}%")
              ->orWhere('odp_name', 'like', "%{$term}%")
              ->orWhere('ip_address', 'like', "%{$term}%")
              ->orWhere('pppoe_user', 'like', "%{$term}%");
        });
    }
}
