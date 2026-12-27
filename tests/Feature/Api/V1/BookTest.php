<?php

namespace Tests\Feature\Api\V1;

use App\Models\Book;
use App\Models\Genre;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BookTest extends TestCase
{
    use RefreshDatabase;

    // デフォルトの取得件数および取得件数の指定が機能すること
    public function test_api_lists_books_with_ten_items_per_page(): void
    {
        Book::factory()->count(12)->create();

        $response = $this->getJson('/api/v1/books')
            ->assertOk()
            ->assertJsonStructure([
                'data' => [['id', 'title', 'author', 'isbn', 'genres']],
                'links',
                'meta',
            ]);

        $this->assertCount(10, $response->json('data'));

        $this->getJson('/api/v1/books?per_page=5&page=2')
            ->assertOk()
            ->assertJsonCount(5, 'data')
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonPath('meta.per_page', 5);
    }

    // キーワードおよびジャンルによる書籍検索ができること
    public function test_api_filters_by_keyword_and_genre(): void
    {
        $genre = Genre::factory()->create();

        $book = Book::factory()->create([
            'title' => 'Laravel入門',
            'author' => 'テスト著者',
            'isbn' => '9784111111111',
        ]);

        $book->genres()->attach($genre);

        Book::factory()->create([
            'title' => '0から学ぶPHP',
            'author' => 'テスト著者',
            'isbn' => '9784222222222',
        ]);

        $this->getJson('/api/v1/books?keyword=Laravel')
            ->assertOk()
            ->assertJsonFragment(['title' => 'Laravel入門'])
            ->assertJsonMissing(['title' => '0から学ぶPHP']);

        $this->getJson('/api/v1/books?genre_id='.$genre->id)
            ->assertOk()
            ->assertJsonFragment(['title' => 'Laravel入門']);

        $this->getJson('/api/v1/books?keyword=0')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', '0から学ぶPHP');
    }

    // 存在しない書籍IDで詳細取得APIを実行した場合に404エラーが返されること
    public function test_api_returns_404_for_nonexistent_book(): void
    {
        $this->getJson('/api/v1/books/999999')
            ->assertNotFound();
    }

    // 認証済みユーザーが存在しない書籍を更新した場合に404エラーが返されること
    public function test_api_cannot_update_nonexistent_book(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $genre = Genre::factory()->create();

        $data = [
            'title' => '更新後の書籍',
            'author' => 'テスト著者',
            'isbn' => '9784123456789',
            'published_date' => now()->subYear()->toDateString(),
            'description' => '説明',
            'image_url' => 'https://example.com/book.jpg',
            'genres' => [$genre->id],
        ];

        $this->putJson('/api/v1/books/999999', $data)
            ->assertNotFound();
    }

    // APIで書籍詳細と関連するジャンルおよびレビューを取得できること
    public function test_api_shows_book_genres_and_reviews(): void
    {
        $book = Book::factory()->create();
        $genre = Genre::factory()->create();
        $book->genres()->attach($genre);
        Review::factory()->for($book)->create(['comment' => 'APIレビュー']);
        $this->getJson('/api/v1/books/'.$book->id)->assertOk()
            ->assertJsonPath('data.id', $book->id)
            ->assertJsonFragment(['name' => $genre->name])
            ->assertJsonFragment(['comment' => 'APIレビュー']);
    }

    // 不正な検索・ページネーション条件が拒否されること
    public function test_api_rejects_invalid_search_parameters(): void
    {
        $this->getJson('/api/v1/books?genre_id=999999&page=0&per_page=101')
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'genre_id',
                'page',
                'per_page',
            ]);
    }

    // 認証済みユーザーが自身の書籍を登録・更新・削除できること
    public function test_api_can_create_update_and_delete_book(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $genre = Genre::factory()->create();

        $payload = [
            'user_id' => $user->id,
            'title' => 'API書籍',
            'author' => 'API著者',
            'isbn' => '9784123456789',
            'published_date' => now()->subYear()->toDateString(),
            'description' => null,
            'image_url' => null,
            'genres' => [$genre->id],
        ];
        $created = $this->postJson('/api/v1/books', $payload)->assertCreated()
            ->assertJsonPath('data.title', 'API書籍');

        $id = $created->json('data.id');

        $payload['title'] = 'API更新後';
        $payload['isbn'] = '9784987654321';

        $this->putJson('/api/v1/books/'.$id, $payload)->assertOk()
            ->assertJsonPath('data.title', 'API更新後');

        $this->assertDatabaseHas('books', [
            'id' => $id,
            'user_id' => $user->id,
            'title' => 'API更新後',
        ]);

        $this->deleteJson('/api/v1/books/'.$id)->assertNoContent();
        $this->assertDatabaseMissing('books', ['id' => $id]);
    }

    // 認証済みユーザーが不正な書籍情報を送信した場合にバリデーションエラーが返され、書籍が登録されないこと
    public function test_api_rejects_invalid_book_data(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $genre = Genre::factory()->create();

        $data = [
            'user_id' => $user->id,
            'title' => '',
            'author' => 'テスト著者',
            'isbn' => '123',
            'published_date' => now()->addDay()->toDateString(),
            'description' => '説明',
            'image_url' => 'https://example.com/book.jpg',
            'genres' => [$genre->id],
        ];

        $this->postJson('/api/v1/books', $data)
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'title',
                'isbn',
                'published_date',
            ]);

        $this->assertDatabaseCount('books', 0);
    }

    // 認証済みユーザーが存在しない書籍を削除した場合に404エラーが返されること
    public function test_api_cannot_delete_nonexistent_book(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->deleteJson('/api/v1/books/999999')
            ->assertNotFound();
    }

    // 書籍登録・更新API用の正常なリクエストデータを生成する。
    private function bookData(array $overrides = []): array
    {
        $genre = Genre::factory()->create();

        return array_merge([
            'title' => 'APIテスト書籍',
            'author' => 'テスト著者',
            'isbn' => '9784123456789',
            'published_date' => now()->subYear()->toDateString(),
            'description' => 'テスト用の説明',
            'image_url' => null,
            'genres' => [$genre->id],
        ], $overrides);
    }

    // 未認証ユーザーが書籍登録APIを実行した場合、401エラーが返され、書籍が登録されないこと。
    public function test_unauthenticated_user_cannot_create_book(): void
    {
        $data = $this->bookData();

        $this->postJson('/api/v1/books', $data)
            ->assertUnauthorized();

        $this->assertDatabaseCount('books', 0);
    }

    // 未認証ユーザーが書籍更新APIを実行した場合、401エラーが返され、書籍情報が更新されないこと。

    public function test_unauthenticated_user_cannot_update_book(): void
    {
        $book = Book::factory()->create([
            'title' => '更新前の書籍',
        ]);

        $data = $this->bookData([
            'title' => '更新後の書籍',
            'isbn' => $book->isbn,
        ]);

        $this->putJson('/api/v1/books/'.$book->id, $data)
            ->assertUnauthorized();

        $this->assertDatabaseHas('books', [
            'id' => $book->id,
            'title' => '更新前の書籍',
        ]);
    }

    // 未認証ユーザーが書籍削除APIを実行した場合、401エラーが返され、書籍が削除されないこと。
    public function test_unauthenticated_user_cannot_delete_book(): void
    {
        $book = Book::factory()->create();

        $this->deleteJson('/api/v1/books/'.$book->id)
            ->assertUnauthorized();

        $this->assertDatabaseHas('books', [
            'id' => $book->id,
        ]);
    }

    // 認証済みユーザーが他人の書籍を更新した場合、403エラーが返され、書籍情報が更新されないこと。
    public function test_non_owner_cannot_update_book(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();

        $book = Book::factory()->create([
            'user_id' => $owner->id,
            'title' => '更新前の書籍',
        ]);

        Sanctum::actingAs($other);

        $data = $this->bookData([
            'title' => '不正な更新',
            'isbn' => $book->isbn,
        ]);

        $this->putJson('/api/v1/books/'.$book->id, $data)
            ->assertForbidden();

        $this->assertDatabaseHas('books', [
            'id' => $book->id,
            'user_id' => $owner->id,
            'title' => '更新前の書籍',
        ]);
    }

    // 認証済みユーザーが他人の書籍を削除した場合、403エラーが返され、書籍が削除されないこと。
    public function test_non_owner_cannot_delete_book(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();

        $book = Book::factory()->create([
            'user_id' => $owner->id,
        ]);

        Sanctum::actingAs($other);

        $this->deleteJson('/api/v1/books/'.$book->id)
            ->assertForbidden();

        $this->assertDatabaseHas('books', [
            'id' => $book->id,
            'user_id' => $owner->id,
        ]);
    }

    // 他人のuser_idを送信しても、認証済みユーザーのIDで書籍が登録されること。
    public function test_user_cannot_spoof_book_owner(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        Sanctum::actingAs($user);

        $data = $this->bookData([
            'user_id' => $other->id,
        ]);

        $response = $this->postJson('/api/v1/books', $data)
            ->assertCreated();

        $bookId = $response->json('data.id');

        $this->assertDatabaseHas('books', [
            'id' => $bookId,
            'user_id' => $user->id,
        ]);

        $this->assertDatabaseMissing('books', [
            'id' => $bookId,
            'user_id' => $other->id,
        ]);
    }

    // 有効なBearerトークンを使用して書籍登録APIを実行し、トークン所有者のIDで書籍が登録されること。
    public function test_api_accepts_valid_bearer_token(): void
    {
        $user = User::factory()->create();

        $token = $user->createToken('test-token')->plainTextToken;

        $data = $this->bookData();

        $response = $this->withToken($token)
            ->postJson('/api/v1/books', $data)
            ->assertCreated();

        $this->assertDatabaseHas('books', [
            'id' => $response->json('data.id'),
            'user_id' => $user->id,
            'title' => $data['title'],
        ]);
    }

    // 無効なBearerトークンを使用した場合、401エラーが返され、書籍が登録されないこと。
    public function test_api_rejects_invalid_bearer_token(): void
    {
        $data = $this->bookData();

        $this->withToken('invalid-token')
            ->postJson('/api/v1/books', $data)
            ->assertUnauthorized();

        $this->assertDatabaseCount('books', 0);
    }

    // 出版日がNULLでもAPIから書籍を登録できること。
    public function test_api_can_create_book_without_published_date(): void
    {
        $user = User::factory()->create();

        Sanctum::actingAs($user);

        $data = $this->bookData([
            'published_date' => null,
        ]);

        $this->postJson('/api/v1/books', $data)
            ->assertCreated()
            ->assertJsonStructure([
                'data' => ['published_date'],
            ])
            ->assertJsonPath('data.published_date', null);

        $this->assertDatabaseHas('books', [
            'isbn' => $data['isbn'],
            'user_id' => $user->id,
            'published_date' => null,
        ]);
    }

    // APIから出版日をNULLに更新できること。
    public function test_api_can_update_published_date_to_null(): void
    {
        $user = User::factory()->create();

        $book = Book::factory()->create([
            'user_id' => $user->id,
            'published_date' => '2025-04-01',
        ]);

        Sanctum::actingAs($user);

        $data = $this->bookData([
            'isbn' => $book->isbn,
            'published_date' => null,
        ]);

        $this->putJson("/api/v1/books/{$book->id}", $data)
            ->assertOk()
            ->assertJsonStructure([
                'data' => ['published_date'],
            ])
            ->assertJsonPath('data.published_date', null);

        $this->assertNull($book->refresh()->published_date);
    }

    // APIの出版日がY-m-d形式で返されること。
    public function test_api_returns_published_date_in_date_format(): void
    {
        $book = Book::factory()->create([
            'published_date' => '2025-04-01',
        ]);

        $this->getJson("/api/v1/books/{$book->id}")
            ->assertOk()
            ->assertJsonPath('data.published_date', '2025-04-01');
    }
}
