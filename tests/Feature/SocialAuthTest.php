<?php

namespace Tests\Feature;

use App\Enums\RoleEnum;
use App\Enums\SocialProviderEnum;
use App\Enums\UserStatusEnum;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\UserAddon;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Passport\ClientRepository;
use Laravel\Socialite\Socialite;
use Laravel\Socialite\Two\GoogleProvider;
use Laravel\Socialite\Two\User as SocialiteUser;
use Mockery;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SocialAuthTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.google', [
            'client_id' => 'test-google-client-id',
            'client_secret' => 'test-google-client-secret',
            'redirect' => 'http://localhost:8000/api/auth/social/google/callback',
        ]);

        app(ClientRepository::class)->createPersonalAccessGrantClient('Test Personal Access Client', 'users');

        Role::query()->firstOrCreate([
            'name' => RoleEnum::USER->value,
            'guard_name' => 'web',
        ]);
    }

    public function test_redirect_returns_google_authorization_url(): void
    {
        Socialite::fake('google');

        $response = $this->getJson('/api/auth/social/google/redirect');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.provider', 'google')
            ->assertJsonPath('data.url', 'https://socialite.fake/google/authorize');
    }

    public function test_redirect_builds_stateless_google_oauth_url_without_state_parameter(): void
    {
        $response = $this->getJson('/api/auth/social/google/redirect');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.provider', 'google');

        $url = (string) $response->json('data.url');
        $parsed = parse_url($url);
        parse_str($parsed['query'] ?? '', $query);

        $this->assertSame('accounts.google.com', $parsed['host'] ?? null);
        $this->assertSame('test-google-client-id', $query['client_id'] ?? null);
        $this->assertSame('http://localhost:8000/api/auth/social/google/callback', $query['redirect_uri'] ?? null);
        $this->assertSame('code', $query['response_type'] ?? null);
        $this->assertArrayNotHasKey('state', $query);
    }

    public function test_unsupported_provider_returns_not_found(): void
    {
        $response = $this->getJson('/api/auth/social/github/redirect');

        $response->assertNotFound();
    }

    public function test_callback_registers_new_user_stores_encrypted_tokens_and_issues_usable_passport_token(): void
    {
        Socialite::fake('google', SocialiteUser::fake([
            'id' => 'google-user-101',
            'name' => 'Sophea Sok',
            'email' => 'Sophea@example.com',
            'avatar' => 'https://lh3.googleusercontent.com/a/example',
            'token' => 'google-access-token-secret',
            'refreshToken' => 'google-refresh-token-secret',
            'expiresIn' => 3600,
            'email_verified' => true,
        ]));

        $response = $this->getJson('/api/auth/social/google/callback?code=sample-code');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('token.tokenType', 'Bearer')
            ->assertJsonPath('data.email', 'sophea@example.com')
            ->assertJsonPath('data.name', 'Sophea Sok')
            ->assertJsonPath('data.status', UserStatusEnum::ACTIVE->value)
            ->assertJsonPath('data.profile_path', 'https://lh3.googleusercontent.com/a/example')
            ->assertJsonPath('data.profile_url', 'https://lh3.googleusercontent.com/a/example')
            ->assertJsonPath('data.roles.0', RoleEnum::USER->value);

        $accessToken = $response->json('token.accessToken');
        $this->assertNotEmpty($accessToken);

        $user = User::query()->where('email', 'sophea@example.com')->firstOrFail();
        $this->assertNotNull($user->email_verified_at);
        $this->assertSame('user', $user->user_type);
        $this->assertDatabaseHas('user_addons', [
            'user_id' => $user->id,
            'profile_path' => 'https://lh3.googleusercontent.com/a/example',
        ]);

        $socialAccount = SocialAccount::query()
            ->where('user_id', $user->id)
            ->where('provider', SocialProviderEnum::GOOGLE->value)
            ->firstOrFail();

        $this->assertSame('google-user-101', $socialAccount->provider_id);
        $this->assertSame('google-access-token-secret', $socialAccount->provider_token);
        $this->assertSame('google-refresh-token-secret', $socialAccount->provider_refresh_token);
        $this->assertNotNull($socialAccount->token_expires_at);

        $rawToken = DB::table('social_accounts')
            ->where('id', $socialAccount->id)
            ->value('provider_token');
        $this->assertNotSame('google-access-token-secret', $rawToken);

        $serialized = $socialAccount->toArray();
        $this->assertArrayNotHasKey('provider_token', $serialized);
        $this->assertArrayNotHasKey('provider_refresh_token', $serialized);

        $meResponse = $this->withToken($accessToken)->getJson('/api/me');
        $meResponse->assertOk()
            ->assertJsonPath('data.email', 'sophea@example.com')
            ->assertJsonPath('data.profile_path', 'https://lh3.googleusercontent.com/a/example')
            ->assertJsonPath('data.profile_url', 'https://lh3.googleusercontent.com/a/example');
    }

    public function test_callback_links_existing_user_by_verified_email_without_duplicating_user(): void
    {
        $user = User::factory()->unverified()->create([
            'email' => 'dara@example.com',
            'status' => UserStatusEnum::ACTIVE->value,
        ]);

        Socialite::fake('google', SocialiteUser::fake([
            'id' => 'google-user-202',
            'name' => 'Dara Chan',
            'email' => 'dara@example.com',
            'avatar' => 'https://lh3.googleusercontent.com/a/dara',
            'email_verified' => true,
        ]));

        $response = $this->getJson('/api/auth/social/google/callback?code=sample-code');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.id', $user->id)
            ->assertJsonPath('data.profile_path', 'https://lh3.googleusercontent.com/a/dara')
            ->assertJsonPath('data.profile_url', 'https://lh3.googleusercontent.com/a/dara');

        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseHas('social_accounts', [
            'user_id' => $user->id,
            'provider' => SocialProviderEnum::GOOGLE->value,
            'provider_id' => 'google-user-202',
        ]);
        $this->assertDatabaseHas('user_addons', [
            'user_id' => $user->id,
            'profile_path' => 'https://lh3.googleusercontent.com/a/dara',
        ]);
        $this->assertNotNull($user->refresh()->email_verified_at);
    }

    public function test_callback_updates_existing_social_account_and_preserves_refresh_token_when_omitted(): void
    {
        $user = User::factory()->create([
            'email' => 'vanna@example.com',
            'status' => UserStatusEnum::ACTIVE->value,
        ]);

        $socialAccount = SocialAccount::factory()->for($user)->create([
            'provider' => SocialProviderEnum::GOOGLE,
            'provider_id' => 'google-user-303',
            'provider_token' => 'initial-access-token',
            'provider_refresh_token' => 'initial-refresh-token',
        ]);

        Socialite::fake('google', SocialiteUser::fake([
            'id' => 'google-user-303',
            'name' => $user->name,
            'email' => $user->email,
            'token' => 'rotated-access-token',
            'refreshToken' => null,
            'expiresIn' => 1800,
        ]));

        $response = $this->getJson('/api/auth/social/google/callback?code=sample-code');

        $response->assertOk()
            ->assertJsonPath('data.id', $user->id);

        $this->assertDatabaseCount('social_accounts', 1);

        $socialAccount->refresh();
        $this->assertSame('rotated-access-token', $socialAccount->provider_token);
        $this->assertSame('initial-refresh-token', $socialAccount->provider_refresh_token);
    }

    public function test_callback_rejects_unverified_email_when_linking_existing_user(): void
    {
        User::factory()->create([
            'email' => 'protected@example.com',
            'status' => UserStatusEnum::ACTIVE->value,
        ]);

        Socialite::fake('google', SocialiteUser::fake([
            'id' => 'google-user-404',
            'name' => 'Attacker',
            'email' => 'protected@example.com',
            'email_verified' => false,
        ]));

        $response = $this->getJson('/api/auth/social/google/callback?code=sample-code');

        $response->assertStatus(400);
        $this->assertDatabaseCount('social_accounts', 0);
    }

    public function test_callback_rejects_inactive_user(): void
    {
        $user = User::factory()->create([
            'email' => 'blocked@example.com',
            'status' => UserStatusEnum::INACTIVE->value,
        ]);

        SocialAccount::factory()->for($user)->create([
            'provider' => SocialProviderEnum::GOOGLE,
            'provider_id' => 'google-user-505',
        ]);

        Socialite::fake('google', SocialiteUser::fake([
            'id' => 'google-user-505',
            'name' => $user->name,
            'email' => $user->email,
        ]));

        $response = $this->getJson('/api/auth/social/google/callback?code=sample-code');

        $response->assertStatus(403);
    }

    public function test_callback_returns_unauthorized_when_provider_exchange_fails(): void
    {
        $provider = Mockery::mock(GoogleProvider::class);
        $provider->shouldReceive('stateless')->once()->andReturnSelf();
        $provider->shouldReceive('user')->once()->andThrow(new \RuntimeException('Invalid OAuth code'));

        Socialite::shouldReceive('driver')
            ->once()
            ->with('google')
            ->andReturn($provider);

        $response = $this->getJson('/api/auth/social/google/callback?code=bad-code');

        $response->assertUnauthorized()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Social authentication failed.');
    }

    public function test_token_endpoint_authenticates_user_from_provider_token(): void
    {
        $fakeUser = SocialiteUser::fake([
            'id' => 'google-mobile-606',
            'name' => 'Bopha Keo',
            'email' => 'bopha@example.com',
            'token' => 'client-google-token',
            'refreshToken' => null,
            'expiresIn' => 3600,
            'email_verified' => true,
        ]);

        $provider = Mockery::mock(GoogleProvider::class);
        $provider->shouldReceive('stateless')->once()->andReturnSelf();
        $provider->shouldReceive('userFromToken')
            ->once()
            ->with('client-google-token')
            ->andReturn($fakeUser);

        Socialite::shouldReceive('driver')
            ->once()
            ->with('google')
            ->andReturn($provider);

        $response = $this->postJson('/api/auth/social/google/token', [
            'token' => 'client-google-token',
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('token.tokenType', 'Bearer')
            ->assertJsonPath('data.email', 'bopha@example.com');

        $this->assertNotEmpty($response->json('token.accessToken'));
        $this->assertDatabaseHas('social_accounts', [
            'provider' => SocialProviderEnum::GOOGLE->value,
            'provider_id' => 'google-mobile-606',
        ]);
    }

    public function test_token_endpoint_validates_required_token(): void
    {
        $response = $this->postJson('/api/auth/social/google/token', []);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['token']);
    }

    public function test_callback_falls_back_to_raw_picture_when_avatar_is_missing(): void
    {
        $socialiteUser = (new SocialiteUser)
            ->setRaw([
                'picture' => 'https://lh3.googleusercontent.com/a/raw-picture',
                'email_verified' => true,
            ])
            ->map([
                'id' => 'google-user-raw-707',
                'name' => 'Rithy Meas',
                'email' => 'rithy@example.com',
                'avatar' => null,
            ]);

        Socialite::fake('google', $socialiteUser);

        $response = $this->getJson('/api/auth/social/google/callback?code=sample-code');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.profile_path', 'https://lh3.googleusercontent.com/a/raw-picture')
            ->assertJsonPath('data.profile_url', 'https://lh3.googleusercontent.com/a/raw-picture');

        $user = User::query()->where('email', 'rithy@example.com')->firstOrFail();

        $this->assertDatabaseHas('user_addons', [
            'user_id' => $user->id,
            'profile_path' => 'https://lh3.googleusercontent.com/a/raw-picture',
        ]);
    }

    public function test_callback_preserves_locally_uploaded_profile_picture_on_google_relogin(): void
    {
        $user = User::factory()->create([
            'email' => 'custom-avatar@example.com',
            'status' => UserStatusEnum::ACTIVE->value,
        ]);

        SocialAccount::factory()->for($user)->create([
            'provider' => SocialProviderEnum::GOOGLE,
            'provider_id' => 'google-user-808',
        ]);

        UserAddon::query()->create([
            'user_id' => $user->id,
            'profile_path' => 'profiles/custom-avatar.png',
        ]);

        Socialite::fake('google', SocialiteUser::fake([
            'id' => 'google-user-808',
            'name' => $user->name,
            'email' => $user->email,
            'avatar' => 'https://lh3.googleusercontent.com/a/new-google-avatar',
            'email_verified' => true,
        ]));

        $response = $this->getJson('/api/auth/social/google/callback?code=sample-code');

        $response->assertOk()
            ->assertJsonPath('data.id', $user->id)
            ->assertJsonPath('data.profile_path', 'profiles/custom-avatar.png')
            ->assertJsonPath('data.profile_url', Storage::disk('public')->url('profiles/custom-avatar.png'));

        $this->assertDatabaseHas('user_addons', [
            'user_id' => $user->id,
            'profile_path' => 'profiles/custom-avatar.png',
        ]);
    }

    public function test_callback_skips_google_sync_when_existing_profile_path_is_already_set(): void
    {
        $user = User::factory()->create([
            'email' => 'existing-google-avatar@example.com',
            'status' => UserStatusEnum::ACTIVE->value,
        ]);

        SocialAccount::factory()->for($user)->create([
            'provider' => SocialProviderEnum::GOOGLE,
            'provider_id' => 'google-user-909',
        ]);

        UserAddon::query()->create([
            'user_id' => $user->id,
            'profile_path' => 'https://lh3.googleusercontent.com/a/original-avatar',
        ]);

        Socialite::fake('google', SocialiteUser::fake([
            'id' => 'google-user-909',
            'name' => $user->name,
            'email' => $user->email,
            'avatar' => 'https://lh3.googleusercontent.com/a/different-avatar',
            'email_verified' => true,
        ]));

        $response = $this->getJson('/api/auth/social/google/callback?code=sample-code');

        $response->assertOk()
            ->assertJsonPath('data.id', $user->id)
            ->assertJsonPath('data.profile_path', 'https://lh3.googleusercontent.com/a/original-avatar')
            ->assertJsonPath('data.profile_url', 'https://lh3.googleusercontent.com/a/original-avatar');

        $this->assertDatabaseHas('user_addons', [
            'user_id' => $user->id,
            'profile_path' => 'https://lh3.googleusercontent.com/a/original-avatar',
        ]);
    }
}
