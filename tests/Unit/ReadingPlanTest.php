<?php

namespace Tests\Unit;

use App\Enums\ReadingPlanStatus;
use App\Models\Book;
use App\Models\ReadingPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ReadingPlanTest extends TestCase
{
    use RefreshDatabase;

    // 読書計画からユーザーを取得できること
    public function test_reading_plan_belongs_to_user(): void
    {
        $plan = ReadingPlan::factory()->create();

        $this->assertInstanceOf(User::class, $plan->user);
        $this->assertEquals($plan->user_id, $plan->user->id);
    }

    // 読書計画から書籍を取得できること
    public function test_reading_plan_belongs_to_book(): void
    {
        $plan = ReadingPlan::factory()->create();

        $this->assertInstanceOf(Book::class, $plan->book);
        $this->assertEquals($plan->book_id, $plan->book->id);
    }

    // ユーザーから読書計画を取得できること
    public function test_user_has_many_reading_plans(): void
    {
        $user = User::factory()->create();

        $plans = ReadingPlan::factory()->count(2)->create([
            'user_id' => $user->id,
        ]);

        ReadingPlan::factory()->create();

        $this->assertCount(2, $user->readingPlans);

        $this->assertEqualsCanonicalizing(
            $plans->modelKeys(),
            $user->readingPlans->modelKeys()
        );
    }

    // 書籍から読書計画を取得できること
    public function test_book_has_many_reading_plans(): void
    {
        $book = Book::factory()->create();

        $plans = ReadingPlan::factory()->count(2)->create([
            'book_id' => $book->id,
        ]);

        ReadingPlan::factory()->create();

        $this->assertCount(2, $book->readingPlans);

        $this->assertEqualsCanonicalizing(
            $plans->modelKeys(),
            $book->readingPlans->modelKeys()
        );
    }

    // statusがEnumにキャストされること
    public function test_status_is_cast_to_enum(): void
    {
        $plan = ReadingPlan::factory()->create([
            'status' => ReadingPlanStatus::InProgress,
        ])->fresh();

        $this->assertSame(
            ReadingPlanStatus::InProgress,
            $plan->status
        );

        $this->assertDatabaseHas('reading_plans', [
            'id' => $plan->id,
            'status' => 'in_progress',
        ]);
    }

    // target_dateがCarbonにキャストされること
    public function test_target_date_is_cast_to_carbon(): void
    {
        $targetDate = Carbon::today()->addDays(7);

        $plan = ReadingPlan::factory()->create([
            'target_date' => $targetDate,
        ])->fresh();

        $this->assertInstanceOf(Carbon::class, $plan->target_date);

        $this->assertEquals(
            $targetDate->toDateString(),
            $plan->target_date->toDateString()
        );
    }

    // completed_atがCarbonにキャストされ、NULLも許容されること
    public function test_completed_at_is_cast_to_carbon(): void
    {
        $plan = ReadingPlan::factory()->create()->fresh();

        $this->assertNull($plan->completed_at);

        $completedAt = Carbon::today()->subDay();

        $plan->update([
            'status' => ReadingPlanStatus::Completed,
            'completed_at' => $completedAt,
        ]);

        $plan->refresh();

        $this->assertInstanceOf(Carbon::class, $plan->completed_at);

        $this->assertEquals(
            $completedAt->toDateTimeString(),
            $plan->completed_at->toDateTimeString()
        );
    }
}
