<?php

namespace App\Services;

use App\Exceptions\GoogleBooksConfigurationException;
use App\Exceptions\GoogleBooksResponseException;
use Illuminate\Support\Facades\Http;

class GoogleBooksService
{
    private const API_URL = 'https://www.googleapis.com/books/v1/volumes';

    // ISBNを指定してGoogle Books APIから書籍情報を取得する。
    public function searchByIsbn(string $isbn): ?array
    {
        $apiKey = config('services.google_books.key');

        if (! is_string($apiKey) || blank($apiKey)) {
            throw new GoogleBooksConfigurationException(
                'Google Books APIキーが設定されていません。'
            );
        }

        $response = Http::acceptJson()
            ->connectTimeout(5)
            ->timeout(10)
            ->get(self::API_URL, [
                'q' => 'isbn:'.$isbn,
                'key' => $apiKey,
            ]);

        $response->throw();

        if (! $response->successful()) {
            throw new GoogleBooksResponseException(
                'Google Books APIから正常な応答がありませんでした。'
            );
        }

        $data = $response->json();

        if (
            ! is_array($data)
            || ! isset($data['totalItems'])
            || ! is_int($data['totalItems'])
            || $data['totalItems'] < 0
        ) {
            throw new GoogleBooksResponseException(
                'Google Books APIのレスポンス形式が不正です。'
            );
        }

        $items = $data['items'] ?? [];

        if (
            ! is_array($items)
            || ($data['totalItems'] > 0 && empty($items))
        ) {
            throw new GoogleBooksResponseException(
                'Google Books APIの検索結果の形式が不正です。'
            );
        }

        $volumeInfo = collect($items)
            ->map(function (mixed $item): array {
                if (
                    ! is_array($item)
                    || ! isset($item['volumeInfo'])
                    || ! is_array($item['volumeInfo'])
                ) {
                    throw new GoogleBooksResponseException(
                        'Google Books APIの書籍情報の形式が不正です。'
                    );
                }

                return $item['volumeInfo'];
            })
            ->first(function (array $volumeInfo) use ($isbn): bool {
                $identifiers = $volumeInfo['industryIdentifiers'] ?? [];

                if (! is_array($identifiers)) {
                    throw new GoogleBooksResponseException(
                        'Google Books APIのISBN情報の形式が不正です。'
                    );
                }

                return collect($identifiers)
                    ->contains(function (mixed $identifier) use ($isbn): bool {
                        if (! is_array($identifier)) {
                            throw new GoogleBooksResponseException(
                                'Google Books APIのISBN情報の形式が不正です。'
                            );
                        }

                        return ($identifier['type'] ?? null) === 'ISBN_13'
                            && ($identifier['identifier'] ?? null) === $isbn;
                    });
            });

        if ($volumeInfo === null) {
            return null;
        }

        $authors = $volumeInfo['authors'] ?? [];

        if (
            ! is_array($authors)
            || ! collect($authors)->every(
                fn (mixed $author): bool => is_string($author)
            )
        ) {
            throw new GoogleBooksResponseException(
                'Google Books APIの著者情報の形式が不正です。'
            );
        }

        $imageLinks = $volumeInfo['imageLinks'] ?? [];

        if (! is_array($imageLinks)) {
            throw new GoogleBooksResponseException(
                'Google Books APIの画像情報の形式が不正です。'
            );
        }

        return [
            'title' => $this->normalizeString($volumeInfo['title'] ?? null) ?? '',
            'author' => implode('、', $authors),
            'published_date' => $this->normalizePublishedDate(
                $this->normalizeString($volumeInfo['publishedDate'] ?? null)
            ),
            'description' => $this->normalizeString(
                $volumeInfo['description'] ?? null
            ),
            'image_url' => $this->normalizeString(
                $imageLinks['thumbnail'] ?? null
            ),
        ];
    }

    // 文字列項目のデータ型を検証する。
    private function normalizeString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        if (! is_string($value)) {
            throw new GoogleBooksResponseException(
                'Google Books APIの文字列項目の形式が不正です。'
            );
        }

        return $value;
    }

    // 出版日をYYYY-MM-DD形式に統一する。不完全な日付、不正な日付、未来の日付はnullを返す。

    private function normalizePublishedDate(?string $publishedDate): ?string
    {
        if (
            $publishedDate === null
            || ! preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $publishedDate)
        ) {
            return null;
        }

        [$year, $month, $day] = explode('-', $publishedDate);

        if (! checkdate((int) $month, (int) $day, (int) $year)) {
            return null;
        }

        if ($publishedDate > now()->toDateString()) {
            return null;
        }

        return $publishedDate;
    }
}
