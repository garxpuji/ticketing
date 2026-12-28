<?php

namespace Tests\Feature;

use App\Models\BillingInstance;
use App\Models\Customer;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PDOException;
use Tests\TestCase;

/** Laravel only retries the outermost transaction, so this test cannot run inside RefreshDatabase. */
class SyncDeadlockTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate:fresh');
    }

    protected function tearDown(): void
    {
        // The rows of this test were committed, so the next test has to start from an empty database.
        RefreshDatabaseState::$migrated = false;
        parent::tearDown();
    }

    public function test_sync_survives_deadlocks_with_other_billings(): void
    {
        BillingInstance::create(['tenant_code' => 'BILL-A', 'name' => 'A', 'domain_url' => 'https://bill-a.example.test', 'api_key' => 'kunci', 'is_active' => true]);
        $row = fn (int $id) => ['customer_id' => $id, 'remote_customer_id' => $id, 'no_services' => "10$id", 'name' => "P$id"];
        Http::fake(['*/central/customers' => Http::response(['data' => [$row(1), $row(2)]]), '*' => Http::response([], 404)]);

        $deadlocks = 0;
        DB::listen(function (QueryExecuted $query) use (&$deadlocks) {
            if (str_starts_with($query->sql, 'insert into') && str_contains($query->sql, 'customers') && $deadlocks < 3) {
                $deadlocks++;
                throw new PDOException('SQLSTATE[40001]: Serialization failure: 1213 Deadlock found when trying to get lock; try restarting transaction');
            }
        });

        $this->artisan('sync:billing-customers', ['tenant_code' => 'BILL-A'])->assertSuccessful();
        $this->assertSame([3, 2], [$deadlocks, Customer::count()]);

        $deadlocks = 0;
        $this->postJson('/api/v1/sync-customer', [$row(3)], ['X-API-KEY' => 'kunci'])->assertOk();
        $this->assertSame([3, 3], [$deadlocks, Customer::count()]);
    }
}
