<?php

namespace App\Http\Controllers;

use App\Enums\ReadingPlanStatus;
use App\Http\Requests\IndexReadingPlanRequest;
use App\Http\Requests\StoreReadingPlanRequest;
use App\Http\Requests\UpdateReadingPlanRequest;
use App\Models\Book;
use App\Models\ReadingPlan;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ReadingPlanController extends Controller
{
    /**
     * 読書計画一覧表示
     */
    public function index(IndexReadingPlanRequest $request): View
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validated();

        $currentStatus = $validated['status'] ?? null;

        $readingPlans = $user->readingPlans()
            ->with('book')
            ->when($currentStatus !== null, function ($query) use ($currentStatus) {
                $query->where('status', $currentStatus);
            })
            ->orderBy('target_date')
            ->orderBy('id')
            ->get();

        return view('reading-plans.index', compact(
            'readingPlans',
            'currentStatus'
        ));
    }

    /**
     * 読書計画作成画面表示
     */
    public function create(): View
    {
        $books = Book::orderBy('title')
            ->orderBy('id')
            ->get(['id', 'title', 'author']);

        return view('reading-plans.create', compact('books'));
    }

    /**
     * 新規読書計画登録
     */
    public function store(StoreReadingPlanRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validated();

        DB::transaction(function () use ($user, $validated): void {
            $lockedUser = User::query()
                ->lockForUpdate()
                ->findOrFail($user->id);

            $exists = $lockedUser->readingPlans()
                ->where('book_id', $validated['book_id'])
                ->where('status', ReadingPlanStatus::InProgress->value)
                ->exists();

            if ($exists) {
                throw ValidationException::withMessages([
                    'book_id' => 'この書籍の読書中の計画は既に存在します。',
                ]);
            }

            $lockedUser->readingPlans()->create([
                'book_id' => $validated['book_id'],
                'target_date' => $validated['target_date'],
                'status' => ReadingPlanStatus::InProgress,
                'completed_at' => null,
            ]);
        });

        return redirect()
            ->route('reading-plans.index')
            ->with('success', '読書計画を登録しました。');
    }

    /**
     * 読書計画編集画面表示
     */
    public function edit(ReadingPlan $plan): View
    {
        $this->authorize('update', $plan);

        $readingPlan = $plan->load('book');

        return view('reading-plans.edit', compact('readingPlan'));
    }

    /**
     * 読書計画更新
     */
    public function update(
        UpdateReadingPlanRequest $request,
        ReadingPlan $plan
    ): RedirectResponse {
        $this->authorize('update', $plan);

        /** @var User $user */
        $user = $request->user();

        $validated = $request->validated();

        DB::transaction(function () use ($user, $plan, $validated): void {
            $lockedUser = User::query()
                ->lockForUpdate()
                ->findOrFail($user->id);

            $lockedPlan = ReadingPlan::query()
                ->lockForUpdate()
                ->findOrFail($plan->id);

            $this->authorize('update', $lockedPlan);

            if ($lockedPlan->status === ReadingPlanStatus::Expired) {
                $exists = $lockedUser->readingPlans()
                    ->where('book_id', $lockedPlan->book_id)
                    ->where('status', ReadingPlanStatus::InProgress->value)
                    ->exists();

                if ($exists) {
                    throw ValidationException::withMessages([
                        'target_date' => 'この書籍の読書中の計画が既に存在するため、期日を変更できません。',
                    ]);
                }

                $lockedPlan->status = ReadingPlanStatus::InProgress;
            }

            $lockedPlan->target_date = $validated['target_date'];

            $lockedPlan->save();
        });

        return redirect()
            ->route('reading-plans.index')
            ->with('success', '読書計画を更新しました。');
    }

    /**
     * 読書計画を読了状態に変更する。
     */
    public function complete(ReadingPlan $plan): RedirectResponse
    {
        $this->authorize('complete', $plan);

        DB::transaction(function () use ($plan): void {
            User::query()
                ->lockForUpdate()
                ->findOrFail($plan->user_id);

            $lockedPlan = ReadingPlan::query()
                ->lockForUpdate()
                ->findOrFail($plan->id);

            $this->authorize('complete', $lockedPlan);

            $lockedPlan->status = ReadingPlanStatus::Completed;
            $lockedPlan->completed_at = now();

            $lockedPlan->save();
        });

        return redirect()
            ->route('reading-plans.index')
            ->with('success', '読書計画を読了しました。');
    }

    /**
     * 所有者の読書計画を削除する。
     */
    public function destroy(ReadingPlan $plan): RedirectResponse
    {
        $this->authorize('delete', $plan);

        DB::transaction(function () use ($plan): void {
            User::query()
                ->lockForUpdate()
                ->findOrFail($plan->user_id);

            $lockedPlan = ReadingPlan::query()
                ->lockForUpdate()
                ->findOrFail($plan->id);

            $this->authorize('delete', $lockedPlan);

            $lockedPlan->delete();
        });

        return redirect()
            ->route('reading-plans.index')
            ->with('success', '読書計画を削除しました。');
    }
}
