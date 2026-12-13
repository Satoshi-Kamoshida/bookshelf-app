<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class SearchBookByIsbnRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    // ルートパラメータのISBNをバリデーション対象に追加する。
    protected function prepareForValidation(): void
    {
        $this->merge([
            'isbn' => $this->route('isbn'),
        ]);
    }

    // ISBN検索時のバリデーションルールを定義する。
    public function rules(): array
    {
        return [
            'isbn' => ['bail', 'required', 'string', 'regex:/^[0-9]{13}$/D'],
        ];
    }

    // バリデーションエラーメッセージを定義する。
    public function messages(): array
    {
        return [
            'isbn.required' => 'ISBNを入力してください。',
            'isbn.string' => 'ISBNは半角数字13桁で入力してください。',
            'isbn.regex' => 'ISBNは半角数字13桁で入力してください。',
        ];
    }

    // バリデーション失敗時にJSONレスポンスを返却する。
    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(
            response()->json([
                'error' => $validator->errors()->first(),
            ], 422)
        );
    }
}
