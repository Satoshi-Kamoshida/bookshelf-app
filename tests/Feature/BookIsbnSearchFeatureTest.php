<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BookIsbnSearchFeatureTest extends TestCase
{
    use RefreshDatabase;

    private const API_URL = 'https://www.googleapis.com/books/v1/volumes';

    private const ISBN = '9784101010014';

    private const API_KEY = 'test-google-books-api-key';

    // 各テストの共通設定を行う。
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.google_books.key' => self::API_KEY,
        ]);

        Http::preventStrayRequests();
    }

    // Google Books APIの書籍情報を生成する。
    private function volumeInfo(array $overrides = []): array
    {
        return array_replace([
            'title' => '吾輩は猫である',
            'authors' => ['夏目漱石'],
            'industryIdentifiers' => [
                [
                    'type' => 'ISBN_13',
                    'identifier' => self::ISBN,
                ],
            ],
            'publishedDate' => '2020-01-01',
            'description' => 'テスト用の書籍説明です。',
            'imageLinks' => [
                'thumbnail' => 'https://example.com/book.jpg',
            ],
        ], $overrides);
    }

    // Google Books APIの正常レスポンスを生成する。
    private function fakeBooks(array $volumes): void
    {
        Http::fake([
            self::API_URL.'*' => Http::response([
                'totalItems' => count($volumes),
                'items' => collect($volumes)
                    ->map(fn (array $volume): array => [
                        'volumeInfo' => $volume,
                    ])
                    ->all(),
            ], 200),
        ]);
    }

    // ISBN検索用のURLを生成する。
    private function isbnUrl(string $isbn = self::ISBN): string
    {
        return route('books.isbn', ['isbn' => $isbn]);
    }

    // 正常な書籍情報を取得できること
    public function test_user_can_search_book_by_isbn(): void
    {
        $this->actingAs(User::factory()->create());

        $this->fakeBooks([
            $this->volumeInfo(),
        ]);

        $this->getJson($this->isbnUrl())
            ->assertOk()
            ->assertExactJson([
                'title' => '吾輩は猫である',
                'author' => '夏目漱石',
                'published_date' => '2020-01-01',
                'description' => 'テスト用の書籍説明です。',
                'image_url' => 'https://example.com/book.jpg',
            ]);

        Http::assertSent(function (Request $request): bool {
            return str_starts_with(
                $request->url(),
                self::API_URL.'?'
            )
                && $request->method() === 'GET'
                && $request['q'] === 'isbn:'.self::ISBN
                && $request['key'] === self::API_KEY;
        });

        Http::assertSentCount(1);

        $this->assertDatabaseCount('books', 0);
    }

    // 複数の著者が結合されること
    public function test_multiple_authors_are_joined(): void
    {
        $this->actingAs(User::factory()->create());

        $this->fakeBooks([
            $this->volumeInfo([
                'authors' => ['山田太郎', '鈴木次郎'],
            ]),
        ]);

        $this->getJson($this->isbnUrl())
            ->assertOk()
            ->assertJsonPath('author', '山田太郎、鈴木次郎');
    }

    // 任意項目が欠損している場合にnullが返されること
    public function test_missing_optional_fields_return_null(): void
    {
        $this->actingAs(User::factory()->create());

        $volume = $this->volumeInfo();

        unset(
            $volume['publishedDate'],
            $volume['description'],
            $volume['imageLinks']
        );

        $this->fakeBooks([$volume]);

        $this->getJson($this->isbnUrl())
            ->assertOk()
            ->assertExactJson([
                'title' => '吾輩は猫である',
                'author' => '夏目漱石',
                'published_date' => null,
                'description' => null,
                'image_url' => null,
            ]);
    }

    // タイトル・著者が欠損している場合に空文字が返されること
    public function test_missing_title_and_authors_return_empty_strings(): void
    {
        $this->actingAs(User::factory()->create());

        $volume = $this->volumeInfo();

        unset($volume['title'], $volume['authors']);

        $this->fakeBooks([$volume]);

        $this->getJson($this->isbnUrl())
            ->assertOk()
            ->assertJsonPath('title', '')
            ->assertJsonPath('author', '');
    }

    // ISBNが完全一致する書籍が取得されること
    public function test_only_matching_isbn_is_selected(): void
    {
        $this->actingAs(User::factory()->create());

        $this->fakeBooks([
            $this->volumeInfo([
                'title' => '一致しない書籍',
                'industryIdentifiers' => [
                    [
                        'type' => 'ISBN_13',
                        'identifier' => '9784000000001',
                    ],
                ],
            ]),
            $this->volumeInfo(),
        ]);

        $this->getJson($this->isbnUrl())
            ->assertOk()
            ->assertJsonPath('title', '吾輩は猫である');
    }

    // ISBNが複数一致する場合に最初の書籍が取得されること
    public function test_first_matching_book_is_selected(): void
    {
        $this->actingAs(User::factory()->create());

        $this->fakeBooks([
            $this->volumeInfo([
                'title' => '最初の一致書籍',
            ]),
            $this->volumeInfo([
                'title' => '二番目の一致書籍',
            ]),
        ]);

        $this->getJson($this->isbnUrl())
            ->assertOk()
            ->assertJsonPath('title', '最初の一致書籍');
    }

    // 検索結果が存在しない場合に404が返されること
    public function test_search_returns_404_when_no_books_are_found(): void
    {
        $this->actingAs(User::factory()->create());

        Http::fake([
            self::API_URL.'*' => Http::response([
                'totalItems' => 0,
            ], 200),
        ]);

        $this->getJson($this->isbnUrl())
            ->assertNotFound()
            ->assertExactJson([
                'error' => '該当する書籍が見つかりませんでした。',
            ]);
    }

    // ISBNが完全一致しない場合に404が返されること
    public function test_search_returns_404_when_isbn_does_not_match(): void
    {
        $this->actingAs(User::factory()->create());

        $this->fakeBooks([
            $this->volumeInfo([
                'industryIdentifiers' => [
                    [
                        'type' => 'ISBN_13',
                        'identifier' => '9784000000001',
                    ],
                ],
            ]),
            $this->volumeInfo([
                'industryIdentifiers' => [
                    [
                        'type' => 'ISBN_10',
                        'identifier' => self::ISBN,
                    ],
                ],
            ]),
        ]);

        $this->getJson($this->isbnUrl())
            ->assertNotFound()
            ->assertExactJson([
                'error' => '該当する書籍が見つかりませんでした。',
            ]);
    }

    // 不正なISBNが拒否されること
    #[DataProvider('invalidIsbnProvider')]
    public function test_invalid_isbn_is_rejected(string $isbn): void
    {
        $this->actingAs(User::factory()->create());

        Http::fake();

        $this->getJson($this->isbnUrl($isbn))
            ->assertUnprocessable()
            ->assertExactJson([
                'error' => 'ISBNは半角数字13桁で入力してください。',
            ]);

        Http::assertNothingSent();
    }

    // 不正なISBNのテストデータを返す。
    public static function invalidIsbnProvider(): array
    {
        return [
            '12 digits' => ['978410101001'],
            '14 digits' => ['97841010100144'],
            'alphabet' => ['ABCDEFGHIJKLM'],
            'full-width digits' => ['９７８４１０１０１００１４'],
        ];
    }

    // 不完全・不正な出版日がnullに変換されること
    #[DataProvider('invalidPublishedDateProvider')]
    public function test_invalid_published_date_returns_null(
        ?string $publishedDate
    ): void {
        $this->actingAs(User::factory()->create());

        $this->fakeBooks([
            $this->volumeInfo([
                'publishedDate' => $publishedDate,
            ]),
        ]);

        $this->getJson($this->isbnUrl())
            ->assertOk()
            ->assertJsonPath('published_date', null);
    }

    // 不完全・不正な出版日のテストデータを返す。
    public static function invalidPublishedDateProvider(): array
    {
        return [
            'year only' => ['2020'],
            'year and month' => ['2020-01'],
            'invalid calendar date' => ['2020-02-30'],
            'invalid format' => ['2020/01/01'],
            'null' => [null],
        ];
    }

    // 未来の出版日がnullに変換されること
    public function test_future_published_date_returns_null(): void
    {
        $this->actingAs(User::factory()->create());

        $this->fakeBooks([
            $this->volumeInfo([
                'publishedDate' => now()->addYear()->toDateString(),
            ]),
        ]);

        $this->getJson($this->isbnUrl())
            ->assertOk()
            ->assertJsonPath('published_date', null);
    }

    // 未ログインユーザーはISBN検索できないこと
    public function test_guest_cannot_search_book_by_isbn(): void
    {
        Http::fake();

        $this->getJson($this->isbnUrl())
            ->assertUnauthorized();

        Http::assertNothingSent();
    }

    // APIキー未設定の場合に500が返されること
    public function test_missing_api_key_returns_500(): void
    {
        $this->actingAs(User::factory()->create());

        config([
            'services.google_books.key' => null,
        ]);

        Http::fake();

        $this->getJson($this->isbnUrl())
            ->assertStatus(500)
            ->assertExactJson([
                'error' => '書籍検索機能の設定に問題があります。',
            ]);

        Http::assertNothingSent();
    }

    // 外部APIの異常応答時に502が返されること
    #[DataProvider('upstreamErrorStatusProvider')]
    public function test_upstream_error_returns_502(int $status): void
    {
        $this->actingAs(User::factory()->create());

        Http::fake([
            self::API_URL.'*' => Http::response([
                'error' => [
                    'message' => 'Internal error: '.self::API_KEY,
                ],
            ], $status),
        ]);

        $this->getJson($this->isbnUrl())
            ->assertStatus(502)
            ->assertExactJson([
                'error' => '書籍情報の取得に失敗しました。',
            ])
            ->assertDontSee(self::API_KEY);
    }

    // 外部APIの異常ステータスを返す。
    public static function upstreamErrorStatusProvider(): array
    {
        return [
            'bad request' => [400],
            'forbidden' => [403],
            'too many requests' => [429],
            'internal server error' => [500],
        ];
    }

    // 外部APIへの接続失敗時に503が返されること
    public function test_connection_failure_returns_503(): void
    {
        $this->actingAs(User::factory()->create());

        Http::fake(function (Request $request) {
            throw new ConnectionException(
                'Simulated connection failure: '.self::API_KEY
            );
        });

        $this->getJson($this->isbnUrl())
            ->assertStatus(503)
            ->assertExactJson([
                'error' => 'Google Books APIに接続できませんでした。',
            ])
            ->assertDontSee(self::API_KEY);
    }

    // 不正なJSONの場合に502が返されること
    public function test_invalid_json_returns_502(): void
    {
        $this->actingAs(User::factory()->create());

        Http::fake([
            self::API_URL.'*' => Http::response(
                'invalid-json',
                200,
                ['Content-Type' => 'application/json']
            ),
        ]);

        $this->getJson($this->isbnUrl())
            ->assertStatus(502)
            ->assertExactJson([
                'error' => '書籍情報の取得に失敗しました。',
            ]);
    }

    // 不正なレスポンス構造の場合に502が返されること
    #[DataProvider('invalidResponseProvider')]
    public function test_invalid_response_structure_returns_502(
        array $data
    ): void {
        $this->actingAs(User::factory()->create());

        Http::fake([
            self::API_URL.'*' => Http::response($data, 200),
        ]);

        $this->getJson($this->isbnUrl())
            ->assertStatus(502)
            ->assertExactJson([
                'error' => '書籍情報の取得に失敗しました。',
            ]);
    }

    // 不正なレスポンス構造のテストデータを返す。
    public static function invalidResponseProvider(): array
    {
        return [
            'missing totalItems' => [
                ['unexpected' => true],
            ],
            'invalid totalItems type' => [
                ['totalItems' => '1'],
            ],
            'negative totalItems' => [
                ['totalItems' => -1],
            ],
            'missing items' => [
                ['totalItems' => 1],
            ],
            'invalid items type' => [
                ['totalItems' => 1, 'items' => 'invalid'],
            ],
            'missing volumeInfo' => [
                [
                    'totalItems' => 1,
                    'items' => [['unexpected' => true]],
                ],
            ],
        ];
    }

    // 著者情報のデータ型が不正な場合に502が返されること
    public function test_invalid_authors_return_502(): void
    {
        $this->actingAs(User::factory()->create());

        $this->fakeBooks([
            $this->volumeInfo([
                'authors' => ['夏目漱石', 123],
            ]),
        ]);

        $this->getJson($this->isbnUrl())
            ->assertStatus(502)
            ->assertExactJson([
                'error' => '書籍情報の取得に失敗しました。',
            ]);
    }

    // 文字列項目のデータ型が不正な場合に502が返されること
    public function test_invalid_string_field_returns_502(): void
    {
        $this->actingAs(User::factory()->create());

        $this->fakeBooks([
            $this->volumeInfo([
                'title' => ['invalid'],
            ]),
        ]);

        $this->getJson($this->isbnUrl())
            ->assertStatus(502)
            ->assertExactJson([
                'error' => '書籍情報の取得に失敗しました。',
            ]);
    }

    // 既存ISBNの検索によってDBが変更されないこと
    public function test_search_does_not_modify_existing_book(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        $book = Book::factory()->create([
            'user_id' => $user->id,
            'isbn' => self::ISBN,
            'title' => '既存の書籍タイトル',
        ]);

        $original = $book->fresh()->getAttributes();

        $this->fakeBooks([
            $this->volumeInfo(),
        ]);

        $this->getJson($this->isbnUrl())
            ->assertOk()
            ->assertJsonPath('title', '吾輩は猫である');

        $this->assertDatabaseCount('books', 1);

        $this->assertSame(
            $original,
            $book->fresh()->getAttributes()
        );
    }
}
