<?php

namespace Tests\Unit;

use App\Enums\ApplicationStatus;
use App\Jobs\ProcessNbnApplicationOrder;
use App\Models\Application;
use App\Models\Plan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ProcessNbnApplicationOrderJobTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Set NBN B2B endpoint for tests
        Config::set('services.nbn_b2b.endpoint', 'https://test-nbn-api.example.com');
    }

    public function test_job_successfully_processes_application_with_successful_response(): void
    {
        // Create application with order status
        $plan = Plan::factory()->create(['type' => 'nbn', 'name' => 'NBN 100']);
        $application = Application::factory()->create([
            'status' => ApplicationStatus::Order,
            'plan_id' => $plan->id,
            'address_1' => '123 Test St',
            'address_2' => 'Unit 5',
            'city' => 'Melbourne',
            'state' => 'VIC',
            'postcode' => '3000',
        ]);

        // Mock HTTP response with successful response
        Http::fake([
            '*' => Http::response(
                json_decode(file_get_contents(base_path('tests/stubs/nbn-successful-response.json')), true),
                200
            )
        ]);

        // Execute the job
        $job = new ProcessNbnApplicationOrder($application);
        $job->handle();

        // Refresh application from database
        $application->refresh();

        // Assert application was updated correctly
        $this->assertEquals(ApplicationStatus::Complete, $application->status);
        $this->assertEquals('ORD000000000000', $application->order_id);

        // Assert HTTP request was sent with correct payload
        Http::assertSent(function ($request) use ($application, $plan) {
            return $request['address_1'] === '123 Test St' &&
                   $request['address_2'] === 'Unit 5' &&
                   $request['city'] === 'Melbourne' &&
                   $request['state'] === 'VIC' &&
                   $request['postcode'] === '3000' &&
                   $request['plan_name'] === 'NBN 100';
        });
    }

    public function test_job_marks_application_as_failed_with_failed_response(): void
    {
        // Create application with order status
        $plan = Plan::factory()->create(['type' => 'nbn']);
        $application = Application::factory()->create([
            'status' => ApplicationStatus::Order,
            'plan_id' => $plan->id,
        ]);

        // Mock HTTP response with failed response (empty ID)
        Http::fake([
            '*' => Http::response(
                json_decode(file_get_contents(base_path('tests/stubs/nbn-fail-response.json')), true),
                200
            )
        ]);

        // Execute the job
        $job = new ProcessNbnApplicationOrder($application);
        $job->handle();

        // Refresh application from database
        $application->refresh();

        // Assert application was marked as order failed
        $this->assertEquals(ApplicationStatus::OrderFailed, $application->status);
        $this->assertNull($application->order_id);
    }

    public function test_job_marks_application_as_failed_when_http_request_fails(): void
    {
        // Create application with order status
        $plan = Plan::factory()->create(['type' => 'nbn']);
        $application = Application::factory()->create([
            'status' => ApplicationStatus::Order,
            'plan_id' => $plan->id,
        ]);

        // Mock HTTP response with 500 error
        Http::fake([
            '*' => Http::response([], 500)
        ]);

        // Execute the job
        $job = new ProcessNbnApplicationOrder($application);
        $job->handle();

        // Refresh application from database
        $application->refresh();

        // Assert application was marked as order failed
        $this->assertEquals(ApplicationStatus::OrderFailed, $application->status);
        $this->assertNull($application->order_id);
    }

    public function test_job_sends_correct_payload_to_api(): void
    {
        // Create application with specific data
        $plan = Plan::factory()->create([
            'type' => 'nbn',
            'name' => 'Premium NBN 1000'
        ]);

        $application = Application::factory()->create([
            'status' => ApplicationStatus::Order,
            'plan_id' => $plan->id,
            'address_1' => '456 High St',
            'address_2' => null,
            'city' => 'Sydney',
            'state' => 'NSW',
            'postcode' => '2000',
        ]);

        // Mock HTTP response
        Http::fake([
            '*' => Http::response(
                json_decode(file_get_contents(base_path('tests/stubs/nbn-successful-response.json')), true),
                200
            )
        ]);

        // Execute the job
        $job = new ProcessNbnApplicationOrder($application);
        $job->handle();

        // Assert HTTP request was sent with correct payload
        Http::assertSent(function ($request) {
            $data = $request->data();

            return $data['address_1'] === '456 High St' &&
                   $data['address_2'] === null &&
                   $data['city'] === 'Sydney' &&
                   $data['state'] === 'NSW' &&
                   $data['postcode'] === '2000' &&
                   $data['plan_name'] === 'Premium NBN 1000';
        });
    }

    public function test_job_does_not_update_application_with_empty_order_id(): void
    {
        // Create application
        $plan = Plan::factory()->create(['type' => 'nbn']);
        $application = Application::factory()->create([
            'status' => ApplicationStatus::Order,
            'plan_id' => $plan->id,
        ]);

        // Mock HTTP response with empty ID but "successful" status
        Http::fake([
            '*' => Http::response([
                'id' => '',
                'status' => 'Successful',
            ], 200)
        ]);

        // Execute the job
        $job = new ProcessNbnApplicationOrder($application);
        $job->handle();

        // Refresh application from database
        $application->refresh();

        // Assert application was marked as failed due to empty ID
        $this->assertEquals(ApplicationStatus::OrderFailed, $application->status);
        $this->assertNull($application->order_id);
    }

    public function test_job_only_marks_as_complete_when_status_is_successful(): void
    {
        // Create application
        $plan = Plan::factory()->create(['type' => 'nbn']);
        $application = Application::factory()->create([
            'status' => ApplicationStatus::Order,
            'plan_id' => $plan->id,
        ]);

        // Mock HTTP response with ID but "Failed" status
        Http::fake([
            '*' => Http::response([
                'id' => 'ORD123456',
                'status' => 'Failed',
            ], 200)
        ]);

        // Execute the job
        $job = new ProcessNbnApplicationOrder($application);
        $job->handle();

        // Refresh application from database
        $application->refresh();

        // Assert application was marked as failed
        $this->assertEquals(ApplicationStatus::OrderFailed, $application->status);
        // Order ID should not be saved for failed orders
        $this->assertNull($application->order_id);
    }
}
