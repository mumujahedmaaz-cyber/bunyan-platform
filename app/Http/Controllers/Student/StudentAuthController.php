<?php

declare(strict_types=1);

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\View\View;

class StudentAuthController extends Controller
{
    public function showLoginForm(): View|RedirectResponse
    {
        if (Auth::check()) {
            return Auth::user()?->isAdmin()
                ? redirect()->route('admin.dashboard')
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

        if (! $user || ! $user->is_active || $user->deactivated_at !== null || ! Hash::check($credentials['password'], $user->password)) {
            return back()
                ->withErrors(['email' => 'بيانات الدخول غير صحيحة أو أن الحساب غير مفعّل.'])
                ->onlyInput('email');
        }

        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();

        return $user->isAdmin()
            ? redirect()->intended(route('admin.dashboard'))
            : redirect()->intended(route('student.dashboard'));
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('public.home')->with('success_message', 'تم تسجيل الخروج بنجاح.');
    }

    public function showPasswordSetupForm(Request $request, string $token): View
    {
        return view('student.activate-password', [
            'token' => $token,
            'email' => (string) $request->query('email', ''),
        ]);
    }

    public function completePasswordSetup(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $email = mb_strtolower(trim($validated['email']));
        $user = User::where('email_normalized', $email)->first();

        if (! $user || ! Password::broker()->tokenExists($user, $validated['token'])) {
            return back()
                ->withErrors(['email' => 'رابط التفعيل غير صالح أو منتهي الصلاحية.'])
                ->onlyInput('email');
        }

        $user->forceFill([
            'password' => Hash::make($validated['password']),
            'is_active' => true,
        ])->save();

        Password::broker()->deleteToken($user);

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('student.dashboard')
            ->with('success_message', 'تم تفعيل حسابك وتعيين كلمة المرور بنجاح. أهلاً بك في منصة بنيان!');
    }
}
