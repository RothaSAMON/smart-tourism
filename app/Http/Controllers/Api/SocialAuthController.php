<?php

namespace App\Http\Controllers\Api;

use App\Enums\SocialProviderEnum;
use App\Http\Controllers\Controller;
use App\Http\Exceptions\CustomHttpException;
use App\Http\Requests\Api\SocialTokenLoginRequest;
use App\Http\Resources\User\AuthResource;
use App\Libraries\ResponseLib;
use App\Models\User;
use App\Services\User\SocialAuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Socialite\Socialite;
use Laravel\Socialite\Two\AbstractProvider;
use Symfony\Component\HttpFoundation\Response;

class SocialAuthController extends Controller
{
    public function __construct(
        private readonly SocialAuthService $socialAuthService,
    ) {}

    /**
     * Return the stateless OAuth authorization URL for the provider.
     */
    public function redirect(SocialProviderEnum $provider): JsonResponse
    {
        try {
            $driver = $this->statelessDriver($provider);
            $url = $driver->redirect()->getTargetUrl();

            return ResponseLib::success(
                message: 'Redirect URL generated successfully.',
                data: [
                    'provider' => $provider->value,
                    'url' => $url,
                ],
                additional: [
                    'success' => true,
                ],
            );
        } catch (\Throwable $e) {
            logger()->error('Error in method: '.__METHOD__, [
                'provider' => $provider->value,
                'exception' => $e,
            ]);

            report($e);

            return ResponseLib::error(
                message: 'Unable to initialize social login.',
                status: Response::HTTP_INTERNAL_SERVER_ERROR,
                additional: ['success' => false],
            );
        }
    }

    /**
     * Handle the stateless OAuth callback and issue a Passport Bearer token.
     */
    public function callback(Request $request, SocialProviderEnum $provider): JsonResponse
    {
        try {
            $socialiteUser = $this->statelessDriver($provider)->user();
            $user = $this->socialAuthService->authenticate($provider, $socialiteUser);

            return $this->issueTokenResponse($request, $user);
        } catch (CustomHttpException $th) {
            throw $th;
        } catch (\Throwable $e) {
            logger()->error('Error in method: '.__METHOD__, [
                'provider' => $provider->value,
                'exception' => $e,
            ]);

            report($e);

            return ResponseLib::error(
                message: 'Social authentication failed.',
                status: Response::HTTP_UNAUTHORIZED,
                additional: ['success' => false],
            );
        }
    }

    /**
     * Authenticate using an OAuth access token or provider ID token obtained client-side.
     */
    public function loginWithToken(SocialTokenLoginRequest $request, SocialProviderEnum $provider): JsonResponse
    {
        try {
            $socialiteUser = $this->statelessDriver($provider)->userFromToken(
                $request->string('token')->toString(),
            );
            $user = $this->socialAuthService->authenticate($provider, $socialiteUser);

            return $this->issueTokenResponse($request, $user);
        } catch (CustomHttpException $th) {
            throw $th;
        } catch (\Throwable $e) {
            logger()->error('Error in method: '.__METHOD__, [
                'provider' => $provider->value,
                'exception' => $e,
            ]);

            report($e);

            return ResponseLib::error(
                message: 'Invalid social provider token.',
                status: Response::HTTP_UNAUTHORIZED,
                additional: ['success' => false],
            );
        }
    }

    private function statelessDriver(SocialProviderEnum $provider): mixed
    {
        $driver = Socialite::driver($provider->value);

        if ($driver instanceof AbstractProvider || method_exists($driver, 'stateless') || method_exists($driver, '__call')) {
            return $driver->stateless();
        }

        return $driver;
    }

    private function issueTokenResponse(Request $request, User $user): JsonResponse
    {
        $tokenResult = $user->createToken('auth-token');

        return ResponseLib::success(
            message: 'Login Successfully.',
            data: [
                ...(new AuthResource($user))->resolve($request),
            ],
            additional: [
                'token' => [
                    'accessToken' => $tokenResult->accessToken,
                    'tokenType' => 'Bearer',
                ],
                'success' => true,
            ],
        );
    }
}
