<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\LoginRequest;
use App\Http\Requests\Api\V1\PasswordRequest;
use App\Http\Requests\Api\V1\RegisterRequest;
use App\Http\Resources\Api\V1\UserResource;
use App\Models\User;
use App\Services\RegistrationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends Controller
{
    public function register(RegisterRequest $request, RegistrationService $registration): JsonResponse
    {
        $user = $registration->register($request->validated());
        $token = $user->createToken('api')->plainTextToken;
        $this->rememberAuthenticatedUser($request, $user);

        return response()->json([
            'data' => [
                'token' => $token,
                'token_type' => 'Bearer',
                'user' => new UserResource($user->load(['providerProfile', 'organizations', 'mediaAssets'])),
            ],
            'message' => 'Account created. A verification email will be sent. If it does not arrive, sign in and resend it.',
        ], 201);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $user = User::query()->where('email', $request->string('email'))->first();

        if ($user === null || ! Hash::check($request->string('password'), $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['These credentials do not match our records.'],
            ]);
        }

        if ($user->status === UserStatus::Suspended) {
            abort(403, 'This account is suspended.');
        }

        $token = $user->createToken('api')->plainTextToken;
        $this->rememberAuthenticatedUser($request, $user);

        return response()->json([
            'data' => [
                'token' => $token,
                'token_type' => 'Bearer',
                'user' => new UserResource($user->load(['providerProfile', 'organizations', 'mediaAssets'])),
            ],
            'message' => null,
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $bearer = $request->bearerToken();
        if (is_string($bearer) && $bearer !== '') {
            PersonalAccessToken::findToken($bearer)?->delete();
        }

        Auth::guard('web')->logout();

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->json(['data' => null, 'message' => 'Logged out.'], 200);
    }

    public function user(Request $request): JsonResponse
    {
        return response()->json([
            'data' => new UserResource($request->user()->load(['providerProfile', 'organizations', 'mediaAssets'])),
            'message' => null,
        ]);
    }

    public function forgotPassword(PasswordRequest $request): JsonResponse
    {
        Password::sendResetLink($request->only('email'));

        return response()->json([
            'data' => null,
            'message' => 'If that email is registered, a reset link has been sent.',
        ]);
    }

    public function resetPassword(PasswordRequest $request): JsonResponse
    {
        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user, string $password): void {
                $user->forceFill(['password' => $password])->save();
                $user->tokens()->delete();
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages([
                'email' => [__($status)],
            ]);
        }

        return response()->json([
            'data' => null,
            'message' => 'Password reset.',
        ]);
    }

    public function sendVerification(Request $request): JsonResponse
    {
        if ($request->user()->hasVerifiedEmail()) {
            return response()->json([
                'data' => ['verified' => true],
                'message' => 'Email already verified.',
            ]);
        }

        try {
            $request->user()->sendEmailVerificationNotification();
        } catch (\Throwable $exception) {
            report($exception);

            return response()->json([
                'data' => ['verified' => false],
                'message' => 'The verification email could not be queued. Try again in a moment.',
            ], 503);
        }

        return response()->json([
            'data' => ['verified' => false],
            'message' => 'Verification email queued. If it does not arrive, resend it from this page.',
        ]);
    }

    public function verify(Request $request, int $id, string $hash): JsonResponse|RedirectResponse
    {
        if (! URL::hasCorrectSignature($request)) {
            return $this->verificationResult($request, false, 'Invalid verification link.', 403);
        }

        if (! URL::signatureHasNotExpired($request)) {
            return $this->verificationResult($request, false, 'This verification link has expired.', 403);
        }

        $user = User::query()->find($id);

        if ($user === null || ! hash_equals(sha1($user->getEmailForVerification()), $hash)) {
            return $this->verificationResult($request, false, 'Invalid verification link.', 403);
        }

        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
        }

        return $this->verificationResult($request, true, 'Email verified.');
    }

    private function rememberAuthenticatedUser(Request $request, User $user): void
    {
        $resolver = fn () => $user;
        $request->setUserResolver($resolver);
        app('request')->setUserResolver($resolver);
    }

    private function verificationResult(Request $request, bool $verified, string $message, int $status = 200): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json([
                'data' => ['verified' => $verified],
                'message' => $message,
            ], $status);
        }

        $frontend = rtrim((string) config('app.frontend_url'), '/');
        $code = $verified ? 'verified' : (str_contains($message, 'expired') ? 'expired' : 'invalid');

        return redirect()->away($frontend.'/verify-email?status='.$code);
    }
}
