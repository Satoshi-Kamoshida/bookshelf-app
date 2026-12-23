<?php

namespace Tests\Feature;

use App\Models\ReadingPlan;
use App\Models\User;
use App\Notifications\ReadingPlanReminder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class NotificationFeatureTest extends TestCase
{
    use RefreshDatabase;

    // テスト用の通知を作成する。
    private function createNotification(
        User $user,
        string $timing = 'three_days_before'
    ): DatabaseNotification {
        $plan = ReadingPlan::factory()
            ->for($user)
            ->create();

        Notification::send(
            $user,
            new ReadingPlanReminder($plan, $timing)
        );

        return $user->notifications()
            ->where('data->reading_plan_id', $plan->id)
            ->firstOrFail();
    }

    // 通知タイミングごとの期待値を提供する。
    public static function timingProvider(): array
    {
        return [
            'three_days_before' => [
                'three_days_before',
                '読書計画の期日まであと3日です',
                'の読書計画の期日が近づいています。',
            ],
            'on_due_date' => [
                'on_due_date',
                '本日は読書計画の期日です',
                'の読書計画は本日が期日です。',
            ],
            'three_days_after' => [
                'three_days_after',
                '読書計画の期日を3日過ぎています',
                'の読書計画の期日を過ぎています。',
            ],
        ];
    }

    // 未認証ユーザーは通知機能を利用できない。
    public function test_guest_cannot_access_notification_routes(): void
    {
        $user = User::factory()->create();
        $notification = $this->createNotification($user);

        $this->get(route('notifications.index'))
            ->assertRedirect(route('login'));

        $this->post(route('notifications.read', $notification->id))
            ->assertRedirect(route('login'));

        $this->assertNull($notification->fresh()->read_at);
    }

    // 自分の通知のみ作成日時の降順で取得できる。
    public function test_user_can_view_only_own_notifications(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        $older = $this->createNotification($user);
        $older->markAsRead();
        $older->forceFill([
            'created_at' => now()->subDays(2),
        ])->save();

        $newer = $this->createNotification($user);
        $newer->forceFill([
            'created_at' => now()->subDay(),
        ])->save();

        $this->createNotification($otherUser);

        $response = $this->actingAs($user)
            ->get(route('notifications.index'));

        $response->assertOk()
            ->assertViewIs('notifications.index')
            ->assertViewHas('notifications');

        $this->assertSame(
            [$newer->id, $older->id],
            $response->viewData('notifications')->modelKeys()
        );
    }

    // 通知が存在しない場合は空の一覧を表示する。
    public function test_user_can_view_empty_notification_list(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->get(route('notifications.index'));

        $response->assertOk()
            ->assertViewIs('notifications.index')
            ->assertSee('通知はありません。');

        $this->assertTrue(
            $response->viewData('notifications')->isEmpty()
        );
    }

    // 通知タイミングに応じた通知がDBに保存される。
    #[DataProvider('timingProvider')]
    public function test_reading_plan_reminder_is_stored_in_database(
        string $timing,
        string $title,
        string $bodySuffix
    ): void {
        $user = User::factory()->create();

        $plan = ReadingPlan::factory()
            ->for($user)
            ->create();

        Notification::send(
            $user,
            new ReadingPlanReminder($plan, $timing)
        );

        $notification = $user->notifications()->firstOrFail();

        $this->assertDatabaseCount('notifications', 1);

        $this->assertDatabaseHas('notifications', [
            'id' => $notification->id,
            'type' => ReadingPlanReminder::class,
            'notifiable_type' => $user->getMorphClass(),
            'notifiable_id' => $user->id,
            'read_at' => null,
        ]);

        $this->assertSame([
            'reading_plan_id' => $plan->id,
            'target_date' => $plan->target_date->toDateString(),
            'timing' => $timing,
            'title' => $title,
            'body' => "「{$plan->book->title}」".$bodySuffix,
        ], $notification->data);

        $this->assertSame(
            1,
            $user->unreadNotifications()->count()
        );
    }

    // 自分の通知を既読にできる。
    public function test_user_can_mark_own_notification_as_read(): void
    {
        $this->freezeTime();

        $user = User::factory()->create();

        $notification = $this->createNotification($user);
        $remaining = $this->createNotification($user);

        $this->actingAs($user)
            ->post(route('notifications.read', $notification->id))
            ->assertRedirect(route('notifications.index'))
            ->assertSessionHas(
                'success',
                '通知を既読にしました。'
            );

        $this->assertDatabaseHas('notifications', [
            'id' => $notification->id,
            'read_at' => now()->toDateTimeString(),
        ]);

        $this->assertNull($remaining->fresh()->read_at);

        $this->assertSame(
            1,
            $user->unreadNotifications()->count()
        );

        $this->assertSame(
            1,
            $user->readNotifications()->count()
        );

        $this->assertDatabaseCount('notifications', 2);

        $this->travelBack();
    }

    // 他人の通知を既読にすることはできない。
    public function test_user_cannot_mark_another_users_notification_as_read(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        $notification = $this->createNotification($otherUser);

        $original = $notification->fresh()->getAttributes();

        $this->actingAs($user)
            ->post(route('notifications.read', $notification->id))
            ->assertForbidden();

        $this->assertSame(
            $original,
            $notification->fresh()->getAttributes()
        );
    }

    // 既読済み通知の既読日時は変更されない。
    public function test_read_notification_preserves_original_read_at(): void
    {
        $this->freezeTime();

        $user = User::factory()->create();
        $notification = $this->createNotification($user);

        $this->actingAs($user)
            ->post(route('notifications.read', $notification->id))
            ->assertRedirect(route('notifications.index'));

        $original = $notification->fresh()->read_at->toDateTimeString();

        $this->travel(1)->minutes();

        $this->post(route('notifications.read', $notification->id))
            ->assertRedirect(route('notifications.index'));

        $this->assertSame(
            $original,
            $notification->fresh()->read_at->toDateTimeString()
        );

        $this->assertDatabaseCount('notifications', 1);

        $this->travelBack();
    }
}
