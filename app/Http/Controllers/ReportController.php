<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\ReadingReportService;
use Illuminate\View\View;

class ReportController extends Controller
{
    /**
     * ログインユーザーの読書レポートを表示する。
     */
    public function index(ReadingReportService $readingReportService): View
    {
        /** @var User $user */
        $user = auth()->user();

        $reviews = $readingReportService->getReviews($user);

        $stats = [
            'summary' => $readingReportService->getSummary($reviews),
            'rating_distribution' => $readingReportService->getRatingDistribution($reviews),
            'top_rated_books' => $readingReportService->getTopRatedBooks($reviews),
            'genre_ratings' => $readingReportService->getGenreRatings($reviews),
        ];

        return view('reports.index', compact('stats'));
    }
}
