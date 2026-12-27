<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Genre;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BookFeatureTest extends TestCase
{
    use RefreshDatabase;

    // 書籍の登録・更新テストで使用するリクエストデータを生成する。
    private function data(array $overrides = []): array
    {
        $genre = Genre::factory()->create();

        return array_merge([
            'title' => 'テスト書籍', 'author' => 'テスト著者',
            'isbn' => '9784123456789',
            'published_date' => now()->subYear()->toDateString(),
            'description' => '説明', 'image_url' => 'https://example.com/book.jpg',
            'genres' => [$genre->id],
        ], $overrides);
    }

    // 未認証ユーザーでも書籍一覧および書籍詳細を取得できること
    public function test_public_can_view_book_list_and_detail(): void
    {
        $book = Book::factory()->create();

        $this->get(route('books.index'))
            ->assertOk()
            ->assertViewIs('books.index')
            ->assertViewHas('books', function ($books) use ($book) {
                return $books->contains('id', $book->id);
            });

        $this->get(route('books.show', $book))
            ->assertOk()
            ->assertViewIs('books.show')
            ->assertViewHas('book', function ($actualBook) use ($book) {
                return $actualBook->id === $book->id;
            });
    }

    // 書籍一覧が1ページ10件ずつ取得されること
    public function test_book_list_is_paginated_by_ten(): void
    {
        Book::factory()->count(11)->create();

        $response = $this->get(route('books.index'));

        $response->assertOk()
            ->assertViewHas('books');

        $books = $response->viewData('books');

        $this->assertCount(10, $books);
        $this->assertEquals(11, $books->total());
        $this->assertEquals(10, $books->perPage());
        $this->assertEquals(2, $books->lastPage());

        $response = $this->get(route('books.index', [
            'page' => 2,
        ]));

        $response->assertOk();

        $this->assertCount(1, $response->viewData('books'));
    }

    // 未認証ユーザーが認証必須の書籍関連ルートにアクセスできないこと
    public function test_guest_cannot_access_protected_book_routes(): void
    {
        $book = Book::factory()->create();
        $this->get(route('books.create'))->assertRedirect(route('login'));
        $this->get(route('books.edit', $book))->assertRedirect(route('login'));
        $this->post(route('books.store'), [])->assertRedirect(route('login'));
        $this->put(route('books.update', $book), [])->assertRedirect(route('login'));
        $this->delete(route('books.destroy', $book))->assertRedirect(route('login'));
    }

    // 認証済みユーザーが書籍登録画面にアクセスし登録済みのジャンル情報を取得できること
    public function test_user_can_access_book_create_page(): void
    {
        $user = User::factory()->create();
        $genres = Genre::factory()->count(3)->create();

        $response = $this->actingAs($user)
            ->get(route('books.create'));

        $response->assertOk()
            ->assertViewIs('books.create')
            ->assertViewHas('genres');

        $this->assertEqualsCanonicalizing(
            $genres->modelKeys(),
            $response->viewData('genres')->modelKeys()
        );
    }

    // 認証済みユーザーが書籍を登録し、ジャンルを紐付けられること
    public function test_user_can_create_book_and_attach_genres(): void
    {
        $user = User::factory()->create();
        $data = $this->data();
        $this->actingAs($user)->post(route('books.store'), $data)
            ->assertRedirect(route('books.index'))->assertSessionHas('success');
        $book = Book::where('isbn', $data['isbn'])->firstOrFail();
        $this->assertSame($user->id, $book->user_id);
        $this->assertDatabaseHas('book_genre', ['book_id' => $book->id, 'genre_id' => $data['genres'][0]]);
    }

    // 不正なISBNまたは未来の出版日を入力した場合にバリデーションエラーが発生すること
    // 不正な書籍情報が登録・更新時に拒否されること
    public function test_book_validation_rejects_invalid_data(): void
    {
        $user = User::factory()->create();

        $data = $this->data([
            'title' => str_repeat('a', 256),
            'author' => str_repeat('a', 256),
            'isbn' => '123',
            'published_date' => now()->addDay()->toDateString(),
            'image_url' => 'https://example.com/'.str_repeat('a', 256),
        ]);

        $this->actingAs($user)
            ->from(route('books.create'))
            ->post(route('books.store'), $data)
            ->assertRedirect(route('books.create'))
            ->assertSessionHasErrors([
                'title',
                'author',
                'isbn',
                'published_date',
                'image_url',
            ]);

        $book = Book::factory()->for($user)->create();

        $this->from(route('books.edit', $book))
            ->put(route('books.update', $book), $data)
            ->assertRedirect(route('books.edit', $book))
            ->assertSessionHasErrors([
                'title',
                'author',
                'isbn',
                'published_date',
                'image_url',
            ]);
    }

    // 書籍の登録者が自身の書籍の編集画面にアクセスできること
    public function test_owner_can_access_book_edit_page(): void
    {
        $user = User::factory()->create();

        $book = Book::factory()->create([
            'user_id' => $user->id,
        ]);

        $genre = Genre::factory()->create();

        $response = $this->actingAs($user)
            ->get(route('books.edit', $book));

        $response->assertOk()
            ->assertViewIs('books.edit')
            ->assertViewHas('book', function ($actualBook) use ($book) {
                return $actualBook->id === $book->id;
            })
            ->assertViewHas('genres', function ($genres) use ($genre) {
                return $genres->contains('id', $genre->id);
            });
    }

    // 書籍の登録者以外は書籍の編集画面にアクセスできないこと
    public function test_non_owner_cannot_access_book_edit_page(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();

        $book = Book::factory()->create([
            'user_id' => $owner->id,
        ]);

        $this->actingAs($other)
            ->get(route('books.edit', $book))
            ->assertForbidden();
    }

    // 書籍の登録者が自身の登録した書籍を更新できること
    public function test_owner_can_update_book(): void
    {
        $user = User::factory()->create();
        $book = Book::factory()->for($user)->create();
        $genre = Genre::factory()->create();
        $this->actingAs($user)->put(route('books.update', $book), $this->data([
            'isbn' => '9784987654321', 'title' => '更新後タイトル', 'genres' => [$genre->id],
        ]))->assertRedirect(route('books.index'));
        $this->assertDatabaseHas('books', ['id' => $book->id, 'title' => '更新後タイトル']);
        $this->assertDatabaseHas('book_genre', ['book_id' => $book->id, 'genre_id' => $genre->id]);
    }

    // 書籍の登録者以外は書籍を更新・削除できないこと
    public function test_non_owner_cannot_update_or_delete_book(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $book = Book::factory()->for($owner)->create();
        $this->actingAs($other)->put(route('books.update', $book), $this->data([
            'isbn' => '9784987654321',
        ]))->assertForbidden();
        $this->delete(route('books.destroy', $book))->assertForbidden();
        $this->assertDatabaseHas('books', ['id' => $book->id]);
    }

    // 書籍の登録者が自身の登録した書籍を削除できること
    public function test_owner_can_delete_book(): void
    {
        $user = User::factory()->create();
        $book = Book::factory()->for($user)->create();
        $this->actingAs($user)->delete(route('books.destroy', $book))->assertRedirect(route('books.index'));
        $this->assertDatabaseMissing('books', ['id' => $book->id]);
    }

    // 書籍削除時に関連するレビュー・お気に入り・ジャンル紐付け・レビューへのいいねも削除されること
    public function test_deleting_book_removes_related_records(): void
    {
        $user = User::factory()->create();

        $book = Book::factory()->create([
            'user_id' => $user->id,
        ]);

        $genre = Genre::factory()->create();

        $review = Review::factory()->create([
            'book_id' => $book->id,
        ]);

        $book->genres()->attach($genre->id);
        $user->favoriteBooks()->attach($book->id);
        $review->likedByUsers()->attach($user->id);

        $this->actingAs($user)
            ->delete(route('books.destroy', $book))
            ->assertRedirect(route('books.index'));

        $this->assertDatabaseMissing('books', [
            'id' => $book->id,
        ]);

        $this->assertDatabaseMissing('reviews', [
            'book_id' => $book->id,
        ]);

        $this->assertDatabaseMissing('favorites', [
            'book_id' => $book->id,
        ]);

        $this->assertDatabaseMissing('book_genre', [
            'book_id' => $book->id,
        ]);

        $this->assertDatabaseMissing('review_likes', [
            'review_id' => $review->id,
        ]);

        $this->assertDatabaseHas('genres', [
            'id' => $genre->id,
        ]);

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
        ]);
    }

    // 出版日未入力でも書籍を登録できること。
    public function test_user_can_create_book_without_published_date(): void
    {
        $user = User::factory()->create();
        $genre = Genre::factory()->create();

        $this->actingAs($user)
            ->post(route('books.store'), [
                'title' => '出版日未入力の書籍',
                'author' => 'テスト著者',
                'isbn' => '9784123456789',
                'genres' => [$genre->id],
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('books.index'));

        $this->assertDatabaseHas('books', [
            'isbn' => '9784123456789',
            'user_id' => $user->id,
            'published_date' => null,
        ]);
    }

    // 出版日をNULLに更新できること。
    public function test_owner_can_update_published_date_to_null(): void
    {
        $user = User::factory()->create();
        $genre = Genre::factory()->create();

        $book = Book::factory()->create([
            'user_id' => $user->id,
            'published_date' => '2025-04-01',
        ]);

        $this->actingAs($user)
            ->put(route('books.update', $book), [
                'title' => $book->title,
                'author' => $book->author,
                'isbn' => $book->isbn,
                'published_date' => null,
                'genres' => [$genre->id],
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('books.index'));

        $this->assertNull($book->refresh()->published_date);
    }

    // 出版日がNULLの書籍詳細を表示できること。
    public function test_public_can_view_book_without_published_date(): void
    {
        $book = Book::factory()->create([
            'published_date' => null,
        ]);

        $this->get(route('books.show', $book))
            ->assertOk()
            ->assertViewHas('book', function (Book $viewBook): bool {
                return $viewBook->published_date === null;
            });
    }

    // 出版日がNULLの書籍編集画面を表示できること。
    public function test_owner_can_edit_book_without_published_date(): void
    {
        $user = User::factory()->create();

        $book = Book::factory()->create([
            'user_id' => $user->id,
            'published_date' => null,
        ]);

        $this->actingAs($user)
            ->get(route('books.edit', $book))
            ->assertOk()
            ->assertViewHas('book', function (Book $viewBook): bool {
                return $viewBook->published_date === null;
            });
    }
}
