<?php

namespace App\Http\Requests;

use App\Enums\ReadingPlanStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreReadingPlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    // 読書計画登録時のバリデーションルール
    public function rules(): array
    {
        return [
            'book_id' => [
                'bail',
                'required',
                'integer',
                'exists:books,id',
                Rule::unique('reading_plans', 'book_id')
                    ->where('user_id', $this->user()->id)
                    ->where('status', ReadingPlanStatus::InProgress->value),
            ],
            'target_date' => [
                'bail',
                'required',
                'date_format:Y-m-d',
                'after_or_equal:today',
            ],
        ];
    }

    // バリデーションエラーメッセージ
    public function messages(): array
    {
        return [
            'book_id.required' => '書籍を選択してください。',
            'book_id.integer' => '書籍IDは整数で指定してください。',
            'book_id.exists' => '選択された書籍が存在しません。',
            'book_id.unique' => 'この書籍の読書中の計画は既に存在します。',
            'target_date.required' => '期日を入力してください。',
            'target_date.date_format' => '期日はYYYY-MM-DD形式で入力してください。',
            'target_date.after_or_equal' => '期日は本日以降の日付を指定してください。',
        ];
    }
}
