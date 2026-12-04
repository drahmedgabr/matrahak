<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CustomerAuthController extends Controller
{
    public function csrf(): JsonResponse
    {
        return response()->json(['csrf_token' => csrf_token()]);
    }

    public function register(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:12', 'confirmed'],
        ]);

        $user = User::query()->create([
            'name' => $data['name'],
            'email' => Str::lower($data['email']),
            'password' => $data['password'],
            'role' => 'customer',
            'is_active' => true,
        ]);

        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        return response()->json([
            'data' => $this->present($user),
            'csrf_token' => csrf_token(),
        ], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
        ]);

        $credentials['email'] = Str::lower($credentials['email']);
        $account = User::query()->where('email', $credentials['email'])
            ->where('role', 'customer')->where('is_active', true)->first();

        if (! $account || ! Auth::guard('web')->attempt([
            ...$credentials,
            'role' => 'customer',
            'is_active' => true,
        ])) {
            throw ValidationException::withMessages([
                'email' => ['البريد الإلكتروني أو كلمة المرور غير صحيحة.'],
            ]);
        }

        $request->session()->regenerate();

        return response()->json([
            'data' => $this->present($request->user()),
            'csrf_token' => csrf_token(),
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user && $user->role === 'customer' && $user->is_active, 403);

        return response()->json(['data' => $this->present($user)]);
    }

    public function logout(Request $request): JsonResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['message' => 'تم تسجيل الخروج.', 'csrf_token' => csrf_token()]);
    }

    public function sendResetLink(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:255']]);
        $status = Password::broker()->sendResetLink([
            'email' => Str::lower($data['email']),
            'role' => 'customer',
        ]);

        // Do not reveal whether an email belongs to a registered customer.
        return response()->json([
            'message' => 'لو البريد مسجل كحساب عميل، هيوصلك رابط استعادة كلمة المرور.',
            'sent' => $status === Password::RESET_LINK_SENT,
        ]);
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'min:12', 'confirmed'],
        ]);

        $status = Password::broker()->reset([
            'email' => Str::lower($data['email']),
            'token' => $data['token'],
            'password' => $data['password'],
            'password_confirmation' => $request->input('password_confirmation'),
            'role' => 'customer',
        ], function (User $user, string $password): void {
            $user->forceFill([
                'password' => $password,
                'remember_token' => Str::random(60),
            ])->save();

            event(new PasswordReset($user));
            Auth::guard('web')->login($user);
        });

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages([
                'email' => ['رابط الاستعادة غير صالح أو انتهت صلاحيته. اطلبي رابطًا جديدًا.'],
            ]);
        }

        $request->session()->regenerate();

        return response()->json([
            'message' => 'تم تغيير كلمة المرور وتسجيل الدخول.',
            'data' => $this->present($request->user()),
            'csrf_token' => csrf_token(),
        ]);
    }

    private function present(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
        ];
    }
}
