<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePostRequest extends FormRequest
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
            'province_id' => ['nullable', 'integer', 'exists:provinces,id'],
            'attraction_id' => ['nullable', 'integer', 'exists:attractions,id'],
            'caption' => ['sometimes', 'required', 'string', 'max:5000'],
            'hashtags' => ['nullable', 'array', 'max:20'],
            'hashtags.*' => ['string', 'max:50'],
            'images' => ['nullable', 'array', 'max:10'],
            'images.*' => ['image', 'max:4096'],
            'status' => ['sometimes', 'required', Rule::in(['active', 'hidden'])],
        ];
    }
}
