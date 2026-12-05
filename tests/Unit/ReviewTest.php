<?php

namespace Tests\Unit;

use App\Models\Book;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReviewTest extends TestCase
{
    use RefreshDatabase;

    // レビューに紐付く投稿者を取得できること
    public function test_review_belongs_to_user(): void
    {
        $user = User::factory()->create();

        $review = Review::factory()->create([
            'user_id' => $user->id,
        ]);

        $this->assertInstanceOf(User::class, $review->user);

        $this->assertEquals(
            $user->id,
            $review->user->id
        );
    }

    // レビューに紐付く書籍を取得できること
    public function test_review_belongs_to_book(): void
    {
        $book = Book::factory()->create();

        $review = Review::factory()->create([
            'book_id' => $book->id,
        ]);

        $this->assertInstanceOf(Book::class, $review->book);

        $this->assertEquals(
            $book->id,
            $review->book->id
        );
    }

    // レビューにいいねした複数のユーザーを取得できること
    public function test_review_can_have_multiple_liked_users(): void
    {
        $review = Review::factory()->create();

        $users = User::factory()->count(3)->create();

        $review->likedByUsers()->attach($users->modelKeys());

        $this->assertCount(3, $review->likedByUsers);

        $this->assertEqualsCanonicalizing(
            $users->modelKeys(),
            $review->likedByUsers->modelKeys()
        );
    }
}
