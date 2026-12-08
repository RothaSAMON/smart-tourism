<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GenerateItineraryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'prompt' => ['required_without:province_id', 'nullable', 'string', 'min:3', 'max:1000'],
            'province_id' => [
                'required_without:prompt',
                'nullable',
                'integer',
                Rule::exists('provinces', 'id')->where('status', 'active'),
            ],
            'total_days' => ['nullable', 'integer', 'min:1', 'max:14'],
            'budget' => ['nullable', 'numeric', 'min:0'],
            'interests' => ['nullable', 'array', 'max:10'],
            'interests.*' => ['string', 'max:100'],
            'travel_style' => ['nullable', 'string', Rule::in(['relaxed', 'balanced', 'packed'])],
            'notes' => ['nullable', 'string', 'max:500'],
            'save' => ['nullable', 'boolean'],
        ];
    }
}
