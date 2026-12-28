<?php

namespace App\Console\Commands;

use App\Models\Customer;
use App\Support\GpsCoordinates;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class FixCustomerCoordinatesCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'customers:fix-coordinates {--dry-run : Run without making actual database changes}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Sanitize, swap inverted coordinates, and normalize GPS points for customers';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $isDryRun = $this->option('dry-run');

        $this->info($isDryRun ? 'Running in DRY-RUN mode...' : 'Sanitizing customer GPS coordinates...');

        $customers = Customer::whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->where('latitude', '!=', '')
            ->where('longitude', '!=', '')
            ->get(['id', 'name', 'latitude', 'longitude']);

        $updatedCount = 0;

        foreach ($customers as $c) {
            $parsed = GpsCoordinates::normalize($c->latitude, $c->longitude);

            if ($parsed !== null) {
                ['latitude' => $newLat, 'longitude' => $newLng] = $parsed;
                $oldLat = (string) $c->latitude;
                $oldLng = (string) $c->longitude;

                if ($newLat !== $oldLat || $newLng !== $oldLng) {
                    $this->line("Fixing #{$c->id} {$c->name}: [{$oldLat}, {$oldLng}] -> [{$newLat}, {$newLng}]");

                    if (!$isDryRun) {
                        DB::table('customers')
                            ->where('id', $c->id)
                            ->update([
                                'latitude' => $newLat,
                                'longitude' => $newLng,
                                'updated_at' => now(),
                            ]);
                    }

                    $updatedCount++;
                }
            }
        }

        $this->info("Completed. Total records " . ($isDryRun ? "would be updated: " : "updated: ") . $updatedCount);

        return Command::SUCCESS;
    }
}
