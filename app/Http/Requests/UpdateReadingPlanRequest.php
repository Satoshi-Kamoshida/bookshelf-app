<?php

namespace App\Http\Requests;

use App\Enums\ReadingPlanStatus;
use App\Models\ReadingPlan;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateReadingPlanRequest extends FormRequest
{
    // 読書計画の更新を認可する。
    public function authorize(): bool
    {
        $plan = $this->route('plan');

        return $plan instanceof ReadingPlan
            && $this->user()->can('update', $plan);
    }

    // 読書計画更新時のバリデーションルールを定義する。
    public function rules(): array
    {
        return [
            'target_date' => [
                'bail',
                'required',
                'date_format:Y-m-d',
                'after_or_equal:today',
            ],
        ];
    }

    // 期限切れ計画の復帰時に重複チェックを実施する。
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            /** @var ReadingPlan $plan */
            $plan = $this->route('plan');

            if ($plan->status !== ReadingPlanStatus::Expired) {
                return;
            }

            $exists = ReadingPlan::query()
                ->where('user_id', $plan->user_id)
                ->where('book_id', $plan->book_id)
                ->where('status', ReadingPlanStatus::InProgress->value)
                ->exists();

            if ($exists) {
                $validator->errors()->add(
                    'target_date',
                    'この書籍の読書中の計画が既に存在するため、期日を変更できません。'
                );
            }
        });
    }

    // バリデーションエラーメッセージを定義する。
    public function messages(): array
    {
        return [
            'target_date.required' => '期日を入力してください。',
            'target_date.date_format' => '期日はYYYY-MM-DD形式で入力してください。',
            'target_date.after_or_equal' => '期日は本日以降の日付を指定してください。',
        ];
    }
}
