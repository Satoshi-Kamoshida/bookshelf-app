<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FavoriteRankingFeatureTest extends TestCase
{
    use RefreshDatabase;

    // ユーザーが書籍のお気に入り登録および解除を行えること
    public function test_user_can_toggle_favorite(): void
    {
        $user = User::factory()->create();
        $book = Book::factory()->create();
        $this->actingAs($user)->post(route('favorites.toggle', $book))->assertRedirect();
        $this->assertDatabaseHas('favorites', ['user_id' => $user->id, 'book_id' => $book->id]);
        $this->post(route('favorites.toggle', $book))->assertRedirect();
        $this->assertDatabaseMissing('favorites', ['user_id' => $user->id, 'book_id' => $book->id]);
    }

    // 認証ユーザー自身がお気に入り登録した書籍のみ取得できること
    public function test_favorites_page_shows_only_current_users_books(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        $mine = Book::factory()->create();
        $theirs = Book::factory()->create();

        $user->favoriteBooks()->attach($mine);
        $other->favoriteBooks()->attach($theirs);

        $response = $this->actingAs($user)
            ->get(route('favorites.index'));

        $response->assertOk()
            ->assertViewIs('favorites.index')
            ->assertViewHas('books');

        $books = $response->viewData('books');

        $this->assertCount(1, $books);

        $this->assertEquals(
            [$mine->id],
            $books->pluck('id')->all()
        );
    }

    // 認証ユーザーのお気に入り書籍が1ページ10件ずつ取得されること
    public function test_favorite_books_are_paginated_by_ten(): void
    {
        $user = User::factory()->create();

        $books = Book::factory()->count(11)->create();

        $user->favoriteBooks()->attach($books->modelKeys());

        $response = $this->actingAs($user)
            ->get(route('favorites.index'));

        $response->assertOk()
            ->assertViewHas('books');

        $favoriteBooks = $response->viewData('books');

        $this->assertCount(10, $favoriteBooks);
        $this->assertEquals(11, $favoriteBooks->total());
        $this->assertEquals(10, $favoriteBooks->perPage());
        $this->assertEquals(2, $favoriteBooks->lastPage());

        $response = $this->actingAs($user)
            ->get(route('favorites.index', [
                'page' => 2,
            ]));

        $response->assertOk();

        $this->assertCount(1, $response->viewData('books'));
    }

    // 書籍をレビューの平均評価の降順で取得できること
    public function test_ranking_orders_books_by_average_rating(): void
    {
        $high = Book::factory()->create();
        $low = Book::factory()->create();

        Review::factory()->create([
            'book_id' => $high->id,
            'rating' => 5,
        ]);

        Review::factory()->create([
            'book_id' => $high->id,
            'rating' => 4,
        ]);

        Review::factory()->create([
            'book_id' => $low->id,
            'rating' => 2,
        ]);

        $response = $this->get(route('ranking.index'));

        $response->assertOk()
            ->assertViewIs('ranking.index')
            ->assertViewHas('rankedBooks');

        $rankedBooks = $response->viewData('rankedBooks');

        $this->assertEquals(
            [$high->id, $low->id],
            $rankedBooks->modelKeys()
        );
    }

    // レビュー平均評価の上位10件のみがランキングの取得対象となること
    public function test_ranking_returns_only_top_ten_books(): void
    {
        $highRatedBooks = Book::factory()->count(10)->create();

        foreach ($highRatedBooks as $book) {
            Review::factory()->create([
                'book_id' => $book->id,
                'rating' => 5,
            ]);
        }

        $lowRatedBook = Book::factory()->create();

        Review::factory()->create([
            'book_id' => $lowRatedBook->id,
            'rating' => 1,
        ]);

        $response = $this->get(route('ranking.index'));

        $response->assertOk()
            ->assertViewHas('rankedBooks');

        $rankedBooks = $response->viewData('rankedBooks');

        $this->assertCount(10, $rankedBooks);

        $this->assertEqualsCanonicalizing(
            $highRatedBooks->modelKeys(),
            $rankedBooks->modelKeys()
        );

        $this->assertFalse(
            $rankedBooks->contains('id', $lowRatedBook->id)
        );
    }

    // レビューが存在しない書籍はランキングの取得対象外となること
    public function test_ranking_excludes_books_without_reviews(): void
    {
        Book::factory()->count(3)->create();

        $response = $this->get(route('ranking.index'));

        $response->assertOk();

        $response->assertViewHas('rankedBooks', function ($rankedBooks) {
            return $rankedBooks->isEmpty();
        });
    }

    // ランキング書籍のレビュー件数を取得できること。
    public function test_ranking_books_include_reviews_count(): void
    {
        $book = Book::factory()->create();

        Review::factory()->count(3)->create([
            'book_id' => $book->id,
            'rating' => 5,
        ]);

        $response = $this->get(route('ranking.index'));

        $response->assertOk();

        $rankedBooks = $response->viewData('rankedBooks');

        $this->assertCount(1, $rankedBooks);
        $this->assertEquals(
            3,
            $rankedBooks->first()->reviews_count
        );
    }
}
