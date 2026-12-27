<?php

namespace App\Http\Controllers;

use App\Exceptions\GoogleBooksConfigurationException;
use App\Exceptions\GoogleBooksResponseException;
use App\Http\Requests\IndexBookRequest;
use App\Http\Requests\SearchBookByIsbnRequest;
use App\Http\Requests\StoreBookRequest;
use App\Http\Requests\UpdateBookRequest;
use App\Models\Book;
use App\Models\Genre;
use App\Services\GoogleBooksService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

class BookController extends Controller
{
    /**
     * 書籍一覧表示
     */
    public function index(IndexBookRequest $request): View
    {
        $validated = $request->validated();

        $query = Book::query()
            ->with('genres')
            ->withAvg('reviews', 'rating')
            ->when(
                isset($validated['keyword']),
                function (Builder $query) use ($validated): void {
                    $keyword = $validated['keyword'];

                    $query->where(function (Builder $query) use ($keyword): void {
                        $query->where('title', 'like', "%{$keyword}%")
                            ->orWhere('author', 'like', "%{$keyword}%");
                    });
                }
            )
            ->when(
                $validated['genre'] ?? null,
                function (Builder $query, int|string $genreId): void {
                    $query->whereHas('genres', function (Builder $query) use ($genreId): void {
                        $query->where('genres.id', $genreId);
                    });
                }
            );

        match ($validated['sort'] ?? 'newest') {
            'oldest' => $query->orderBy('created_at')->orderBy('id'),
            'title' => $query->orderBy('title')->orderBy('id'),
            'rating' => $query->orderByDesc('reviews_avg_rating')->orderByDesc('id'),
            'newest' => $query->orderByDesc('created_at')->orderByDesc('id'),
        };

        /** @var LengthAwarePaginator $books */
        $books = $query->paginate(10);
        $books->withQueryString();

        $genres = Genre::all();

        return view('books.index', compact('books', 'genres'));
    }

    /**
     * 書籍詳細画面表示
     */
    public function show(Book $book): View
    {
        $book->load([
            'genres',
            'reviews.user',
            'reviews.likedByUsers',
        ]);

        return view('books.show', compact('book'));
    }

    /**
     * 書籍登録画面表示
     */
    public function create(): View
    {

        $genres = Genre::all();

        return view('books.create', compact('genres'));
    }

    /**
     * 書籍登録（ジャンルを紐づける）
     */
    public function store(StoreBookRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $genreIds = $validated['genres'];
        unset($validated['genres']);

        $validated['user_id'] = auth()->id();

        DB::transaction(function () use ($validated, $genreIds): void {
            $book = Book::create($validated);

            $book->genres()->sync($genreIds);
        });

        return redirect()->route('books.index')
            ->with('success', '書籍登録に成功しました。');
    }

    /**
     * 書籍編集画面表示
     */
    public function edit(Book $book): View
    {
        $this->authorize('update', $book);
        $genres = Genre::all();

        return view('books.edit', compact('book', 'genres'));
    }

    /**
     * 書籍情報とジャンル紐付けを更新
     */
    public function update(UpdateBookRequest $request, Book $book): RedirectResponse
    {
        $this->authorize('update', $book);

        $validated = $request->validated();

        $genreIds = $validated['genres'];
        unset($validated['genres']);

        $book->update($validated);

        $book->genres()->sync($genreIds);

        return redirect()->route('books.index')
            ->with('success', '書籍情報を更新しました。');
    }

    /**
     * 書籍削除
     */
    public function destroy(Book $book): RedirectResponse
    {
        $this->authorize('delete', $book);

        $book->delete();

        return redirect()->route('books.index')
            ->with('success', '書籍を削除しました。');
    }

    /**
     * ISBNを指定して書籍情報を検索する。
     */
    public function searchByIsbn(
        SearchBookByIsbnRequest $request,
        GoogleBooksService $googleBooksService
    ): JsonResponse {
        $validated = $request->validated();

        try {
            $book = $googleBooksService->searchByIsbn($validated['isbn']);

            if ($book === null) {
                return response()->json([
                    'error' => '該当する書籍が見つかりませんでした。',
                ], 404);
            }

            return response()->json($book);

        } catch (GoogleBooksConfigurationException $e) {
            Log::error('Google Books APIの設定に問題があります。', [
                'isbn' => $validated['isbn'],
            ]);

            return response()->json([
                'error' => '書籍検索機能の設定に問題があります。',
            ], 500);

        } catch (ConnectionException $e) {
            Log::warning('Google Books APIへの接続に失敗しました。', [
                'isbn' => $validated['isbn'],
            ]);

            return response()->json([
                'error' => 'Google Books APIに接続できませんでした。',
            ], 503);

        } catch (RequestException $e) {
            Log::warning('Google Books APIが異常応答を返しました。', [
                'isbn' => $validated['isbn'],
                'status' => $e->response->status(),
            ]);

            return response()->json([
                'error' => '書籍情報の取得に失敗しました。',
            ], 502);

        } catch (GoogleBooksResponseException $e) {
            Log::warning('Google Books APIのレスポンス形式が不正です。', [
                'isbn' => $validated['isbn'],
            ]);

            return response()->json([
                'error' => '書籍情報の取得に失敗しました。',
            ], 502);
        }
    }
}
