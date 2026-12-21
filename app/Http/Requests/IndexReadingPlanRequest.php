<?php

namespace App\Http\Requests;

use App\Enums\ReadingPlanStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexReadingPlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    // 状態絞り込みのバリデーションルール
    public function rules(): array
    {
        return [
            'status' => [
                'nullable',
                Rule::enum(ReadingPlanStatus::class),
            ],
        ];
    }

    // バリデーションエラーメッセージ
    public function messages(): array
    {
        return [
            'status.enum' => '正しい状態を指定してください。',
        ];
    }

    // バリデーション失敗時のリダイレクト先を指定する。
    protected function getRedirectUrl(): string
    {
        return route('reading-plans.index');
    }
}
