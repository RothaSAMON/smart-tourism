# Stateless Laravel Socialite API

This application authenticates API clients with Laravel Socialite in stateless mode and issues Laravel Passport Bearer tokens. Sessions and cookies are not used.

## Prerequisites

- Laravel Socialite `v5.33` is installed in `composer.json`.
- Laravel Passport personal access keys and client must exist in your environment.
- Google OAuth 2.0 credentials from Google Cloud Console are required before live sign-in works.

## Configure Google OAuth credentials

1. Open Google Cloud Console and create an OAuth 2.0 Client ID for a web application.
2. Add your callback URL under **Authorized redirect URIs**. For local Sail development, use `http://localhost:8000/api/auth/social/google/callback`.
3. Copy the client ID and client secret into `.env`.

```dotenv
GOOGLE_CLIENT_ID=your-google-client-id
GOOGLE_CLIENT_SECRET=your-google-client-secret
GOOGLE_REDIRECT_URI="${APP_URL}/api/auth/social/google/callback"
```

These environment variables map to `config/services.php` under the `google` key.

```php
'google' => [
	'client_id' => env('GOOGLE_CLIENT_ID'),
	'client_secret' => env('GOOGLE_CLIENT_SECRET'),
	'redirect' => env('GOOGLE_REDIRECT_URI'),
],
```

Clear the configuration cache after you update `.env`.

```bash
vendor/bin/sail artisan config:clear
```

## Database storage and account linking

Run migrations before you call the social login endpoints.

```bash
vendor/bin/sail artisan migrate
```

The `social_accounts` table stores provider identities and tokens separately from `users`.

| Column | Type | Notes |
| --- | --- | --- |
| `id` | `bigint unsigned` | Primary key. |
| `user_id` | `bigint unsigned` | Foreign key to `users.id` with cascade delete. |
| `provider` | `varchar(50)` | Provider slug from `App\Enums\SocialProviderEnum`. |
| `provider_id` | `varchar(255)` | Unique user ID returned by the provider. |
| `provider_token` | `text` nullable | Stored encrypted via the `encrypted` cast on `App\Models\SocialAccount`. |
| `provider_refresh_token` | `text` nullable | Stored encrypted. Preserved if a later login omits a refresh token. |
| `token_expires_at` | `timestamp` nullable | Computed from the provider `expiresIn` value in seconds. |
| `avatar` | `varchar(2048)` nullable | Provider profile image URL. |

Two unique indexes enforce account integrity: `(provider, provider_id)` and `(user_id, provider)`. Both token columns are listed in `#[Hidden]` on `App\Models\SocialAccount` so they do not appear in JSON responses.

`App\Services\User\SocialAuthService::authenticate()` resolves users in this order inside a database transaction:

1. If a `social_accounts` row matches `(provider, provider_id)`, the service updates its tokens and signs in that user.
2. Otherwise, if a `users` row matches the lowercase email, the service verifies that the provider reported a verified email, sets `email_verified_at` if empty, links the social account, and signs in that user.
3. Otherwise, the service creates an active `User` with `user_type` set to `user`, assigns a random 32-character hashed password, assigns the `User` role on the `web` guard if it exists, and stores the `social_accounts` record.

Inactive users with `status` equal to `inactive` receive HTTP `403`.

## API endpoints

All social routes live in `routes/api.php` under `/api/auth/social/{provider}` with `throttle:20,1` rate limiting. The `{provider}` parameter binds to `App\Enums\SocialProviderEnum`, so unsupported providers return HTTP `404`.

### Get authorization URL

Use this endpoint for web SPAs or mobile webviews that run the browser OAuth redirect flow.

```http
GET /api/auth/social/google/redirect
Accept: application/json
```

Response `200 OK`:

```json
{
	"status": "Request was successful.",
	"message": "Redirect URL generated successfully.",
	"data": {
		"provider": "google",
		"url": "https://accounts.google.com/o/oauth2/auth?client_id=...&redirect_uri=...&scope=openid+profile+email&response_type=code"
	},
	"success": true
}
```

Redirect the user browser to `data.url`. The URL omits the `state` query parameter because Socialite runs in stateless mode.

### Exchange authorization code

Google redirects back to your `GOOGLE_REDIRECT_URI` with a `code` query parameter. Either let Google call this endpoint directly, or have your frontend forward the query string to it.

```http
GET /api/auth/social/google/callback?code=4/0Abc...
Accept: application/json
```

Response `200 OK`:

```json
{
	"status": "Request was successful.",
	"message": "Login Successfully.",
	"data": {
		"id": 1,
		"name": "Sophea Sok",
		"email": "sophea@example.com",
		"phone": null,
		"status": "active",
		"roles": [
			"User"
		]
	},
	"token": {
		"accessToken": "eyJ0eXAiOiJKV1QiLCJhbGci...",
		"tokenType": "Bearer"
	},
	"success": true
}
```

Send `Authorization: Bearer <accessToken>` on subsequent calls to protected routes such as `GET /api/me`.

### Exchange client-obtained token

Use this endpoint for native mobile apps or frontend Google Sign-In SDKs that already obtained a token from Google. Socialite's `GoogleProvider::userFromToken()` accepts both a Google OAuth 2.0 access token and a Google OpenID Connect ID token JWT.

```http
POST /api/auth/social/google/token
Accept: application/json
Content-Type: application/json

{
	"token": "ya29.a0AfH6SM..."
}
```

When you pass a Google ID token JWT, Socialite verifies the signature against Google JWKS and checks that `aud` matches `GOOGLE_CLIENT_ID`. The response format matches the callback endpoint.

### Error responses

| Status | Cause |
| --- | --- |
| `400` | Provider did not return an ID and email, or an existing email matched an unverified provider email. |
| `401` | OAuth code exchange failed or the provider rejected the supplied token. |
| `403` | The matched user account has `status` set to `inactive`. |
| `404` | The `{provider}` route parameter is not defined in `App\Enums\SocialProviderEnum`. |
| `422` | The `POST /api/auth/social/{provider}/token` request omitted a string `token` field. |
| `429` | Client exceeded 20 requests per minute. |

## Add another OAuth provider

1. Add a new case to `app/Enums/SocialProviderEnum.php`.
2. Add the provider configuration block to `config/services.php`.
3. Add the corresponding environment variable placeholders to `.env.example` and your local `.env`.

No new database migration is required because `social_accounts` stores `provider` and `provider_id` per provider.

## Run the Socialite tests

Feature tests live in `tests/Feature/SocialAuthTest.php` and use `Socialite::fake()` plus Mockery for `userFromToken()`.

```bash
vendor/bin/sail exec -e DB_CONNECTION=sqlite -e DB_DATABASE=:memory: laravel.test php artisan test tests/Feature/SocialAuthTest.php --compact
```

If your MySQL Sail container grants the `DB_USERNAME` user access to the `testing` database configured in `phpunit.xml`, run the default command instead.

```bash
vendor/bin/sail artisan test tests/Feature/SocialAuthTest.php --compact
```
