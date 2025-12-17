<?php

namespace App\Jobs;

use App\Enums\ApplicationStatus;
use App\Models\Application;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ProcessNbnApplicationOrder implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * The number of times the job may be attempted.
     *
     * @var int
     */
    public $tries = 3;

    /**
     * The number of seconds to wait before retrying the job.
     *
     * @var array
     */
    public $backoff = [60, 300, 900];

    /**
     * Create a new job instance.
     */
    public function __construct(
        public Application $application
    ) {
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        try {
            // Load the plan relationship
            $this->application->load('plan');

            // Prepare payload for B2B API
            $payload = [
                'address_1' => $this->application->address_1,
                'address_2' => $this->application->address_2,
                'city' => $this->application->city,
                'state' => $this->application->state,
                'postcode' => $this->application->postcode,
                'plan_name' => $this->application->plan->name,
            ];

            // Send HTTP POST request to NBN B2B endpoint
            $response = Http::post(config('services.nbn_b2b.endpoint', env('NBN_B2B_ENDPOINT')), $payload);

            // Handle response
            if ($response->successful()) {
                $responseData = $response->json();

                // Check if order was successful (has valid order ID and successful status)
                if (!empty($responseData['id']) && $responseData['status'] === 'Successful') {
                    // Success: Store order_id and mark as complete
                    $this->application->update([
                        'order_id' => $responseData['id'],
                        'status' => ApplicationStatus::Complete,
                    ]);

                    Log::info('NBN application order processed successfully', [
                        'application_id' => $this->application->id,
                        'order_id' => $responseData['id'],
                    ]);
                } else {
                    // Failed: Mark as order failed
                    $this->handleFailure('Order failed: Invalid or empty order ID in response');
                }
            } else {
                // HTTP request failed
                $this->handleFailure('HTTP request failed with status: ' . $response->status());
            }
        } catch (\Exception $e) {
            // Handle any exceptions
            $this->handleFailure('Exception occurred: ' . $e->getMessage());

            // Re-throw to trigger retry logic
            throw $e;
        }
    }

    /**
     * Handle order failure.
     */
    protected function handleFailure(string $reason): void
    {
        $this->application->update([
            'status' => ApplicationStatus::OrderFailed,
        ]);

        Log::error('NBN application order failed', [
            'application_id' => $this->application->id,
            'reason' => $reason,
        ]);
    }
}
