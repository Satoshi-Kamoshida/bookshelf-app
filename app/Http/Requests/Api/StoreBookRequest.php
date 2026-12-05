<?php

namespace App\Http\Requests\Api;

use App\Http\Requests\StoreBookRequest as BaseStoreBookRequest;
use Illuminate\Contracts\Validation\ValidationRule;

class StoreBookRequest extends BaseStoreBookRequest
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
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'user_id' => [
                'required',
                'integer',
                'exists:users,id',
            ],
        ]);
    }
}
