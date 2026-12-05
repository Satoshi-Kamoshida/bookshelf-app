<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReviewFeatureTest extends TestCase
{
    use RefreshDatabase;

    // 認証済みユーザーが書籍にレビューを投稿できること
    public function test_user_can_post_review(): void
    {
        $user = User::factory()->create();
        $book = Book::factory()->create();
        $this->actingAs($user)->post(route('reviews.store', $book), [
            'rating' => 5, 'comment' => 'とても良い本でした。',
        ])->assertRedirect(route('books.show', $book))->assertSessionHas('success');
        $this->assertDatabaseHas('reviews', [
            'book_id' => $book->id, 'user_id' => $user->id, 'rating' => 5,
            'comment' => 'とても良い本でした。',
        ]);
    }

    // 評価が許容範囲（1〜5）を超える場合にバリデーションエラーが発生すること
    public function test_rating_must_be_between_one_and_five(): void
    {
        $user = User::factory()->create();
        $book = Book::factory()->create();
        $this->actingAs($user)->from(route('books.show', $book))
            ->post(route('reviews.store', $book), ['rating' => 6])
            ->assertRedirect(route('books.show', $book))->assertSessionHasErrors('rating');
    }

    // レビューの投稿者が自身のレビューの編集画面にアクセスできること
    public function test_owner_can_access_review_edit_page(): void
    {
        $user = User::factory()->create();

        $review = Review::factory()->create([
            'user_id' => $user->id,
        ]);

        $this->actingAs($user)
            ->get(route('reviews.edit', $review))
            ->assertOk()
            ->assertViewIs('reviews.edit')
            ->assertViewHas('review', function ($actualReview) use ($review) {
                return $actualReview->id === $review->id;
            });
    }

    // レビューの投稿者以外はレビューの編集画面にアクセスできないこと
    public function test_non_owner_cannot_access_review_edit_page(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();

        $review = Review::factory()->create([
            'user_id' => $owner->id,
        ]);

        $this->actingAs($other)
            ->get(route('reviews.edit', $review))
            ->assertForbidden();
    }

    // レビューの投稿者が自身のレビューを編集・削除できること
    public function test_owner_can_edit_and_delete_review(): void
    {
        $user = User::factory()->create();
        $review = Review::factory()->for($user)->create();
        $this->actingAs($user)->get(route('reviews.edit', $review))->assertOk();
        $this->put(route('reviews.update', $review), ['rating' => 4, 'comment' => '更新コメント'])
            ->assertRedirect(route('books.show', $review->book));
        $this->assertDatabaseHas('reviews', ['id' => $review->id, 'rating' => 4, 'comment' => '更新コメント']);
        $this->delete(route('reviews.destroy', $review))->assertRedirect();
        $this->assertDatabaseMissing('reviews', ['id' => $review->id]);
    }

    // レビューの投稿者以外はレビューを更新・削除できないこと
    public function test_non_owner_cannot_edit_or_delete_review(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $review = Review::factory()->for($owner)->create();
        $this->actingAs($other)->put(route('reviews.update', $review), ['rating' => 2, 'comment' => '不正'])
            ->assertForbidden();
        $this->delete(route('reviews.destroy', $review))->assertForbidden();
        $this->assertDatabaseHas('reviews', ['id' => $review->id]);
    }

    // ユーザーがレビューへのいいね登録および解除を行えること
    public function test_user_can_toggle_review_like(): void
    {
        $user = User::factory()->create();
        $review = Review::factory()->create();
        $this->actingAs($user)->post(route('reviews.like', $review))->assertRedirect();
        $this->assertDatabaseHas('review_likes', ['user_id' => $user->id, 'review_id' => $review->id]);
        $this->post(route('reviews.like', $review))->assertRedirect();
        $this->assertDatabaseMissing('review_likes', ['user_id' => $user->id, 'review_id' => $review->id]);
    }

    // レビュー削除時に関連するいいねも削除されること
    public function test_deleting_review_removes_related_likes(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        $book = Book::factory()->create();

        $review = Review::factory()->create([
            'user_id' => $user->id,
            'book_id' => $book->id,
        ]);

        $review->likedByUsers()->attach([
            $user->id,
            $other->id,
        ]);

        $this->actingAs($user)
            ->delete(route('reviews.destroy', $review))
            ->assertRedirect(route('books.show', $book));

        $this->assertDatabaseMissing('reviews', [
            'id' => $review->id,
        ]);

        $this->assertDatabaseMissing('review_likes', [
            'review_id' => $review->id,
        ]);

        $this->assertDatabaseHas('books', [
            'id' => $book->id,
        ]);
    }
}
