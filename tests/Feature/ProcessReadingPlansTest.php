<?php

namespace Tests\Feature;

use App\Enums\ReadingPlanStatus;
use App\Models\ReadingPlan;
use App\Models\User;
use App\Notifications\ReadingPlanReminder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ProcessReadingPlansTest extends TestCase
{
    use RefreshDatabase;

    // テスト用の読書計画を作成する。
    private function createPlan(
        User $user,
        int $days,
        ReadingPlanStatus $status = ReadingPlanStatus::InProgress
    ): ReadingPlan {
        return ReadingPlan::factory()->for($user)->create([
            'target_date' => today()->addDays($days)->toDateString(),
            'status' => $status,
            'completed_at' => $status === ReadingPlanStatus::Completed
                ? now()
                : null,
        ]);
    }

    // 通知タイミングごとのテストデータを定義する。
    public static function reminderProvider(): array
    {
        return [
            'three days before' => [
                3,
                ReadingPlanStatus::InProgress,
                'three_days_before',
            ],
            'on due date' => [
                0,
                ReadingPlanStatus::InProgress,
                'on_due_date',
            ],
            'three days after' => [
                -3,
                ReadingPlanStatus::Expired,
                'three_days_after',
            ],
        ];
    }

    // 期日を経過した読書中の計画のみ期限切れに更新されること。
    public function test_overdue_plans_are_expired(): void
    {
        $this->freezeTime();

        $user = User::factory()->create();

        $overdue = $this->createPlan($user, -1);
        $dueToday = $this->createPlan($user, 0);
        $future = $this->createPlan($user, 7);
        $completed = $this->createPlan(
            $user,
            -5,
            ReadingPlanStatus::Completed
        );
        $expired = $this->createPlan(
            $user,
            -5,
            ReadingPlanStatus::Expired
        );

        $this->artisan('reading-plans:process')
            ->expectsOutput('期限切れ更新件数：1件')
            ->assertExitCode(0);

        $this->assertSame(
            ReadingPlanStatus::Expired,
            $overdue->fresh()->status
        );

        $this->assertSame(
            ReadingPlanStatus::InProgress,
            $dueToday->fresh()->status
        );

        $this->assertSame(
            ReadingPlanStatus::InProgress,
            $future->fresh()->status
        );

        $this->assertSame(
            ReadingPlanStatus::Completed,
            $completed->fresh()->status
        );

        $this->assertSame(
            ReadingPlanStatus::Expired,
            $expired->fresh()->status
        );

        $this->assertNull($overdue->fresh()->completed_at);
        $this->assertNotNull($completed->fresh()->completed_at);

        $this->travelBack();
    }

    // 期日に応じたリマインダー通知が保存されること。
    #[DataProvider('reminderProvider')]
    public function test_reminder_is_sent_at_correct_timing(
        int $days,
        ReadingPlanStatus $expectedStatus,
        string $timing
    ): void {
        $this->freezeTime();

        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        $plan = $this->createPlan($user, $days);

        $this->artisan('reading-plans:process')
            ->expectsOutput('通知送信件数：1件')
            ->assertExitCode(0);

        $this->assertSame(
            $expectedStatus,
            $plan->fresh()->status
        );

        $this->assertDatabaseCount('notifications', 1);

        $notification = $user->notifications()->firstOrFail();

        $this->assertSame(
            ReadingPlanReminder::class,
            $notification->type
        );

        $this->assertSame(
            $plan->id,
            $notification->data['reading_plan_id']
        );

        $this->assertSame(
            $plan->target_date->toDateString(),
            $notification->data['target_date']
        );

        $this->assertSame(
            $timing,
            $notification->data['timing']
        );

        $this->assertNull($notification->read_at);
        $this->assertSame(0, $otherUser->notifications()->count());

        $this->travelBack();
    }

    // 通知対象外の読書計画には通知されないこと。
    public function test_reminders_are_not_sent_for_ineligible_plans(): void
    {
        $this->freezeTime();

        $user = User::factory()->create();

        foreach ([7, 2, 1, -1, -2, -4] as $days) {
            $this->createPlan($user, $days);
        }

        foreach ([3, 0, -3] as $days) {
            $this->createPlan(
                $user,
                $days,
                ReadingPlanStatus::Completed
            );
        }

        $this->createPlan(
            $user,
            -4,
            ReadingPlanStatus::Expired
        );

        $this->artisan('reading-plans:process')
            ->expectsOutput('通知送信件数：0件')
            ->assertExitCode(0);

        $this->assertDatabaseCount('notifications', 0);

        $this->travelBack();
    }

    // バッチを再実行しても通知が重複しないこと。
    public function test_duplicate_reminders_are_prevented(): void
    {
        $this->freezeTime();

        $user = User::factory()->create();

        $this->createPlan($user, 3);
        $this->createPlan($user, 0);
        $this->createPlan($user, -3);

        $this->artisan('reading-plans:process')
            ->expectsOutput('期限切れ更新件数：1件')
            ->expectsOutput('通知送信件数：3件')
            ->assertExitCode(0);

        $this->assertDatabaseCount('notifications', 3);

        $user->notifications()->firstOrFail()->markAsRead();

        $this->artisan('reading-plans:process')
            ->expectsOutput('期限切れ更新件数：0件')
            ->expectsOutput('通知送信件数：0件')
            ->assertExitCode(0);

        $this->assertDatabaseCount('notifications', 3);
        $this->assertSame(1, $user->readNotifications()->count());
        $this->assertSame(2, $user->unreadNotifications()->count());

        $this->travelBack();
    }

    // 期日変更後は新しい期日に対して通知されること。
    public function test_reminder_is_sent_after_target_date_changes(): void
    {
        $this->freezeTime();

        $user = User::factory()->create();
        $plan = $this->createPlan($user, 3);

        $originalDate = $plan->target_date->toDateString();

        $this->artisan('reading-plans:process')
            ->assertExitCode(0);

        $this->assertDatabaseCount('notifications', 1);

        $newDate = today()->addDays(4)->toDateString();

        $plan->update([
            'target_date' => $newDate,
        ]);

        $this->travel(1)->days();

        $this->artisan('reading-plans:process')
            ->expectsOutput('通知送信件数：1件')
            ->assertExitCode(0);

        $this->assertDatabaseCount('notifications', 2);

        $notifications = $user->notifications()
            ->where('data->reading_plan_id', $plan->id)
            ->where('data->timing', 'three_days_before')
            ->get();

        $this->assertCount(2, $notifications);

        $this->assertEqualsCanonicalizing(
            [$originalDate, $newDate],
            $notifications->pluck('data.target_date')->all()
        );

        $this->travelBack();
    }
}
