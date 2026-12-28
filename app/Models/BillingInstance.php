<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class BillingInstance extends Model
{
    protected $fillable = [
        'tenant_code',
        'name',
        'domain_url',
        'api_key',
        'callback_url',
        'is_active',
        'db_host',
        'db_port',
        'db_database',
        'db_username',
        'db_password',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    /** @var array<int, string> */
    protected $hidden = [
        'api_key',
        'db_password',
        'db_username',
        'db_host',
        'db_port',
        'db_database',
    ];

    public static function generateApiKey(): string
    {
        return Str::random(48);
    }

    // Matches keys that older releases derived from public data or shipped in the seeder.
    public function hasPredictableApiKey(): bool
    {
        $host = (string) parse_url((string) $this->domain_url, PHP_URL_HOST);
        $derived = 'key-' . strtolower((string) $this->tenant_code) . '-secret-' . substr(md5($host), 0, 10);

        return in_array($this->api_key, [
            $derived,
            'key-bill-001-secret-12345',
            'ganti_dengan_shared_key_rahasia_anda',
            'ganti_shared_key_rahasia',
        ], true);
    }

    /** Remembers why the last customer sync failed, or forgets it after a successful one. */
    public function recordSync(?string $failure): void
    {
        $failure === null
            ? Cache::forget(self::syncKey($this->id))
            : Cache::forever(self::syncKey($this->id), ['message' => $failure, 'at' => now()->toIso8601String()]);
    }

    /**
     * @param Collection<int, self> $instances
     * @return Collection<string, array{message: string, at: string}> keyed by tenant code
     */
    public static function syncFailures(Collection $instances): Collection
    {
        $failures = Cache::many($instances->map(fn (self $instance) => self::syncKey($instance->id))->all());

        return $instances->mapWithKeys(fn (self $instance) => [$instance->tenant_code => $failures[self::syncKey($instance->id)] ?? null])
            ->toBase()->filter();
    }

    private static function syncKey(int $id): string
    {
        return "billing_sync_failure_{$id}";
    }

    // Every outbound billing request goes through here so TLS verification stays consistent.
    public function httpClient(int $timeout): PendingRequest
    {
        $client = Http::timeout($timeout)->withHeaders([
            'X-API-KEY' => (string) $this->api_key,
            'Accept'    => 'application/json',
        ]);

        return config('services.billing.verify_ssl', true) ? $client : $client->withoutVerifying();
    }

    // Falls back to plaintext for legacy rows stored prior to encryption.
    public function getDbPasswordAttribute(?string $value): ?string
    {
        if (empty($value)) {
            return null;
        }

        try {
            return \Illuminate\Support\Facades\Crypt::decryptString($value);
        } catch (\Illuminate\Contracts\Encryption\DecryptException $e) {
            return $value;
        }
    }

    public function setDbPasswordAttribute(?string $value): void
    {
        $this->attributes['db_password'] = !empty($value)
            ? \Illuminate\Support\Facades\Crypt::encryptString($value)
            : null;
    }

    /** @return \Illuminate\Database\Connection|null */
    public function getDatabaseConnection()
    {
        if (empty($this->db_database)) {
            return null;
        }

        $connectionName = 'billing_instance_' . $this->id;

        config([
            "database.connections.{$connectionName}" => [
                'driver'         => 'mysql',
                'host'           => $this->db_host ?: env('BILLING_CI3_DB_HOST', '127.0.0.2'),
                'port'           => $this->db_port ?: env('BILLING_CI3_DB_PORT', '3306'),
                'database'       => $this->db_database,
                'username'       => $this->db_username ?: env('BILLING_CI3_DB_USERNAME', 'root'),
                'password'       => $this->db_password ?? env('BILLING_CI3_DB_PASSWORD', ''),
                'charset'        => 'utf8',
                'collation'      => 'utf8_general_ci',
                'prefix'         => '',
                'prefix_indexes' => true,
                'strict'         => false,
                'engine'         => null,
            ]
        ]);

        return \Illuminate\Support\Facades\DB::connection($connectionName);
    }

    public function tickets()
    {
        return $this->hasMany(Ticket::class);
    }

    public function customers()
    {
        return $this->hasMany(Customer::class, 'billing_node_id');
    }
}
