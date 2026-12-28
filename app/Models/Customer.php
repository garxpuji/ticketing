<?php

namespace App\Models;

use App\Jobs\PushCustomerPortJob;
use App\Support\GpsCoordinates;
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
        'port_changed_at' => 'datetime',
    ];

    public static function syncFromBilling(array $rows): void
    {
        $rows = array_map(self::fitColumns(...), $rows);

        // Coordinates verified in Central and port changes not yet pushed to billing win over billing data.
        $connection = static::query()->getConnection();
        $incoming = match ($connection->getDriverName()) {
            'mysql', 'mariadb' => $connection->getConfig('use_upsert_alias') ? 'laravel_upsert_alias.%s' : 'VALUES(%s)',
            default => 'excluded.%s',
        };
        $updates = [
            'no_services', 'name', 'phone', 'address',
            'ip_address', 'pppoe_user', 'package_name', 'monthly_fee', 'status', 'updated_at',
        ];
        $guards = [
            'latitude' => 'gps_verified_at', 'longitude' => 'gps_verified_at',
            'odp_name' => 'port_changed_at', 'port_number' => 'port_changed_at',
        ];
        foreach ($guards as $field => $guard) {
            $value = sprintf($incoming, $field);
            $updates[$field] = $connection->raw("CASE WHEN customers.$guard IS NULL THEN $value ELSE customers.$field END");
        }

        static::upsert($rows, ['billing_node_id', 'remote_customer_id'], $updates);
    }

    // One value that is too long or out of range would make MySQL reject the customers of the whole billing.
    private static function fitColumns(array $row): array
    {
        $gps = GpsCoordinates::normalize($row['latitude'] ?? null, $row['longitude'] ?? null);
        $cut = fn (?string $value, int $length) => $value === null ? null : mb_substr($value, 0, $length);
        $drop = fn (?string $value, int $length) => $value !== null && mb_strlen($value) > $length ? null : $value;

        return [
            'name'         => $cut($row['name'], 255),
            'phone'        => $cut($row['phone'] ?? null, 25),
            'address'      => $cut($row['address'] ?? null, 16000),
            'package_name' => $cut($row['package_name'] ?? null, 100),
            'odp_name'     => $drop($row['odp_name'] ?? null, 100),
            'pppoe_user'   => $drop($row['pppoe_user'] ?? null, 128),
            'ip_address'   => $drop($row['ip_address'] ?? null, 45),
            'port_number'  => self::validPort($row['port_number'] ?? null),
            'monthly_fee'  => abs((float) ($row['monthly_fee'] ?? 0)) < 1e10 ? ($row['monthly_fee'] ?? null) : null,
            'latitude'     => $cut($gps['latitude'] ?? null, 50),
            'longitude'    => $cut($gps['longitude'] ?? null, 50),
        ] + $row;
    }

    public static function validPort(mixed $port): ?int
    {
        return (int) $port >= 1 && (int) $port <= Odp::MAX_PORTS ? (int) $port : null;
    }

    // Marks the change as pending until PushCustomerPortJob delivers it to billing.
    public function movePort(?string $odpName, ?int $portNumber): void
    {
        $this->forceFill([
            'odp_name'        => $odpName,
            'port_number'     => $portNumber,
            'port_changed_at' => now(),
        ])->save();

        PushCustomerPortJob::dispatch($this->id)->afterCommit();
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
