<?php

namespace App\Console\Commands;

use App\Enums\ReadingPlanStatus;
use App\Models\ReadingPlan;
use App\Models\User;
use App\Notifications\ReadingPlanReminder;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

class ProcessReadingPlans extends Command
{
    protected $signature = 'reading-plans:process';

    protected $description = '読書計画の期限切れ更新とリマインダー通知を行う';

    // 読書計画の日次バッチ処理を実行する。
    public function handle(): int
    {
        $today = today();

        $plans = ReadingPlan::query()
            ->where(function ($query) use ($today) {
                $query->where('status', ReadingPlanStatus::InProgress->value)
                    ->whereDate('target_date', '<=', $today->copy()->addDays(3)->toDateString());
            })
            ->orWhere(function ($query) use ($today) {
                $query->where('status', ReadingPlanStatus::Expired->value)
                    ->whereDate('target_date', '=', $today->copy()->subDays(3)->toDateString());
            })
            ->get();

        $expiredCount = 0;
        $notificationCount = 0;

        foreach ($plans as $plan) {
            $result = $this->processPlan($plan, $today);

            $expiredCount += (int) $result['expired'];
            $notificationCount += (int) $result['notified'];
        }

        $this->info("期限切れ更新件数：{$expiredCount}件");
        $this->info("通知送信件数：{$notificationCount}件");

        return self::SUCCESS;
    }

    // 読書計画単位でトランザクション処理を行う。
    private function processPlan(ReadingPlan $plan, Carbon $today): array
    {
        return DB::transaction(function () use ($plan, $today): array {
            $user = User::query()
                ->lockForUpdate()
                ->find($plan->user_id);

            if ($user === null) {
                return ['expired' => false, 'notified' => false];
            }

            $lockedPlan = ReadingPlan::query()
                ->lockForUpdate()
                ->find($plan->id);

            if ($lockedPlan === null) {
                return ['expired' => false, 'notified' => false];
            }

            $expired = $this->expirePlan($lockedPlan, $today);

            $timing = $this->resolveTiming($lockedPlan, $today);

            $notified = $timing !== null
                && $this->sendReminder($user, $lockedPlan, $timing);

            return [
                'expired' => $expired,
                'notified' => $notified,
            ];
        });
    }

    // 期日を経過した読書中の計画を期限切れに変更する。
    private function expirePlan(ReadingPlan $plan, Carbon $today): bool
    {
        if (
            $plan->status !== ReadingPlanStatus::InProgress
            || $plan->target_date->toDateString() >= $today->toDateString()
        ) {
            return false;
        }

        $plan->status = ReadingPlanStatus::Expired;
        $plan->save();

        return true;
    }

    // 読書計画の通知タイミングを判定する。
    private function resolveTiming(ReadingPlan $plan, Carbon $today): ?string
    {
        $targetDate = $plan->target_date->toDateString();

        return match (true) {
            $plan->status === ReadingPlanStatus::InProgress
                && $targetDate === $today->copy()->addDays(3)->toDateString() => 'three_days_before',

            $plan->status === ReadingPlanStatus::InProgress
                && $targetDate === $today->toDateString() => 'on_due_date',

            $plan->status === ReadingPlanStatus::Expired
                && $targetDate === $today->copy()->subDays(3)->toDateString() => 'three_days_after',

            default => null,
        };
    }

    // 重複通知を防止し、未送信のリマインダーを送信する。
    private function sendReminder(
        User $user,
        ReadingPlan $plan,
        string $timing
    ): bool {
        $exists = $user->notifications()
            ->where('type', ReadingPlanReminder::class)
            ->where('data->reading_plan_id', $plan->id)
            ->where('data->target_date', $plan->target_date->toDateString())
            ->where('data->timing', $timing)
            ->exists();

        if ($exists) {
            return false;
        }

        $plan->load('book');

        Notification::send(
            $user,
            new ReadingPlanReminder($plan, $timing)
        );

        return true;
    }
}
