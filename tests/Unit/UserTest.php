<?php

namespace Tests\Unit;

use App\Models\Book;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserTest extends TestCase
{
    use RefreshDatabase;

    // ユーザーが登録した複数の書籍を取得できること
    public function test_user_can_have_multiple_books(): void
    {
        $user = User::factory()->create();

        $books = Book::factory()->count(3)->create([
            'user_id' => $user->id,
        ]);

        $this->assertCount(3, $user->books);

        $this->assertEqualsCanonicalizing(
            $books->modelKeys(),
            $user->books->modelKeys()
        );
    }

    // ユーザーがお気に入り登録した複数の書籍を取得できること
    public function test_user_can_have_multiple_favorite_books(): void
    {
        $user = User::factory()->create();

        $books = Book::factory()->count(3)->create();

        $user->favoriteBooks()->attach($books->modelKeys());

        $this->assertCount(3, $user->favoriteBooks);

        $this->assertEqualsCanonicalizing(
            $books->modelKeys(),
            $user->favoriteBooks->modelKeys()
        );
    }

    // ユーザーが投稿した複数のレビューを取得できること
    public function test_user_can_have_multiple_reviews(): void
    {
        $user = User::factory()->create();

        $reviews = Review::factory()->count(3)->create([
            'user_id' => $user->id,
        ]);

        $this->assertCount(3, $user->reviews);

        $this->assertEqualsCanonicalizing(
            $reviews->modelKeys(),
            $user->reviews->modelKeys()
        );
    }

    // ユーザーがいいねした複数のレビューを取得できること
    public function test_user_can_have_multiple_liked_reviews(): void
    {
        $user = User::factory()->create();

        $reviews = Review::factory()->count(3)->create();

        $user->likedreviews()->attach($reviews->modelKeys());

        $this->assertCount(3, $user->likedreviews);

        $this->assertEqualsCanonicalizing(
            $reviews->modelKeys(),
            $user->likedreviews->modelKeys()
        );
    }
}
