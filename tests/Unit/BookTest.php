<?php

namespace Tests\Unit;

use App\Models\Book;
use App\Models\Genre;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BookTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 書籍に複数のジャンルを紐付けられること
     */
    public function test_book_can_have_multiple_genres(): void
    {
        $book = Book::factory()->create();
        $genres = Genre::factory()->count(2)->create();

        $book->genres()->attach($genres->modelKeys());

        $book->load('genres');

        $this->assertCount(2, $book->genres);
        $this->assertEqualsCanonicalizing(
            $genres->modelKeys(),
            $book->genres->modelKeys()
        );
    }

    /**
     * 書籍に登録者を紐付けられること
     */
    public function test_book_can_have_user(): void
    {
        $user = User::factory()->create();
        $book = Book::factory()->create();

        $book->user()->associate($user);
        $book->save();

        $this->assertEquals($user->id, $book->user->id);
    }

    /**
     * 書籍に複数のレビューを紐付けられること
     */
    public function test_book_can_have_reviews(): void
    {
        $book = Book::factory()->create();
        $reviews = Review::factory()->count(3)->for($book)->create();

        $reviews = $book->reviews;

        $this->assertCount(3, $reviews);
    }

    /**
     * 書籍をお気に入り登録した複数のユーザーを取得できること
     */
    public function test_book_can_have_multiple_favorited_users(): void
    {
        $book = Book::factory()->create();
        $users = User::factory()->count(3)->create();

        $book->favoritedusers()->attach($users->modelKeys());

        $book->load('favoritedusers');

        $this->assertCount(3, $book->favoritedusers);
        $this->assertEqualsCanonicalizing(
            $users->modelKeys(),
            $book->favoritedusers->modelKeys()
        );
    }
}
