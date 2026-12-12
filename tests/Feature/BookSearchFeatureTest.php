<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Genre;
use App\Models\Review;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BookSearchFeatureTest extends TestCase
{
    use RefreshDatabase;

    // タイトルの部分一致検索ができること
    public function test_books_can_be_searched_by_title(): void
    {
        $book = Book::factory()->create([
            'title' => 'Laravel入門',
            'author' => '山田太郎',
        ]);

        Book::factory()->create([
            'title' => 'PHP入門',
            'author' => '鈴木次郎',
        ]);

        $response = $this->get(route('books.index', [
            'keyword' => 'Laravel',
        ]));

        $response->assertOk();

        $books = $response->viewData('books');

        $this->assertSame(1, $books->total());
        $this->assertSame($book->id, $books->first()->id);
    }

    // 著者の部分一致検索ができること
    public function test_books_can_be_searched_by_author(): void
    {
        $book = Book::factory()->create([
            'title' => 'PHP入門',
            'author' => '山田太郎',
        ]);

        Book::factory()->create([
            'title' => 'Laravel入門',
            'author' => '鈴木次郎',
        ]);

        $response = $this->get(route('books.index', [
            'keyword' => '山田',
        ]));

        $response->assertOk();

        $books = $response->viewData('books');

        $this->assertSame(1, $books->total());
        $this->assertSame($book->id, $books->first()->id);
    }

    // ジャンルで絞り込みができること
    public function test_books_can_be_filtered_by_genre(): void
    {
        $genre = Genre::factory()->create();

        $book = Book::factory()->create();

        $book->genres()->attach($genre->id);

        Book::factory()->create();

        $response = $this->get(route('books.index', [
            'genre' => $genre->id,
        ]));

        $response->assertOk();

        $books = $response->viewData('books');

        $this->assertSame(1, $books->total());
        $this->assertSame($book->id, $books->first()->id);
    }

    // キーワードとジャンルを併用できること
    public function test_keyword_and_genre_filters_can_be_combined(): void
    {
        $genre = Genre::factory()->create();

        $book = Book::factory()->create([
            'title' => 'Laravel入門',
            'author' => '山田太郎',
        ]);

        $book->genres()->attach($genre->id);

        // キーワードのみ一致
        Book::factory()->create([
            'title' => 'Laravel実践',
            'author' => '鈴木次郎',
        ]);

        // 著者のみ一致し、ジャンルは不一致
        Book::factory()->create([
            'title' => 'PHP入門',
            'author' => 'Laravel研究会',
        ]);

        // ジャンルのみ一致
        $otherBook = Book::factory()->create([
            'title' => 'Java入門',
            'author' => '佐藤三郎',
        ]);

        $otherBook->genres()->attach($genre->id);

        $response = $this->get(route('books.index', [
            'keyword' => 'Laravel',
            'genre' => $genre->id,
        ]));

        $response->assertOk();

        $books = $response->viewData('books');

        $this->assertSame(1, $books->total());
        $this->assertSame($book->id, $books->first()->id);
    }

    // 検索結果が0件でも正常に表示されること
    public function test_book_search_can_return_no_results(): void
    {
        Book::factory()->create([
            'title' => 'Laravel入門',
            'author' => '山田太郎',
        ]);

        $response = $this->get(route('books.index', [
            'keyword' => '該当しないキーワード',
        ]));

        $response->assertOk();

        $this->assertSame(
            0,
            $response->viewData('books')->total()
        );
    }

    // デフォルトでは新しい順に表示されること
    public function test_books_are_sorted_by_newest_by_default(): void
    {
        $oldBook = Book::factory()->create([
            'created_at' => now()->subDays(2),
        ]);

        $newBook = Book::factory()->create([
            'created_at' => now(),
        ]);

        $response = $this->get(route('books.index'));

        $response->assertOk();

        $this->assertSame(
            [$newBook->id, $oldBook->id],
            $response->viewData('books')->pluck('id')->all()
        );
    }

    // 新しい順で並び替えできること
    public function test_books_can_be_sorted_by_newest(): void
    {
        $oldBook = Book::factory()->create([
            'created_at' => now()->subDays(2),
        ]);

        $newBook = Book::factory()->create([
            'created_at' => now(),
        ]);

        $response = $this->get(route('books.index', [
            'sort' => 'newest',
        ]));

        $response->assertOk();

        $this->assertSame(
            [$newBook->id, $oldBook->id],
            $response->viewData('books')->pluck('id')->all()
        );
    }

    // 古い順で並び替えできること
    public function test_books_can_be_sorted_by_oldest(): void
    {
        $newBook = Book::factory()->create([
            'created_at' => now(),
        ]);

        $oldBook = Book::factory()->create([
            'created_at' => now()->subDays(2),
        ]);

        $response = $this->get(route('books.index', [
            'sort' => 'oldest',
        ]));

        $response->assertOk();

        $this->assertSame(
            [$oldBook->id, $newBook->id],
            $response->viewData('books')->pluck('id')->all()
        );
    }

    // タイトル昇順で並び替えできること
    public function test_books_can_be_sorted_by_title(): void
    {
        $bookB = Book::factory()->create([
            'title' => 'B Book',
        ]);

        $bookA = Book::factory()->create([
            'title' => 'A Book',
        ]);

        $response = $this->get(route('books.index', [
            'sort' => 'title',
        ]));

        $response->assertOk();

        $this->assertSame(
            [$bookA->id, $bookB->id],
            $response->viewData('books')->pluck('id')->all()
        );
    }

    // 平均評価順で並び替えできること
    public function test_books_can_be_sorted_by_average_rating(): void
    {
        $lowBook = Book::factory()->create();
        $highBook = Book::factory()->create();
        $unratedBook = Book::factory()->create();

        Review::factory()->create([
            'book_id' => $highBook->id,
            'rating' => 5,
        ]);

        Review::factory()->create([
            'book_id' => $highBook->id,
            'rating' => 3,
        ]);

        Review::factory()->create([
            'book_id' => $lowBook->id,
            'rating' => 2,
        ]);

        $response = $this->get(route('books.index', [
            'sort' => 'rating',
        ]));

        $response->assertOk();

        $books = $response->viewData('books');

        $this->assertSame(
            [$highBook->id, $lowBook->id, $unratedBook->id],
            $books->pluck('id')->all()
        );

        $this->assertEquals(
            4.0,
            $books->first()->reviews_avg_rating
        );

        $this->assertNull(
            $books->last()->reviews_avg_rating
        );
    }

    // ページ遷移時に検索条件が維持されること
    public function test_pagination_preserves_search_conditions(): void
    {
        $genre = Genre::factory()->create();

        $books = Book::factory()->count(11)->create([
            'title' => 'Laravel入門',
        ]);

        foreach ($books as $book) {
            $book->genres()->attach($genre->id);
        }

        $response = $this->get(route('books.index', [
            'keyword' => 'Laravel',
            'genre' => $genre->id,
            'sort' => 'newest',
        ]));

        $response->assertOk();

        $paginator = $response->viewData('books');

        $this->assertSame(11, $paginator->total());
        $this->assertCount(10, $paginator->items());

        $nextPageUrl = $paginator->nextPageUrl();

        $this->assertNotNull($nextPageUrl);

        parse_str(
            parse_url($nextPageUrl, PHP_URL_QUERY),
            $query
        );

        $this->assertSame('Laravel', $query['keyword']);
        $this->assertSame((string) $genre->id, $query['genre']);
        $this->assertSame('newest', $query['sort']);
        $this->assertSame('2', $query['page']);

        $nextResponse = $this->get($nextPageUrl);

        $nextResponse->assertOk();

        $this->assertCount(
            1,
            $nextResponse->viewData('books')->items()
        );
    }

    // 全ジャンルがBladeに渡されること
    public function test_book_list_includes_all_genres(): void
    {
        $genres = Genre::factory()->count(3)->create();

        $response = $this->get(route('books.index'));

        $response->assertOk();

        $this->assertEqualsCanonicalizing(
            $genres->modelKeys(),
            $response->viewData('genres')->modelKeys()
        );
    }

    // 不正な検索条件が拒否されること
    public function test_invalid_search_conditions_are_rejected(): void
    {
        $response = $this->from(route('books.index'))
            ->get(route('books.index', [
                'keyword' => str_repeat('a', 256),
                'genre' => 999999,
                'sort' => 'invalid',
                'page' => 0,
            ]));

        $response->assertRedirect(route('books.index'));

        $response->assertSessionHasErrors([
            'keyword',
            'genre',
            'sort',
            'page',
        ]);
    }
}
