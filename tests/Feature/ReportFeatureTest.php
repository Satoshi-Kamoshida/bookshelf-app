<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Genre;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class ReportFeatureTest extends TestCase
{
    use RefreshDatabase;

    // 指定されたユーザー・書籍・評価でレビューを作成する。
    private function createReview(
        User $user,
        Book $book,
        int $rating
    ): Review {
        return Review::factory()->create([
            'user_id' => $user->id,
            'book_id' => $book->id,
            'rating' => $rating,
        ]);
    }

    // 指定されたユーザーで読書レポート画面にアクセスする。
    private function getReport(User $user): TestResponse
    {
        return $this->actingAs($user)
            ->get(route('reports.index'));
    }

    // 未認証ユーザーはログイン画面へリダイレクトされる
    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('reports.index'))
            ->assertRedirect(route('login'));
    }

    // 認証済みユーザーは読書レポート画面を表示できる
    public function test_authenticated_user_can_view_report(): void
    {
        $user = User::factory()->create();

        $response = $this->getReport($user);

        $response->assertOk()
            ->assertViewIs('reports.index')
            ->assertViewHas('stats')
            ->assertSee('マイ読書レポート')
            ->assertSee('総レビュー数')
            ->assertSee('読了冊数')
            ->assertSee('平均評価')
            ->assertSee('評価分布')
            ->assertSee('高評価書籍 TOP5')
            ->assertSee('ジャンル別評価傾向 TOP5');

        $stats = $response->viewData('stats');

        $this->assertArrayHasKey('summary', $stats);
        $this->assertArrayHasKey('rating_distribution', $stats);
        $this->assertArrayHasKey('top_rated_books', $stats);
        $this->assertArrayHasKey('genre_ratings', $stats);
    }

    // 基本サマリーが正しく集計される
    public function test_summary_is_calculated_correctly(): void
    {
        $user = User::factory()->create();
        $bookA = Book::factory()->create();
        $bookB = Book::factory()->create();

        $this->createReview($user, $bookA, 5);
        $this->createReview($user, $bookA, 3);
        $this->createReview($user, $bookB, 4);

        $response = $this->getReport($user);

        $response->assertOk();

        $summary = $response->viewData('stats')['summary'];

        $this->assertSame([
            'total_reviews' => 3,
            'books_read' => 2,
            'average_rating' => 4.0,
        ], $summary);
    }

    // 評価分布が正しく集計される
    public function test_rating_distribution_is_calculated_correctly(): void
    {
        $user = User::factory()->create();
        $book = Book::factory()->create();

        $this->createReview($user, $book, 1);
        $this->createReview($user, $book, 3);
        $this->createReview($user, $book, 4);
        $this->createReview($user, $book, 4);
        $this->createReview($user, $book, 5);

        $response = $this->getReport($user);

        $response->assertOk();

        $distribution = $response->viewData('stats')['rating_distribution'];

        $this->assertSame(
            [1, 0, 1, 2, 1],
            $distribution->all()
        );

        $this->assertSame(
            [0, 1, 2, 3, 4],
            $distribution->keys()->all()
        );

        $this->assertSame(5, $distribution->sum());
    }

    // 高評価書籍が仕様どおり最大5冊取得される
    public function test_top_rated_books_are_calculated_correctly(): void
    {
        $user = User::factory()->create();
        $books = Book::factory()->count(7)->create();

        $this->createReview($user, $books[0], 4);
        $this->createReview($user, $books[1], 4);
        $this->createReview($user, $books[0], 5);
        $this->createReview($user, $books[2], 5);
        $this->createReview($user, $books[3], 4);
        $this->createReview($user, $books[4], 4);
        $this->createReview($user, $books[5], 5);
        $this->createReview($user, $books[6], 3);

        $response = $this->getReport($user);

        $response->assertOk();

        $result = $response->viewData('stats')['top_rated_books'];

        $this->assertCount(5, $result);

        $this->assertSame([
            $books[0]->id,
            $books[2]->id,
            $books[5]->id,
            $books[1]->id,
            $books[3]->id,
        ], $result->pluck('id')->all());

        $this->assertSame(
            [5, 5, 5, 4, 4],
            $result->pluck('rating')->all()
        );

        $this->assertSame(
            [0, 1, 2, 3, 4],
            $result->keys()->all()
        );

        $this->assertSame([
            'id' => $books[0]->id,
            'title' => $books[0]->title,
            'author' => $books[0]->author,
            'rating' => 5,
        ], $result->first());

        $response->assertSee($books[0]->title)
            ->assertSee(
                'href="'.route('books.show', $books[0]).'"',
                false
            );
    }

    // 複数ジャンルを含むレビューが正しく集計される
    public function test_genre_ratings_are_calculated_correctly(): void
    {
        $user = User::factory()->create();

        $genreA = Genre::factory()->create([
            'name' => 'テストジャンルA',
        ]);

        $genreB = Genre::factory()->create([
            'name' => 'テストジャンルB',
        ]);

        $bookA = Book::factory()->create();
        $bookB = Book::factory()->create();

        $bookA->genres()->attach([
            $genreA->id,
            $genreB->id,
        ]);

        $bookB->genres()->attach($genreA->id);

        $this->createReview($user, $bookA, 5);
        $this->createReview($user, $bookA, 4);
        $this->createReview($user, $bookB, 3);

        $response = $this->getReport($user);

        $response->assertOk();

        $result = $response->viewData('stats')['genre_ratings'];

        $this->assertSame([
            [
                'id' => $genreB->id,
                'name' => $genreB->name,
                'count' => 2,
                'average_rating' => 4.5,
            ],
            [
                'id' => $genreA->id,
                'name' => $genreA->name,
                'count' => 3,
                'average_rating' => 4.0,
            ],
        ], $result->all());

        $response->assertSee($genreA->name)
            ->assertSee(
                'href="'.route('genres.show', $genreA).'"',
                false
            );
    }

    // ジャンル別評価が指定順で最大5件取得される
    public function test_genre_rankings_are_sorted_and_limited(): void
    {
        $user = User::factory()->create();

        $genres = collect(range(1, 6))
            ->map(fn (int $number): Genre => Genre::factory()->create([
                'name' => 'ランキング用ジャンル'.$number,
            ]));

        $books = Book::factory()->count(6)->create();

        $books->each(function (Book $book, int $index) use ($genres): void {
            $book->genres()->attach($genres[$index]->id);
        });

        $this->createReview($user, $books[0], 4);
        $this->createReview($user, $books[1], 4);
        $this->createReview($user, $books[1], 4);
        $this->createReview($user, $books[2], 5);
        $this->createReview($user, $books[3], 4);
        $this->createReview($user, $books[4], 3);
        $this->createReview($user, $books[5], 2);

        $response = $this->getReport($user);

        $response->assertOk();

        $result = $response->viewData('stats')['genre_ratings'];

        $this->assertCount(5, $result);

        $this->assertSame([
            $genres[2]->id,
            $genres[1]->id,
            $genres[0]->id,
            $genres[3]->id,
            $genres[4]->id,
        ], $result->pluck('id')->all());

        $this->assertSame(
            [5.0, 4.0, 4.0, 4.0, 3.0],
            $result->pluck('average_rating')->all()
        );

        $this->assertSame(
            [1, 2, 1, 1, 1],
            $result->pluck('count')->all()
        );

        $this->assertSame(
            [0, 1, 2, 3, 4],
            $result->keys()->all()
        );
    }

    // 他ユーザーのレビューは全ての集計から除外される
    public function test_other_users_reviews_are_excluded(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        $genre = Genre::factory()->create([
            'name' => '集計対象ジャンル',
        ]);

        $otherGenre = Genre::factory()->create([
            'name' => '集計対象外ジャンル',
        ]);

        $book = Book::factory()->create([
            'user_id' => $otherUser->id,
        ]);

        $otherBook = Book::factory()->create();

        $book->genres()->attach($genre->id);
        $otherBook->genres()->attach($otherGenre->id);

        $this->createReview($user, $book, 4);
        $this->createReview($otherUser, $book, 1);
        $this->createReview($otherUser, $otherBook, 5);

        $response = $this->getReport($user);

        $response->assertOk();

        $stats = $response->viewData('stats');

        $this->assertSame([
            'total_reviews' => 1,
            'books_read' => 1,
            'average_rating' => 4.0,
        ], $stats['summary']);

        $this->assertSame(
            [0, 0, 0, 1, 0],
            $stats['rating_distribution']->all()
        );

        $this->assertSame([
            [
                'id' => $book->id,
                'title' => $book->title,
                'author' => $book->author,
                'rating' => 4,
            ],
        ], $stats['top_rated_books']->all());

        $this->assertSame([
            [
                'id' => $genre->id,
                'name' => $genre->name,
                'count' => 1,
                'average_rating' => 4.0,
            ],
        ], $stats['genre_ratings']->all());

        $this->assertDatabaseCount('reviews', 3);
    }

    // レビューが0件でも正常に表示される
    public function test_report_is_displayed_without_reviews(): void
    {
        $user = User::factory()->create();

        $response = $this->getReport($user);

        $response->assertOk()
            ->assertSee('4星以上の書籍がありません')
            ->assertSee('ジャンルが設定された書籍のレビューがありません');

        $stats = $response->viewData('stats');

        $this->assertSame([
            'total_reviews' => 0,
            'books_read' => 0,
            'average_rating' => 0.0,
        ], $stats['summary']);

        $this->assertSame(
            [0, 0, 0, 0, 0],
            $stats['rating_distribution']->all()
        );

        $this->assertTrue(
            $stats['top_rated_books']->isEmpty()
        );

        $this->assertTrue(
            $stats['genre_ratings']->isEmpty()
        );
    }

    // ジャンル未設定・低評価のレビューが適切に処理される
    public function test_reviews_without_genres_and_low_ratings_are_handled(): void
    {
        $user = User::factory()->create();
        $book = Book::factory()->create();

        $this->createReview($user, $book, 3);

        $response = $this->getReport($user);

        $response->assertOk();

        $stats = $response->viewData('stats');

        $this->assertSame([
            'total_reviews' => 1,
            'books_read' => 1,
            'average_rating' => 3.0,
        ], $stats['summary']);

        $this->assertSame(
            [0, 0, 1, 0, 0],
            $stats['rating_distribution']->all()
        );

        $this->assertTrue(
            $stats['top_rated_books']->isEmpty()
        );

        $this->assertTrue(
            $stats['genre_ratings']->isEmpty()
        );
    }
}
