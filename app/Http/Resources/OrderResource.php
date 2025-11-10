<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderResource extends JsonResource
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
            'order_id' => $this->order_id,
            'region' => $this->region,
            'country' => $this->country,
            'item_type' => $this->item_type,
            'sales_channel' => $this->sales_channel,
            'order_priority' => $this->order_priority,
            'order_date' => optional($this->order_date)->toDateString(),
            'ship_date' => optional($this->ship_date)->toDateString(),
            'units_sold' => $this->units_sold,
            'unit_price' => $this->unit_price,
            'unit_cost' => $this->unit_cost,
            'total_revenue' => $this->total_revenue,
            'total_cost' => $this->total_cost,
            'total_profit' => $this->total_profit,
            'created_at' => optional($this->created_at)->toDateTimeString(),
            'updated_at' => optional($this->updated_at)->toDateTimeString(),
        ];
    }
}
