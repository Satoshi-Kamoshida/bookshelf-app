<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthFeatureTest extends TestCase
{
    use RefreshDatabase;

    // 未認証ユーザーがログイン画面および会員登録画面を表示できること
    public function test_guest_can_view_login_and_registration_pages(): void
    {
        $this->get('/login')->assertOk();
        $this->get('/register')->assertOk();
    }

    // 未認証ユーザーが認証必須画面にアクセスした場合にリダイレクトされること
    public function test_guest_is_redirected_from_protected_pages(): void
    {
        $this->get(route('books.create'))->assertRedirect(route('login'));
        $this->get(route('favorites.index'))->assertRedirect(route('login'));
        $this->get(route('genres.index'))->assertRedirect(route('login'));
    }

    // 認証済みユーザーがトップ画面を表示できること
    public function test_authenticated_user_can_access_public_home(): void
    {
        $this->actingAs(User::factory()->create())->get(route('books.index'))->assertOk();
    }

    // ログイン済みユーザーがログイン画面または会員登録画面にアクセスした場合に書籍一覧画面へリダイレクトされること
    public function test_authenticated_user_is_redirected_from_guest_pages(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/login')
            ->assertRedirect(route('books.index'));

        $this->actingAs($user)
            ->get('/register')
            ->assertRedirect(route('books.index'));
    }

    // ユーザーが正常に会員登録できること
    public function test_user_can_register(): void
    {
        $response = $this->post('/register', [
            'name' => 'テストユーザー',
            'email' => 'test@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $response->assertSessionHasNoErrors();

        $this->assertDatabaseHas('users', [
            'name' => 'テストユーザー',
            'email' => 'test@example.com',
        ]);

        $user = User::where('email', 'test@example.com')->firstOrFail();

        $this->assertTrue(
            Hash::check('password123', $user->password)
        );

        $this->assertAuthenticatedAs($user);

        $response->assertRedirect();
    }

    // 必須項目が未入力の場合に会員登録できないこと
    public function test_registration_requires_fields(): void
    {
        $response = $this->post('/register', [
            'name' => '',
            'email' => '',
            'password' => '',
        ]);

        $response->assertSessionHasErrors([
            'name',
            'email',
            'password',
        ]);

        $this->assertGuest();

        $this->assertDatabaseCount('users', 0);
    }

    // 登録済みのメールアドレスでは会員登録できないこと
    public function test_registration_rejects_duplicate_email(): void
    {
        $user = User::factory()->create();

        $response = $this->post('/register', [
            'name' => 'テストユーザー',
            'email' => $user->email,
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $response->assertSessionHasErrors('email');

        $this->assertGuest();

        $this->assertDatabaseCount('users', 1);
    }

    // 正しいメールアドレスとパスワードでログインできること
    public function test_user_can_login(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('password123'),
        ]);

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'password123',
        ]);

        $response->assertSessionHasNoErrors();

        $this->assertAuthenticatedAs($user);

        $response->assertRedirect();
    }

    // 誤ったパスワードではログインできないこと
    public function test_user_cannot_login_with_invalid_password(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('password123'),
        ]);

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);

        $response->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    // ログイン済みユーザーはログアウトできること
    public function test_user_can_logout(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->post('/logout');

        $this->assertGuest();

        $response->assertRedirect();
    }
}
