<?php

namespace Tests\Feature;

use App\Enums\ApplicationStatus;
use App\Models\Application;
use App\Models\Customer;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApplicationApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthenticated_users_cannot_access_applications_endpoint(): void
    {
        $response = $this->getJson('/api/applications');

        $response->assertStatus(403);
    }

    public function test_authenticated_users_can_list_applications(): void
    {
        $user = User::factory()->create();
        Application::factory()->count(3)->create();

        $response = $this->actingAs($user)->getJson('/api/applications');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'data' => [
                    '*' => [
                        'id',
                        'customer_name',
                        'address',
                        'plan_type',
                        'plan_name',
                        'state',
                        'plan_monthly_cost',
                    ],
                ],
                'links',
                'meta',
            ]);
    }

    public function test_applications_are_paginated(): void
    {
        $user = User::factory()->create();
        Application::factory()->count(20)->create();

        $response = $this->actingAs($user)->getJson('/api/applications');

        $response->assertStatus(200)
            ->assertJsonCount(15, 'data')
            ->assertJsonStructure([
                'links' => ['first', 'last', 'prev', 'next'],
                'meta' => ['current_page', 'last_page', 'per_page', 'total'],
            ]);
    }

    public function test_applications_are_ordered_by_oldest_first(): void
    {
        $user = User::factory()->create();

        $newest = Application::factory()->create(['created_at' => now()]);
        $middle = Application::factory()->create(['created_at' => now()->subDay()]);
        $oldest = Application::factory()->create(['created_at' => now()->subDays(2)]);

        $response = $this->actingAs($user)->getJson('/api/applications');

        $response->assertStatus(200);

        $data = $response->json('data');
        $this->assertEquals($oldest->id, $data[0]['id']);
        $this->assertEquals($middle->id, $data[1]['id']);
        $this->assertEquals($newest->id, $data[2]['id']);
    }

    public function test_can_filter_applications_by_nbn_plan_type(): void
    {
        $user = User::factory()->create();

        $nbnPlan = Plan::factory()->create(['type' => 'nbn']);
        $opticommPlan = Plan::factory()->create(['type' => 'opticomm']);
        $mobilePlan = Plan::factory()->create(['type' => 'mobile']);

        Application::factory()->create(['plan_id' => $nbnPlan->id]);
        Application::factory()->create(['plan_id' => $nbnPlan->id]);
        Application::factory()->create(['plan_id' => $opticommPlan->id]);
        Application::factory()->create(['plan_id' => $mobilePlan->id]);

        $response = $this->actingAs($user)->getJson('/api/applications?plan_type=nbn');

        $response->assertStatus(200)
            ->assertJsonCount(2, 'data');

        $data = $response->json('data');
        $this->assertEquals('nbn', $data[0]['plan_type']);
        $this->assertEquals('nbn', $data[1]['plan_type']);
    }

    public function test_can_filter_applications_by_opticomm_plan_type(): void
    {
        $user = User::factory()->create();

        $nbnPlan = Plan::factory()->create(['type' => 'nbn']);
        $opticommPlan = Plan::factory()->create(['type' => 'opticomm']);

        Application::factory()->create(['plan_id' => $nbnPlan->id]);
        Application::factory()->create(['plan_id' => $opticommPlan->id]);

        $response = $this->actingAs($user)->getJson('/api/applications?plan_type=opticomm');

        $response->assertStatus(200)
            ->assertJsonCount(1, 'data');

        $data = $response->json('data');
        $this->assertEquals('opticomm', $data[0]['plan_type']);
    }

    public function test_can_filter_applications_by_mobile_plan_type(): void
    {
        $user = User::factory()->create();

        $nbnPlan = Plan::factory()->create(['type' => 'nbn']);
        $mobilePlan = Plan::factory()->create(['type' => 'mobile']);

        Application::factory()->create(['plan_id' => $nbnPlan->id]);
        Application::factory()->create(['plan_id' => $mobilePlan->id]);

        $response = $this->actingAs($user)->getJson('/api/applications?plan_type=mobile');

        $response->assertStatus(200)
            ->assertJsonCount(1, 'data');

        $data = $response->json('data');
        $this->assertEquals('mobile', $data[0]['plan_type']);
    }

    public function test_filtering_with_no_plan_type_returns_all_applications(): void
    {
        $user = User::factory()->create();

        $nbnPlan = Plan::factory()->create(['type' => 'nbn']);
        $opticommPlan = Plan::factory()->create(['type' => 'opticomm']);
        $mobilePlan = Plan::factory()->create(['type' => 'mobile']);

        Application::factory()->create(['plan_id' => $nbnPlan->id]);
        Application::factory()->create(['plan_id' => $opticommPlan->id]);
        Application::factory()->create(['plan_id' => $mobilePlan->id]);

        $response = $this->actingAs($user)->getJson('/api/applications');

        $response->assertStatus(200)
            ->assertJsonCount(3, 'data');
    }

    public function test_invalid_plan_type_returns_validation_error(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->getJson('/api/applications?plan_type=invalid');

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['plan_type']);
    }

    public function test_monthly_cost_is_displayed_in_dollar_format(): void
    {
        $user = User::factory()->create();

        $plan = Plan::factory()->create(['monthly_cost' => 5999]); // $59.99
        Application::factory()->create(['plan_id' => $plan->id]);

        $response = $this->actingAs($user)->getJson('/api/applications');

        $response->assertStatus(200);

        $data = $response->json('data.0');
        $this->assertEquals('$59.99', $data['plan_monthly_cost']);
    }

    public function test_order_id_is_shown_only_for_complete_status(): void
    {
        $user = User::factory()->create();

        $completeApp = Application::factory()->create([
            'status' => ApplicationStatus::Complete,
            'order_id' => 'ORD123456',
        ]);

        $response = $this->actingAs($user)->getJson('/api/applications');

        $response->assertStatus(200);

        $data = $response->json('data.0');
        $this->assertArrayHasKey('order_id', $data);
        $this->assertEquals('ORD123456', $data['order_id']);
    }

    public function test_order_id_is_not_shown_for_non_complete_status(): void
    {
        $user = User::factory()->create();

        $prelimApp = Application::factory()->create([
            'status' => ApplicationStatus::Prelim,
            'order_id' => 'ORD123456',
        ]);

        $response = $this->actingAs($user)->getJson('/api/applications');

        $response->assertStatus(200);

        $data = $response->json('data.0');
        $this->assertArrayNotHasKey('order_id', $data);
    }

    public function test_customer_full_name_is_properly_formatted(): void
    {
        $user = User::factory()->create();

        $customer = Customer::factory()->create([
            'first_name' => 'John',
            'last_name' => 'Doe',
        ]);

        Application::factory()->create(['customer_id' => $customer->id]);

        $response = $this->actingAs($user)->getJson('/api/applications');

        $response->assertStatus(200);

        $data = $response->json('data.0');
        $this->assertEquals('John Doe', $data['customer_name']);
    }

    public function test_address_is_properly_formatted_with_address_2(): void
    {
        $user = User::factory()->create();

        $application = Application::factory()->create([
            'address_1' => '123 Main St',
            'address_2' => 'Unit 5',
            'city' => 'Melbourne',
            'state' => 'VIC',
            'postcode' => '3000',
        ]);

        $response = $this->actingAs($user)->getJson('/api/applications');

        $response->assertStatus(200);

        $data = $response->json('data.0');
        $this->assertEquals('123 Main St, Unit 5, Melbourne, VIC 3000', $data['address']);
    }

    public function test_address_is_properly_formatted_without_address_2(): void
    {
        $user = User::factory()->create();

        $application = Application::factory()->create([
            'address_1' => '456 High St',
            'address_2' => null,
            'city' => 'Sydney',
            'state' => 'NSW',
            'postcode' => '2000',
        ]);

        $response = $this->actingAs($user)->getJson('/api/applications');

        $response->assertStatus(200);

        $data = $response->json('data.0');
        $this->assertEquals('456 High St, Sydney, NSW 2000', $data['address']);
    }

    public function test_response_includes_all_required_fields(): void
    {
        $user = User::factory()->create();

        $customer = Customer::factory()->create([
            'first_name' => 'Jane',
            'last_name' => 'Smith',
        ]);

        $plan = Plan::factory()->create([
            'name' => 'Premium NBN 100',
            'type' => 'nbn',
            'monthly_cost' => 8900, // $89.00
        ]);

        $application = Application::factory()->create([
            'customer_id' => $customer->id,
            'plan_id' => $plan->id,
            'status' => ApplicationStatus::Complete,
            'order_id' => 'ORD999888',
            'address_1' => '789 Park Ave',
            'address_2' => 'Suite 100',
            'city' => 'Brisbane',
            'state' => 'QLD',
            'postcode' => '4000',
        ]);

        $response = $this->actingAs($user)->getJson('/api/applications');

        $response->assertStatus(200)
            ->assertJsonFragment([
                'id' => $application->id,
                'customer_name' => 'Jane Smith',
                'address' => '789 Park Ave, Suite 100, Brisbane, QLD 4000',
                'plan_type' => 'nbn',
                'plan_name' => 'Premium NBN 100',
                'state' => 'QLD',
                'plan_monthly_cost' => '$89.00',
                'order_id' => 'ORD999888',
            ]);
    }
}
