<?php

namespace App\Console\Commands;

use App\Enums\ApplicationStatus;
use App\Jobs\ProcessNbnApplicationOrder;
use App\Models\Application;
use Illuminate\Console\Command;

class ProcessNbnOrders extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'applications:process-nbn-orders';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Process NBN applications with order status and dispatch them to the queue';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $this->info('Finding NBN applications with order status...');

        // Find all applications with:
        // - status = 'order'
        // - plan type = 'nbn'
        $applications = Application::query()
            ->where('status', ApplicationStatus::Order)
            ->whereHas('plan', function ($query) {
                $query->where('type', 'nbn');
            })
            ->with('plan')
            ->get();

        if ($applications->isEmpty()) {
            $this->info('No NBN applications found with order status.');
            return self::SUCCESS;
        }

        $this->info("Found {$applications->count()} NBN application(s) to process.");

        $dispatched = 0;

        // Dispatch each application to the queue
        foreach ($applications as $application) {
            ProcessNbnApplicationOrder::dispatch($application);
            $dispatched++;

            $this->line("Dispatched application ID: {$application->id}");
        }

        $this->info("Successfully dispatched {$dispatched} NBN application(s) to the queue.");

        return self::SUCCESS;
    }
}
