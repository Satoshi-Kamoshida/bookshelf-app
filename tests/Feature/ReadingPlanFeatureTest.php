<?php

namespace Tests\Feature;

use App\Enums\ReadingPlanStatus;
use App\Models\Book;
use App\Models\ReadingPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ReadingPlanFeatureTest extends TestCase
{
    use RefreshDatabase;

    // テスト用の読書計画を作成する。
    private function createPlan(
        User $user,
        ReadingPlanStatus $status = ReadingPlanStatus::InProgress,
        ?Book $book = null
    ): ReadingPlan {
        return ReadingPlan::factory()->create([
            'user_id' => $user->id,
            'book_id' => ($book ?? Book::factory()->create())->id,
            'status' => $status,
            'target_date' => $status === ReadingPlanStatus::InProgress
                ? today()->addDays(7)->toDateString()
                : today()->subDays(7)->toDateString(),
            'completed_at' => $status === ReadingPlanStatus::Completed
                ? now()->subDays(3)
                : null,
        ]);
    }

    // 全ステータスのテストデータを返す。
    public static function statusProvider(): array
    {
        return [
            'in_progress' => [ReadingPlanStatus::InProgress],
            'completed' => [ReadingPlanStatus::Completed],
            'expired' => [ReadingPlanStatus::Expired],
        ];
    }

    // 未認証ユーザーは読書計画機能を利用できない。
    public function test_guest_cannot_access_reading_plan_routes(): void
    {
        $user = User::factory()->create();
        $plan = $this->createPlan($user);

        $this->get(route('reading-plans.index'))
            ->assertRedirect(route('login'));

        $this->get(route('reading-plans.create'))
            ->assertRedirect(route('login'));

        $this->post(route('reading-plans.store'))
            ->assertRedirect(route('login'));

        $this->get(route('reading-plans.edit', $plan))
            ->assertRedirect(route('login'));

        $this->put(route('reading-plans.update', $plan))
            ->assertRedirect(route('login'));

        $this->post(route('reading-plans.complete', $plan))
            ->assertRedirect(route('login'));

        $this->delete(route('reading-plans.destroy', $plan))
            ->assertRedirect(route('login'));

        $this->assertDatabaseCount('reading_plans', 1);
    }

    // 自分の読書計画のみ一覧に表示される。
    public function test_user_can_view_only_own_reading_plans(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        $ownPlan = $this->createPlan($user);
        $this->createPlan($otherUser);

        $response = $this->actingAs($user)
            ->get(route('reading-plans.index'));

        $response->assertOk()
            ->assertViewIs('reading-plans.index');

        $this->assertSame(
            [$ownPlan->id],
            $response->viewData('readingPlans')->modelKeys()
        );
    }

    // ステータスによる絞り込みができる。
    #[DataProvider('statusProvider')]
    public function test_reading_plans_can_be_filtered_by_status(
        ReadingPlanStatus $status
    ): void {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        $expectedPlan = $this->createPlan($user, $status);

        foreach (ReadingPlanStatus::cases() as $otherStatus) {
            if ($otherStatus !== $status) {
                $this->createPlan($user, $otherStatus);
            }
        }

        $this->createPlan($otherUser, $status);

        $response = $this->actingAs($user)
            ->get(route('reading-plans.index', [
                'status' => $status->value,
            ]));

        $response->assertOk()
            ->assertViewHas('currentStatus', $status->value);

        $this->assertSame(
            [$expectedPlan->id],
            $response->viewData('readingPlans')->modelKeys()
        );
    }

    // 作成画面で全ユーザーの登録書籍を取得できる。
    public function test_user_can_view_create_page(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        $ownBook = Book::factory()->create([
            'user_id' => $user->id,
        ]);

        $otherBook = Book::factory()->create([
            'user_id' => $otherUser->id,
        ]);

        $response = $this->actingAs($user)
            ->get(route('reading-plans.create'));

        $response->assertOk()
            ->assertViewIs('reading-plans.create');

        $this->assertEqualsCanonicalizing(
            [$ownBook->id, $otherBook->id],
            $response->viewData('books')->modelKeys()
        );
    }

    // 読書計画を正常に登録できる。
    public function test_user_can_store_reading_plan(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $book = Book::factory()->create();

        $targetDate = today()->toDateString();

        $this->actingAs($user)
            ->post(route('reading-plans.store'), [
                'book_id' => $book->id,
                'target_date' => $targetDate,
                'user_id' => $otherUser->id,
                'status' => ReadingPlanStatus::Completed->value,
                'completed_at' => now()->toDateTimeString(),
            ])
            ->assertRedirect(route('reading-plans.index'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', '読書計画を登録しました。');

        $this->assertDatabaseHas('reading_plans', [
            'user_id' => $user->id,
            'book_id' => $book->id,
            'status' => ReadingPlanStatus::InProgress->value,
            'completed_at' => null,
        ]);

        $this->assertDatabaseCount('reading_plans', 1);

        $plan = ReadingPlan::firstOrFail();

        $this->assertSame(
            $targetDate,
            $plan->target_date->toDateString()
        );
    }

    // 不正な入力値では読書計画を登録できない。
    public function test_store_validation(): void
    {
        $user = User::factory()->create();
        $book = Book::factory()->create();

        $this->actingAs($user);

        // 必須項目の未入力
        $this->from(route('reading-plans.create'))
            ->post(route('reading-plans.store'), [])
            ->assertRedirect(route('reading-plans.create'))
            ->assertSessionHasErrors(['book_id', 'target_date']);

        // 存在しない書籍・過去の期日
        $this->from(route('reading-plans.create'))
            ->post(route('reading-plans.store'), [
                'book_id' => 999999,
                'target_date' => today()->subDay()->toDateString(),
            ])
            ->assertRedirect(route('reading-plans.create'))
            ->assertSessionHasErrors(['book_id', 'target_date']);

        // 不正な日付形式
        $this->from(route('reading-plans.create'))
            ->post(route('reading-plans.store'), [
                'book_id' => $book->id,
                'target_date' => '2099/12/31',
            ])
            ->assertRedirect(route('reading-plans.create'))
            ->assertSessionHasErrors('target_date');

        $this->assertDatabaseCount('reading_plans', 0);
    }

    // 所有者は編集画面を表示できる。
    public function test_owner_can_view_edit_page(): void
    {
        $user = User::factory()->create();
        $plan = $this->createPlan($user);

        $response = $this->actingAs($user)
            ->get(route('reading-plans.edit', $plan));

        $response->assertOk()
            ->assertViewIs('reading-plans.edit');

        $this->assertTrue(
            $response->viewData('readingPlan')->is($plan)
        );
    }

    // 所有者は期日を正常に更新できる。
    public function test_owner_can_update_target_date(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $otherBook = Book::factory()->create();

        $plan = $this->createPlan($user);
        $targetDate = today()->addDays(14)->toDateString();

        $this->actingAs($user)
            ->put(route('reading-plans.update', $plan), [
                'target_date' => $targetDate,
                'user_id' => $otherUser->id,
                'book_id' => $otherBook->id,
                'status' => ReadingPlanStatus::Completed->value,
                'completed_at' => now()->toDateTimeString(),
            ])
            ->assertRedirect(route('reading-plans.index'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', '読書計画を更新しました。');

        $this->assertDatabaseHas('reading_plans', [
            'id' => $plan->id,
            'user_id' => $user->id,
            'book_id' => $plan->book_id,
            'status' => ReadingPlanStatus::InProgress->value,
            'completed_at' => null,
        ]);

        $this->assertSame(
            $targetDate,
            $plan->fresh()->target_date->toDateString()
        );
    }

    // 不正な期日では更新できない。
    public function test_update_validation(): void
    {
        $user = User::factory()->create();
        $plan = $this->createPlan($user);

        $original = $plan->fresh()->getAttributes();

        $this->actingAs($user);

        // 必須項目の未入力
        $this->from(route('reading-plans.edit', $plan))
            ->put(route('reading-plans.update', $plan), [])
            ->assertRedirect(route('reading-plans.edit', $plan))
            ->assertSessionHasErrors('target_date');

        // 過去の期日
        $this->from(route('reading-plans.edit', $plan))
            ->put(route('reading-plans.update', $plan), [
                'target_date' => today()->subDay()->toDateString(),
            ])
            ->assertRedirect(route('reading-plans.edit', $plan))
            ->assertSessionHasErrors('target_date');

        // 不正な日付形式
        $this->from(route('reading-plans.edit', $plan))
            ->put(route('reading-plans.update', $plan), [
                'target_date' => '2099/12/31',
            ])
            ->assertRedirect(route('reading-plans.edit', $plan))
            ->assertSessionHasErrors('target_date');

        $this->assertSame(
            $original,
            $plan->fresh()->getAttributes()
        );
    }

    // 読書中の計画を読了に変更できる。
    public function test_owner_can_complete_reading_plan(): void
    {
        $this->freezeTime();

        $user = User::factory()->create();
        $plan = $this->createPlan($user);

        $this->actingAs($user)
            ->post(route('reading-plans.complete', $plan))
            ->assertRedirect(route('reading-plans.index'))
            ->assertSessionHas('success', '読書計画を読了しました。');

        $this->assertDatabaseHas('reading_plans', [
            'id' => $plan->id,
            'user_id' => $user->id,
            'book_id' => $plan->book_id,
            'status' => ReadingPlanStatus::Completed->value,
            'completed_at' => now()->toDateTimeString(),
        ]);

        $this->assertSame(
            $plan->target_date->toDateString(),
            $plan->fresh()->target_date->toDateString()
        );

        $this->travelBack();
    }

    // 所有者は全ステータスの計画を削除できる。
    #[DataProvider('statusProvider')]
    public function test_owner_can_delete_reading_plan(
        ReadingPlanStatus $status
    ): void {
        $user = User::factory()->create();
        $plan = $this->createPlan($user, $status);
        $remainingPlan = $this->createPlan($user);

        $this->actingAs($user)
            ->delete(route('reading-plans.destroy', $plan))
            ->assertRedirect(route('reading-plans.index'))
            ->assertSessionHas('success', '読書計画を削除しました。');

        $this->assertDatabaseMissing('reading_plans', [
            'id' => $plan->id,
        ]);

        $this->assertDatabaseHas('reading_plans', [
            'id' => $remainingPlan->id,
        ]);

        $this->assertDatabaseHas('books', [
            'id' => $plan->book_id,
        ]);

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
        ]);
    }

    // 他ユーザーの読書計画は操作できない。
    public function test_user_cannot_modify_another_users_plan(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        $plan = $this->createPlan($otherUser);
        $original = $plan->fresh()->getAttributes();

        $this->actingAs($user);

        $this->get(route('reading-plans.edit', $plan))
            ->assertForbidden();

        $this->put(route('reading-plans.update', $plan), [
            'target_date' => today()->addDays(14)->toDateString(),
        ])->assertForbidden();

        $this->post(route('reading-plans.complete', $plan))
            ->assertForbidden();

        $this->delete(route('reading-plans.destroy', $plan))
            ->assertForbidden();

        $this->assertSame(
            $original,
            $plan->fresh()->getAttributes()
        );
    }

    // 読書中の計画は重複登録できない。
    public function test_duplicate_in_progress_plan_is_rejected(): void
    {
        $user = User::factory()->create();
        $plan = $this->createPlan($user);

        $this->actingAs($user)
            ->from(route('reading-plans.create'))
            ->post(route('reading-plans.store'), [
                'book_id' => $plan->book_id,
                'target_date' => today()->addDays(14)->toDateString(),
            ])
            ->assertRedirect(route('reading-plans.create'))
            ->assertSessionHasErrors('book_id');

        $this->assertDatabaseCount('reading_plans', 1);
    }
}
