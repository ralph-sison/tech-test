<?php

namespace Tests\Feature;

use App\Enums\ApplicationStatus;
use App\Jobs\ProcessNbnApplicationOrder;
use App\Models\Application;
use App\Models\Plan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ProcessNbnOrdersCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_command_finds_and_dispatches_nbn_applications_with_order_status(): void
    {
        Queue::fake();

        // Create NBN plan
        $nbnPlan = Plan::factory()->create(['type' => 'nbn']);

        // Create 3 NBN applications with order status
        $app1 = Application::factory()->create([
            'status' => ApplicationStatus::Order,
            'plan_id' => $nbnPlan->id,
        ]);
        $app2 = Application::factory()->create([
            'status' => ApplicationStatus::Order,
            'plan_id' => $nbnPlan->id,
        ]);
        $app3 = Application::factory()->create([
            'status' => ApplicationStatus::Order,
            'plan_id' => $nbnPlan->id,
        ]);

        // Run the command
        $this->artisan('applications:process-nbn-orders')
            ->expectsOutput('Finding NBN applications with order status...')
            ->expectsOutput('Found 3 NBN application(s) to process.')
            ->expectsOutput('Successfully dispatched 3 NBN application(s) to the queue.')
            ->assertExitCode(0);

        // Assert jobs were dispatched
        Queue::assertPushed(ProcessNbnApplicationOrder::class, 3);

        Queue::assertPushed(ProcessNbnApplicationOrder::class, function ($job) use ($app1) {
            return $job->application->id === $app1->id;
        });

        Queue::assertPushed(ProcessNbnApplicationOrder::class, function ($job) use ($app2) {
            return $job->application->id === $app2->id;
        });

        Queue::assertPushed(ProcessNbnApplicationOrder::class, function ($job) use ($app3) {
            return $job->application->id === $app3->id;
        });
    }

    public function test_command_only_processes_applications_with_order_status(): void
    {
        Queue::fake();

        $nbnPlan = Plan::factory()->create(['type' => 'nbn']);

        // Create applications with different statuses
        Application::factory()->create([
            'status' => ApplicationStatus::Order,
            'plan_id' => $nbnPlan->id,
        ]);

        Application::factory()->create([
            'status' => ApplicationStatus::Prelim,
            'plan_id' => $nbnPlan->id,
        ]);

        Application::factory()->create([
            'status' => ApplicationStatus::Complete,
            'plan_id' => $nbnPlan->id,
        ]);

        Application::factory()->create([
            'status' => ApplicationStatus::OrderFailed,
            'plan_id' => $nbnPlan->id,
        ]);

        // Run the command
        $this->artisan('applications:process-nbn-orders')
            ->assertExitCode(0);

        // Assert only 1 job was dispatched (the one with order status)
        Queue::assertPushed(ProcessNbnApplicationOrder::class, 1);
    }

    public function test_command_only_processes_nbn_applications(): void
    {
        Queue::fake();

        // Create different plan types
        $nbnPlan = Plan::factory()->create(['type' => 'nbn']);
        $opticommPlan = Plan::factory()->create(['type' => 'opticomm']);
        $mobilePlan = Plan::factory()->create(['type' => 'mobile']);

        // Create applications with order status for each plan type
        Application::factory()->create([
            'status' => ApplicationStatus::Order,
            'plan_id' => $nbnPlan->id,
        ]);

        Application::factory()->create([
            'status' => ApplicationStatus::Order,
            'plan_id' => $nbnPlan->id,
        ]);

        Application::factory()->create([
            'status' => ApplicationStatus::Order,
            'plan_id' => $opticommPlan->id,
        ]);

        Application::factory()->create([
            'status' => ApplicationStatus::Order,
            'plan_id' => $mobilePlan->id,
        ]);

        // Run the command
        $this->artisan('applications:process-nbn-orders')
            ->expectsOutput('Found 2 NBN application(s) to process.')
            ->assertExitCode(0);

        // Assert only 2 jobs were dispatched (only NBN applications)
        Queue::assertPushed(ProcessNbnApplicationOrder::class, 2);
    }

    public function test_command_returns_success_when_no_applications_found(): void
    {
        Queue::fake();

        // Don't create any applications

        // Run the command
        $this->artisan('applications:process-nbn-orders')
            ->expectsOutput('Finding NBN applications with order status...')
            ->expectsOutput('No NBN applications found with order status.')
            ->assertExitCode(0);

        // Assert no jobs were dispatched
        Queue::assertNothingPushed();
    }

    public function test_command_dispatches_each_application_separately(): void
    {
        Queue::fake();

        $nbnPlan = Plan::factory()->create(['type' => 'nbn']);

        $app1 = Application::factory()->create([
            'status' => ApplicationStatus::Order,
            'plan_id' => $nbnPlan->id,
        ]);

        $app2 = Application::factory()->create([
            'status' => ApplicationStatus::Order,
            'plan_id' => $nbnPlan->id,
        ]);

        // Run the command
        $this->artisan('applications:process-nbn-orders')
            ->assertExitCode(0);

        // Assert each application gets its own job
        Queue::assertPushed(ProcessNbnApplicationOrder::class, function ($job) use ($app1) {
            return $job->application->id === $app1->id;
        });

        Queue::assertPushed(ProcessNbnApplicationOrder::class, function ($job) use ($app2) {
            return $job->application->id === $app2->id;
        });
    }

    public function test_command_outputs_dispatched_application_ids(): void
    {
        Queue::fake();

        $nbnPlan = Plan::factory()->create(['type' => 'nbn']);

        $app = Application::factory()->create([
            'status' => ApplicationStatus::Order,
            'plan_id' => $nbnPlan->id,
        ]);

        // Run the command
        $this->artisan('applications:process-nbn-orders')
            ->expectsOutput("Dispatched application ID: {$app->id}")
            ->assertExitCode(0);
    }
}
