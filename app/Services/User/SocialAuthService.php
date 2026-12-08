<?php

namespace App\Services\User;

use App\Enums\ErrorCodeEnum;
use App\Enums\RoleEnum;
use App\Enums\SocialProviderEnum;
use App\Enums\UserStatusEnum;
use App\Http\Exceptions\CustomHttpException;
use App\Libraries\ExceptionLib;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\UserAddon;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Socialite\AbstractUser;
use Laravel\Socialite\Contracts\User as SocialiteUser;
use Laravel\Socialite\Two\User as TwoUser;
use Spatie\Permission\Models\Role;

class SocialAuthService
{
    /**
     * Authenticate or register a user from a Socialite provider payload.
     *
     * @throws CustomHttpException
     */
    public function authenticate(SocialProviderEnum $provider, SocialiteUser $socialiteUser): User
    {
        $providerId = (string) $socialiteUser->getId();
        $email = $socialiteUser->getEmail();

        if ($providerId === '' || blank($email)) {
            ExceptionLib::throwCustomException(
                'The social provider did not return an account identifier and email address.',
                ErrorCodeEnum::WRONG_CREDENTIALS->value,
            );
        }

        $email = Str::lower(trim($email));
        $emailVerified = $this->isEmailVerified($socialiteUser);

        return DB::transaction(function () use ($provider, $providerId, $email, $emailVerified, $socialiteUser): User {
            $socialAccount = SocialAccount::query()
                ->with('user')
                ->where('provider', $provider->value)
                ->where('provider_id', $providerId)
                ->first();

            if ($socialAccount !== null) {
                $user = $socialAccount->user;

                $this->ensureUserIsActive($user);
                $this->syncSocialAccount($socialAccount, $socialiteUser);
                $this->syncProfilePicture($user, $socialiteUser);

                return $user->load(['roles', 'userAddon']);
            }

            $user = User::query()->where('email', $email)->first();

            if ($user !== null) {
                if (! $emailVerified) {
                    ExceptionLib::throwCustomException(
                        'Cannot link a social account with an unverified email address.',
                        ErrorCodeEnum::WRONG_CREDENTIALS->value,
                    );
                }

                $this->ensureUserIsActive($user);

                if ($user->email_verified_at === null) {
                    $user->email_verified_at = now();
                    $user->save();
                }

                $this->upsertSocialAccount($user, $provider, $providerId, $socialiteUser);
                $this->syncProfilePicture($user, $socialiteUser);

                return $user->load(['roles', 'userAddon']);
            }

            $user = User::query()->create([
                'name' => $this->resolveDisplayName($socialiteUser, $email),
                'email' => $email,
                'password' => Str::password(32),
                'status' => UserStatusEnum::ACTIVE->value,
                'user_type' => 'user',
            ]);

            if ($emailVerified) {
                $user->email_verified_at = now();
                $user->save();
            }

            $role = Role::query()
                ->where('name', RoleEnum::USER->value)
                ->where('guard_name', 'web')
                ->first();

            if ($role !== null) {
                $user->assignRole($role);
            }

            $this->upsertSocialAccount($user, $provider, $providerId, $socialiteUser);
            $this->syncProfilePicture($user, $socialiteUser);

            return $user->refresh()->load(['roles', 'userAddon']);
        });
    }

    /**
     * @throws CustomHttpException
     */
    private function ensureUserIsActive(User $user): void
    {
        if ($user->status === UserStatusEnum::INACTIVE->value) {
            ExceptionLib::throwCustomException(
                'User is inactive or blocked.',
                ErrorCodeEnum::FORBIDDEN->value,
            );
        }
    }

    private function syncSocialAccount(SocialAccount $socialAccount, SocialiteUser $socialiteUser): void
    {
        $tokenData = $this->extractTokenAttributes($socialiteUser);

        $socialAccount->fill([
            'provider_token' => $tokenData['provider_token'] ?? $socialAccount->provider_token,
            'provider_refresh_token' => $tokenData['provider_refresh_token'] ?? $socialAccount->provider_refresh_token,
            'token_expires_at' => $tokenData['token_expires_at'] ?? $socialAccount->token_expires_at,
            'avatar' => $this->extractProfilePictureUrl($socialiteUser) ?? $socialAccount->avatar,
        ]);

        $socialAccount->save();
    }

    private function upsertSocialAccount(
        User $user,
        SocialProviderEnum $provider,
        string $providerId,
        SocialiteUser $socialiteUser,
    ): SocialAccount {
        $existing = SocialAccount::query()
            ->where('user_id', $user->id)
            ->where('provider', $provider->value)
            ->first();

        $tokenData = $this->extractTokenAttributes($socialiteUser);

        return SocialAccount::query()->updateOrCreate(
            [
                'user_id' => $user->id,
                'provider' => $provider->value,
            ],
            [
                'provider_id' => $providerId,
                'provider_token' => $tokenData['provider_token'] ?? $existing?->provider_token,
                'provider_refresh_token' => $tokenData['provider_refresh_token'] ?? $existing?->provider_refresh_token,
                'token_expires_at' => $tokenData['token_expires_at'] ?? $existing?->token_expires_at,
                'avatar' => $this->extractProfilePictureUrl($socialiteUser) ?? $existing?->avatar,
            ],
        );
    }

    private function syncProfilePicture(User $user, SocialiteUser $socialiteUser): void
    {
        $existingAddon = $user->userAddon()->first();

        if (filled($existingAddon?->profile_path)) {
            return;
        }

        $pictureUrl = $this->extractProfilePictureUrl($socialiteUser);

        if ($pictureUrl === null) {
            return;
        }

        UserAddon::query()->updateOrCreate(
            ['user_id' => $user->id],
            ['profile_path' => $pictureUrl],
        );
    }

    private function extractProfilePictureUrl(SocialiteUser $socialiteUser): ?string
    {
        $avatar = $socialiteUser->getAvatar();

        if (is_string($avatar) && trim($avatar) !== '') {
            return trim($avatar);
        }

        if ($socialiteUser instanceof AbstractUser) {
            $raw = $socialiteUser->getRaw();

            if (is_array($raw) && is_string($raw['picture'] ?? null) && trim($raw['picture']) !== '') {
                return trim($raw['picture']);
            }
        }

        return null;
    }

    /**
     * @return array{provider_token: ?string, provider_refresh_token: ?string, token_expires_at: ?Carbon}
     */
    private function extractTokenAttributes(SocialiteUser $socialiteUser): array
    {
        if (! $socialiteUser instanceof TwoUser) {
            return [
                'provider_token' => null,
                'provider_refresh_token' => null,
                'token_expires_at' => null,
            ];
        }

        $expiresIn = is_numeric($socialiteUser->expiresIn) ? (int) $socialiteUser->expiresIn : null;

        return [
            'provider_token' => filled($socialiteUser->token) ? (string) $socialiteUser->token : null,
            'provider_refresh_token' => filled($socialiteUser->refreshToken) ? (string) $socialiteUser->refreshToken : null,
            'token_expires_at' => $expiresIn !== null && $expiresIn > 0 ? now()->addSeconds($expiresIn) : null,
        ];
    }

    private function resolveDisplayName(SocialiteUser $socialiteUser, string $email): string
    {
        $name = trim((string) ($socialiteUser->getName() ?: $socialiteUser->getNickname() ?: ''));

        if ($name !== '') {
            return Str::limit($name, 255, '');
        }

        return Str::limit(Str::before($email, '@'), 255, '');
    }

    private function isEmailVerified(SocialiteUser $socialiteUser): bool
    {
        if (! $socialiteUser instanceof AbstractUser) {
            return true;
        }

        $raw = $socialiteUser->getRaw();

        if (! is_array($raw)) {
            return true;
        }

        if (array_key_exists('email_verified', $raw)) {
            return filter_var($raw['email_verified'], FILTER_VALIDATE_BOOLEAN);
        }

        if (array_key_exists('verified_email', $raw)) {
            return filter_var($raw['verified_email'], FILTER_VALIDATE_BOOLEAN);
        }

        return true;
    }
}
