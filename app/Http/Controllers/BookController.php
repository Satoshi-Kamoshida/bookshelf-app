<?php

namespace App\Http\Controllers;

use App\Http\Requests\IndexBookRequest;
use App\Http\Requests\StoreBookRequest;
use App\Http\Requests\UpdateBookRequest;
use App\Models\Book;
use App\Models\Genre;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;

class BookController extends Controller
{
    // 書籍一覧を検索・絞り込み・並び替えして表示する。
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

    public function show(Book $book)
    {
        return view('books.show', compact('book'));
    }

    public function create()
    {

        $genres = Genre::all();

        return view('books.create', compact('genres'));
    }

    public function store(StoreBookRequest $request)
    {
        $validated = $request->validated();

        $genreIds = $validated['genres'];
        unset($validated['genres']);

        $validated['user_id'] = auth()->id();

        $book = Book::create($validated);

        $book->genres()->sync($genreIds);

        return redirect()->route('books.index')
            ->with('success', '書籍登録に成功しました。');
    }

    public function edit(Book $book)
    {
        $this->authorize('update', $book);
        $genres = Genre::all();

        return view('books.edit', compact('book', 'genres'));
    }

    public function update(UpdateBookRequest $request, Book $book)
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

    public function destroy(Book $book)
    {
        $this->authorize('delete', $book);

        $book->genres()->detach();
        $book->delete();

        return redirect()->route('books.index')
            ->with('success', '書籍を削除しました。');
    }
}
