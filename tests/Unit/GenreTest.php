<?php

namespace Tests\Unit;

use App\Models\Book;
use App\Models\Genre;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GenreTest extends TestCase
{
    use RefreshDatabase;

    // ジャンルに複数の書籍を紐付けられること
    public function test_genre_can_have_multiple_books(): void
    {
        $genre = Genre::factory()->create();

        $books = Book::factory()->count(3)->create();

        $genre->books()->attach($books->modelKeys());

        $this->assertCount(3, $genre->books);

        $this->assertEqualsCanonicalizing(
            $books->modelKeys(),
            $genre->books->modelKeys()
        );
    }
}
