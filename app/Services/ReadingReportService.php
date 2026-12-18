<?php

namespace App\Services;

use App\Models\Genre;
use App\Models\Review;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;

class ReadingReportService
{
    // 指定されたユーザーのレビューを、書籍・ジャンル情報とともに取得する。
    public function getReviews(User $user): Collection
    {
        return $user->reviews()
            ->with('book.genres')
            ->get();
    }

    // レビュー情報から基本サマリーを集計する。
    public function getSummary(Collection $reviews): array
    {
        return [
            'total_reviews' => $reviews->count(),
            'books_read' => $reviews->unique('book_id')->count(),
            'average_rating' => (float) ($reviews->avg('rating') ?? 0),
        ];
    }

    // 評価ごとのレビュー件数を集計する。
    public function getRatingDistribution(Collection $reviews): SupportCollection
    {
        $counts = $reviews->countBy('rating');

        return collect(range(1, 5))
            ->map(fn (int $rating): int => $counts->get($rating, 0));
    }

    // 評価4以上の書籍を評価の高い順に最大5冊取得する（同一書籍に複数のレビューがある場合は最高評価を採用）。
    public function getTopRatedBooks(Collection $reviews): SupportCollection
    {
        return $reviews
            ->filter(fn (Review $review): bool => $review->rating >= 4)
            ->sortBy([
                ['rating', 'desc'],
                ['book_id', 'asc'],
            ])
            ->unique('book_id')
            ->take(5)
            ->values()
            ->map(fn (Review $review): array => [
                'id' => $review->book->id,
                'title' => $review->book->title,
                'author' => $review->book->author,
                'rating' => (int) $review->rating,
            ]);
    }

    // ジャンルごとの平均評価とレビュー件数を集計し、平均評価の高い順に最大5件取得する。
    public function getGenreRatings(Collection $reviews): SupportCollection
    {
        return $reviews
            ->toBase()
            ->flatMap(fn (Review $review): SupportCollection => $review->book->genres
                ->map(fn (Genre $genre): array => [
                    'id' => $genre->id,
                    'name' => $genre->name,
                    'rating' => $review->rating,
                ]))
            ->groupBy('id')
            ->map(fn (SupportCollection $group): array => [
                'id' => $group->first()['id'],
                'name' => $group->first()['name'],
                'count' => $group->count(),
                'average_rating' => (float) $group->avg('rating'),
            ])
            ->sortBy([
                ['average_rating', 'desc'],
                ['count', 'desc'],
                ['id', 'asc'],
            ])
            ->take(5)
            ->values();
    }
}
