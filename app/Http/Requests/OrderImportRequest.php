<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class OrderImportRequest extends FormRequest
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
        return [
            'file' => 'required|file|mimetypes:text/plain,text/csv,application/csv,application/vnd.ms-excel,text/x-csv,text/comma-separated-values',
        ];
    }
}
