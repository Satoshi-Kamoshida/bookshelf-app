<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Genre;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GenreFeatureTest extends TestCase
{
    use RefreshDatabase;

    // 認証済みユーザーがジャンル関連画面を表示できること
    public function test_user_can_access_genre_pages(): void
    {
        $user = User::factory()->create();
        $genre = Genre::factory()->create();
        $this->actingAs($user)
            ->get(route('genres.index'))
            ->assertOk()
            ->assertViewIs('genres.index')
            ->assertViewHas('genres', function ($genres) use ($genre) {
                return $genres->contains('id', $genre->id);
            });
        $this->get(route('genres.create'))->assertOk();
        $this->get(route('genres.edit', $genre))->assertOk();
        $this->get(route('genres.show', $genre))->assertOk();
    }

    // 認証済みユーザーがジャンルを登録できること
    public function test_user_can_create_genre(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('genres.store'), ['name' => 'テストジャンル'])
            ->assertRedirect(route('genres.index'));
        $this->assertDatabaseHas('genres', ['name' => 'テストジャンル']);
    }

    // ジャンル名の重複および最大文字数超過が拒否されること
    public function test_genre_validation_rejects_invalid_name(): void
    {
        $genre = Genre::factory()->create([
            'name' => '既存ジャンル',
        ]);

        $this->actingAs(User::factory()->create())
            ->from(route('genres.create'))
            ->post(route('genres.store'), [
                'name' => $genre->name,
            ])
            ->assertSessionHasErrors('name');

        $this->post(route('genres.store'), [
            'name' => str_repeat('a', 256),
        ])->assertSessionHasErrors('name');

        $this->from(route('genres.edit', $genre))
            ->put(route('genres.update', $genre), [
                'name' => str_repeat('a', 256),
            ])
            ->assertSessionHasErrors('name');

        $this->assertDatabaseHas('genres', [
            'id' => $genre->id,
            'name' => '既存ジャンル',
        ]);

        $this->assertDatabaseCount('genres', 1);
    }

    // ジャンル一覧で各ジャンルに紐付く書籍数を正しく取得できること
    public function test_genre_list_includes_correct_book_counts(): void
    {
        $user = User::factory()->create();

        $genreA = Genre::factory()->create([
            'name' => 'テストジャンルA',
        ]);

        $genreB = Genre::factory()->create([
            'name' => 'テストジャンルB',
        ]);

        $books = Book::factory()->count(3)->create();

        $genreA->books()->attach($books->modelKeys());

        $response = $this->actingAs($user)
            ->get(route('genres.index'));

        $response->assertOk()
            ->assertViewHas('genres');

        $genres = $response->viewData('genres');

        $this->assertEquals(
            3,
            $genres->firstWhere('id', $genreA->id)->books_count
        );

        $this->assertEquals(
            0,
            $genres->firstWhere('id', $genreB->id)->books_count
        );
    }

    // ジャンル詳細で対象ジャンルに紐付く書籍のみが1ページ10件ずつ取得されること
    public function test_genre_books_are_paginated_by_ten(): void
    {
        $user = User::factory()->create();

        $genre = Genre::factory()->create();

        $books = Book::factory()->count(11)->create();

        $genre->books()->attach($books->modelKeys());

        $unrelatedBook = Book::factory()->create();

        $response = $this->actingAs($user)
            ->get(route('genres.show', $genre));

        $response->assertOk()
            ->assertViewHas('books');

        $genreBooks = $response->viewData('books');

        $this->assertCount(10, $genreBooks);
        $this->assertEquals(11, $genreBooks->total());
        $this->assertEquals(10, $genreBooks->perPage());
        $this->assertEquals(2, $genreBooks->lastPage());

        $this->assertFalse(
            $genreBooks->contains('id', $unrelatedBook->id)
        );

        $response = $this->actingAs($user)
            ->get(route('genres.show', [
                'genre' => $genre,
                'page' => 2,
            ]));

        $response->assertOk();

        $secondPageBooks = $response->viewData('books');

        $this->assertCount(1, $secondPageBooks);

        $this->assertFalse(
            $secondPageBooks->contains('id', $unrelatedBook->id)
        );
    }

    // 書籍が紐付いていないジャンルを更新・削除できること
    public function test_empty_genre_can_be_updated_and_deleted(): void
    {
        $genre = Genre::factory()->create();
        $this->actingAs(User::factory()->create())
            ->put(route('genres.update', $genre), ['name' => '変更後ジャンル'])
            ->assertRedirect(route('genres.index'));
        $this->assertDatabaseHas('genres', ['id' => $genre->id, 'name' => '変更後ジャンル']);
        $this->delete(route('genres.destroy', $genre))->assertRedirect(route('genres.index'));
        $this->assertDatabaseMissing('genres', ['id' => $genre->id]);
    }

    // 書籍が紐付いているジャンルは更新できるが、削除できないこと
    public function test_genre_with_books_can_be_updated_but_not_deleted(): void
    {
        $genre = Genre::factory()->create();
        $book = Book::factory()->create();

        $book->genres()->attach($genre);

        $this->actingAs(User::factory()->create())
            ->put(route('genres.update', $genre), [
                'name' => '変更後ジャンル',
            ])
            ->assertRedirect(route('genres.index'))
            ->assertSessionHas('success');

        $this->delete(route('genres.destroy', $genre))
            ->assertRedirect(route('genres.index'))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('genres', [
            'id' => $genre->id,
            'name' => '変更後ジャンル',
        ]);

        $this->assertDatabaseHas('book_genre', [
            'book_id' => $book->id,
            'genre_id' => $genre->id,
        ]);
    }
}
