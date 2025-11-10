<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateOrderRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $order = $this->route('order');

        return [
            'region' => 'required|string|max:255',
            'country' => 'required|string|max:255',
            'item_type' => 'required|string|max:255',
            'sales_channel' => 'required|string|max:255',
            'order_priority' => 'required|string|size:1',
            'order_date' => 'nullable|date',
            'order_id' => [
                'required',
                'integer',
                'min:1',
                Rule::unique('orders', 'order_id')->ignore($order?->id),
            ],
            'ship_date' => 'nullable|date',
            'units_sold' => 'required|integer|min:0',
            'unit_price' => 'required|numeric|min:0',
            'unit_cost' => 'required|numeric|min:0',
            'total_revenue' => 'required|numeric|min:0',
            'total_cost' => 'required|numeric|min:0',
            'total_profit' => 'required|numeric',
        ];
    }
}
