<?php

declare(strict_types=1);

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class StudentAuthController extends Controller
{
    public function showLoginForm(): View|RedirectResponse
    {
        if (Auth::check()) {
            return Auth::user()?->isStaff()
                ? redirect()->route('admin.login')
                : redirect()->route('student.dashboard');
        }

        return view('student.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $email = mb_strtolower(trim($credentials['email']));
        $user = User::where('email_normalized', $email)->first();

        if (! $user || ! $user->isStudent() || ! $user->is_active || $user->deactivated_at !== null || ! Hash::check($credentials['password'], $user->password)) {
            return back()
                ->withErrors(['email' => 'بيانات الدخول غير صحيحة أو أن الحساب غير مفعّل.'])
                ->onlyInput('email');
        }

        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();

        return redirect()->intended(route('student.dashboard'));
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('public.home')->with('success_message', 'تم تسجيل الخروج بنجاح.');
    }

    public function showPasswordSetupForm(Request $request, string $token): Response
    {
        return response()->view('student.activate-password', [
            'token' => $token,
            'email' => (string) $request->query('email', ''),
        ])->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function completePasswordSetup(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $email = mb_strtolower(trim($validated['email']));
        $user = DB::transaction(function () use ($email, $validated): User {
            $user = User::where('email_normalized', $email)->lockForUpdate()->first();
            $broker = Password::broker();

            if (! $user || ! $user->isStudent() || $user->deactivated_at !== null
                || ! $broker->tokenExists($user, $validated['token'])) {
                throw ValidationException::withMessages([
                    'email' => 'رابط التفعيل غير صالح أو منتهي الصلاحية.',
                ]);
            }

            $user->forceFill([
                'password' => Hash::make($validated['password']),
                'remember_token' => null,
                'is_active' => true,
            ])->save();
            $broker->deleteToken($user);

            return $user;
        });

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('student.dashboard')
            ->with('success_message', 'تم تفعيل حسابك وتعيين كلمة المرور بنجاح. أهلاً بك في منصة بنيان!');
    }
}
