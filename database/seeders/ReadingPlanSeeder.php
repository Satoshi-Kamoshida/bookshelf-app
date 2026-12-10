<?php

namespace Database\Seeders;

use App\Enums\ReadingPlanStatus;
use App\Models\Book;
use App\Models\ReadingPlan;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

class ReadingPlanSeeder extends Seeder
{
    // 読書計画の初期データを投入する。
    public function run(): void
    {
        $yamada = User::where('email', 'yamada@example.com')
            ->firstOrFail();

        $suzuki = User::where('email', 'suzuki@example.com')
            ->firstOrFail();

        $books = Book::orderBy('id')->take(6)->get();

        $plans = [
            // ID1：3日前リマインダー対象
            [
                'user_id' => $yamada->id,
                'book_id' => $books[0]->id,
                'target_date' => Carbon::today()->addDays(3),
                'status' => ReadingPlanStatus::InProgress,
                'completed_at' => null,
            ],

            // ID2：当日リマインダー対象
            [
                'user_id' => $yamada->id,
                'book_id' => $books[1]->id,
                'target_date' => Carbon::today(),
                'status' => ReadingPlanStatus::InProgress,
                'completed_at' => null,
            ],

            // ID3：Auto-expire・再エンゲージメント対象
            [
                'user_id' => $yamada->id,
                'book_id' => $books[2]->id,
                'target_date' => Carbon::today()->subDays(3),
                'status' => ReadingPlanStatus::InProgress,
                'completed_at' => null,
            ],

            // ID4：リマインダー対象外
            [
                'user_id' => $yamada->id,
                'book_id' => $books[3]->id,
                'target_date' => Carbon::today()->addDays(7),
                'status' => ReadingPlanStatus::InProgress,
                'completed_at' => null,
            ],

            // ID5：読了済み
            [
                'user_id' => $yamada->id,
                'book_id' => $books[4]->id,
                'target_date' => Carbon::today()->subDays(10),
                'status' => ReadingPlanStatus::Completed,
                'completed_at' => Carbon::today()->subDays(5),
            ],

            // ID6：他ユーザー認可テスト用
            [
                'user_id' => $suzuki->id,
                'book_id' => $books[5]->id,
                'target_date' => Carbon::today()->addDays(5),
                'status' => ReadingPlanStatus::InProgress,
                'completed_at' => null,
            ],
        ];

        foreach ($plans as $plan) {
            ReadingPlan::create($plan);
        }
    }
}
