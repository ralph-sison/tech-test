<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ApplicationResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'customer_name' => trim("{$this->customer->first_name} {$this->customer->last_name}"),
            'address' => $this->formatAddress(),
            'plan_type' => $this->plan->type,
            'plan_name' => $this->plan->name,
            'state' => $this->state,
            'plan_monthly_cost' => $this->formatMonthlyCost(),
            'order_id' => $this->when(
                $this->status->value === 'complete',
                $this->order_id
            ),
        ];
    }

    /**
     * Format the full address.
     */
    protected function formatAddress(): string
    {
        $address = $this->address_1;

        if ($this->address_2) {
            $address .= ', ' . $this->address_2;
        }

        $address .= ', ' . $this->city . ', ' . $this->state . ' ' . $this->postcode;

        return $address;
    }

    /**
     * Format monthly cost from cents to dollar format.
     */
    protected function formatMonthlyCost(): string
    {
        return '$' . number_format($this->plan->monthly_cost / 100, 2);
    }
}
