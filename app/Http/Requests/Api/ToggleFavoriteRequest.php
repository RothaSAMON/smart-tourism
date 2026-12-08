<?php

namespace App\Http\Requests\Api;

use App\Enums\FavoriteTypeEnum;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ToggleFavoriteRequest extends FormRequest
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
        $type = FavoriteTypeEnum::tryFrom((string) $this->input('type'));

        $idRules = ['required', 'integer', 'min:1'];

        if ($type !== null) {
            $idRules[] = Rule::exists($type->tableName(), 'id');
        }

        return [
            'type' => ['required', 'string', Rule::enum(FavoriteTypeEnum::class)],
            'id' => $idRules,
        ];
    }
}
