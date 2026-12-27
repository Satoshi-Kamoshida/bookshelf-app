# bookshelf書籍レビューアプリ

<div align="right">
<p><strong>開発者：鴨志田 悟</strong></p>
<p><strong>開発開始日：2026年11月3日</strong></p>
<p><strong>開発完了締切日：2026年12月27日</strong></p>
</div>

## 概要

**BookShelf 書籍レビューアプリ**

書籍管理・レビュー、読書管理のアプリです。<br>
ユーザーは書籍を登録・閲覧し、レビューの投稿やお気に入り登録ができます。<br>
ジャンルによる分類やレビューへのいいね機能、平均評価に基づくランキング機能を備えています。<br>
更に書籍検索、ISBN検索、読書レポート、読書計画、リマインダー通知を提供します。<br>

## 機能一覧

### 基本機能

- ユーザー登録・ログイン・ログアウト
- 書籍一覧・詳細・登録・編集・削除
- レビュー投稿・編集・削除
- レビューへのいいね
- お気に入り登録・解除・一覧表示
- ジャンル管理
- 評価ランキング

### 応用機能

- 書籍検索・絞り込み・並び替え
- Google Books APIによるISBN検索
- マイ読書レポート
- 読書計画管理
- リマインダー通知・既読管理
- 日次バッチ処理
- REST API・Bearerトークン認証

## 使用技術

| 項目           | 技術・バージョン                     |
| -------------- | ------------------------------------ |
| 言語           | PHP 8.5.8                            |
| フレームワーク | Laravel 10.50.4                      |
| DB             | MySQL 8.4.10                         |
| 開発環境       | Docker / Laravel Sail                |
| DB管理ツール   | phpMyAdmin                           |
| Web認証        | Laravel Fortify                      |
| API認証        | Laravel Sanctum                      |
| フロントエンド | Blade / Tailwind CSS 3.4 / Alpine.js |
| 外部API        | Google Books API                     |

※要件書の不整合に関しまして<br>
シート3：開発プロセスにて、下記の記載がございます。<br>
技術スタック：PHP8.5<br>
コード品質担保のための指示 / ★ PHP Enum + Eloquent cast：限定された値の集合はPHP8.1<br>
→今回は、技術スタック指定の記載を優先しております（コーチ確認済み）

## ER図

![ER図](docs/ER図_最終.drawio.png)

## 画面遷移図

![画面遷移図](docs/画面遷移図_最終.drawio.png)

## 確認事項

- ISBN検索にて書籍名を検索した際、設計書シーディング要件の書籍名がISBN登録名と違う場合がございました。今回、seederでは設計書に指定の書籍名で初期データを投入する形にしております（コーチ確認済み）。

- 要件書のシート6：会員登録画面にて、ログインボタンは「アカウントをお持ちの方」となっておりますが、提供bladeでは「ログインボタン」になっている為、blade側の記述を正と致します（コーチ確認済み）。

- 「要件書／機能要件／★ ソート順を変更する」のvalue名が提供bladeと相違しておりますが、提供blade側に統一致します（コーチ確認済み）。
  ・機能要件：latest
  ・blade：newest

## 初期環境構築手順

### 1. Laravelプロジェクトの作成

以下のDockerコマンドを実行する。

```bash
docker run --rm -u "$(id -u):$(id -g)" -v "$(pwd):/var/www/html" -w /var/www/html -e COMPOSER_CACHE_DIR=/tmp/composer_cache laravelsail/php82-composer:latest composer create-project laravel/laravel:^10.0 bookshelf-app
```

### 2. Laravel Sailのインストール

#### プロジェクトディレクトリに移動

```bash
cd bookshelf-app
```

#### Laravel Sailをインストール

```bash
docker run --rm -u "$(id -u):$(id -g)" -v "$(pwd):/var/www/html" -w /var/www/html -e COMPOSER_CACHE_DIR=/tmp/composer_cache laravelsail/php82-composer:latest composer require laravel/sail --dev
```

#### Sailの設定ファイルをパブリッシュ（MySQLを選択）

```bash
docker run --rm -u "$(id -u):$(id -g)" -v "$(pwd):/var/www/html" -w /var/www/html -e COMPOSER_CACHE_DIR=/tmp/composer_cache laravelsail/php82-composer:latest php artisan sail:install --with=mysql
```

### 3. .envファイルの設定

`.env` ファイルの下記の情報を確認する。

```dotenv
DB_CONNECTION=mysql
DB_HOST=mysql
DB_PORT=3306
DB_DATABASE=laravel
DB_USERNAME=sail
DB_PASSWORD=password
```

ISBN検索機能：本人のGoogle Books APIキーを以下の環境変数に設定する。

```dotenv
GOOGLE_BOOKS_API_KEY=
```

### 4. phpMyAdminの追加

compose.yaml を開き、mysql サービスの後に以下の設定を追加する。

```yaml
phpmyadmin:
    image: "phpmyadmin:latest"
    ports:
        - "${FORWARD_PHPMYADMIN_PORT:-8080}:80"
    environment:
        PMA_HOST: mysql
        PMA_USER: "${DB_USERNAME}"
        PMA_PASSWORD: "${DB_PASSWORD}"
    networks:
        - sail
    depends_on:
        - mysql
```

### 5. Sailの起動とエイリアス設定

```bash
./vendor/bin/sail up -d
```

zshを使用している場合は、以下のコマンドでエイリアスを設定

```bash
echo "alias sail='[ -f sail ] && bash sail || bash vendor/bin/sail'" >> ~/.zshrc

exec $SHELL
```

### 6. アプリケーションキーの生成

```bash
sail artisan key:generate
```

### 7. データベースのマイグレーションと初期データ投入

```bash
sail artisan migrate --seed
```

開発環境の既存データをすべて削除して再構築する場合

```bash
sail artisan migrate:fresh --seed
```

※ 既存のデータがすべて削除されるため、実行時は注意してください。

### 8. フロントエンドのセットアップ

1. npm依存パッケージをインストール

```bash
sail npm install
```

2. Alpine.jsのインストール

```bash
sail npm install alpinejs
```

3. Tailwind CSSと @tailwindcss/forms プラグインのインストール

```bash
sail npm install -D tailwindcss@^3.4.0 @tailwindcss/forms postcss autoprefixer
```

4. 設定ファイルの生成

```bash
sail npx tailwindcss init -p
```

5. Tailwind CSSのテンプレートパス設定とforms プラグインの有効化
   tailwind.config.jsへ下記を上書きする。

```javascript
import defaultTheme from "tailwindcss/defaultTheme";
import forms from "@tailwindcss/forms";

/** @type {import('tailwindcss').Config} */
export default {
    content: [
        "./vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php",
        "./storage/framework/views/*.php",
        "./resources/views/**/*.blade.php",
    ],
    theme: {
        extend: {
            fontFamily: {
                sans: ["Figtree", ...defaultTheme.fontFamily.sans],
            },
        },
    },
    plugins: [forms],
};
```

6. 支給ファイルの組み込み

- 基本機能実装時：Basicブランチのresourcesファイルをインポートする。
- 基本機能実装完了後：Advancedブランチのresourcesファイルをインポートする。

支給元：
coachtech-prepared-file/Preparedblade-mockcase-BookShelf

7. Vite開発サーバーを起動

```bash
sail npm run dev
```

※ 開発中はVite開発サーバーを起動した状態にする。

### 9. アプリケーションへのアクセス

- アプリケーション：http://localhost
- phpMyAdmin：http://localhost:8080

### 10. Dockerコンテナの停止

```bash
sail down
```

## API仕様

### エンドポイント一覧

| HTTPメソッド | エンドポイント       | 概要         | 認証 |
| ------------ | -------------------- | ------------ | ---- |
| GET          | /api/v1/books        | 書籍一覧取得 | 不要 |
| GET          | /api/v1/books/{book} | 書籍詳細取得 | 不要 |
| POST         | /api/v1/books        | 書籍登録     | 必要 |
| PUT / PATCH  | /api/v1/books/{book} | 書籍更新     | 必要 |
| DELETE       | /api/v1/books/{book} | 書籍削除     | 必要 |

書籍の更新・削除は、登録者本人のみ実行可能です。

### 書籍一覧取得APIの検索パラメータ

| パラメータ | 概要                                   |
| ---------- | -------------------------------------- |
| keyword    | キーワード検索                         |
| genre_id   | ジャンルによる絞り込み                 |
| page       | ページ番号                             |
| per_page   | 1ページの取得件数（初期値10、最大100） |

### バッチ実行時刻

毎日20時（日本時間）<br>
※UXを考慮した時間設定→コーチ確認済み。

### バッチの手動実行

```bash
./vendor/bin/sail artisan reading-plans:process
```

## 開発環境URL

| 項目             | URL                           |
| ---------------- | ----------------------------- |
| アプリケーション | http://localhost              |
| phpMyAdmin       | http://localhost:8080         |
| 書籍一覧取得API  | http://localhost/api/v1/books |
