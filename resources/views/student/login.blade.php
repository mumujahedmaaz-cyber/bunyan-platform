@extends('layouts.public')

@section('title', 'دخول الطلاب — منصة بنيان')

@section('content')
<div style="max-width:460px;margin:48px auto;background:var(--card-bg);border:1px solid var(--card-border);border-radius:16px;padding:32px;">
    <h1 style="font-size:1.6rem;margin-bottom:8px;">دخول الطلاب</h1>
    <p style="color:var(--muted-stone);margin-bottom:24px;font-size:0.95rem;">
        سجّل دخولك لمتابعة معسكراتك، سلسلة الالتزام اليومية، وشهاداتك.
    </p>

    <form method="POST" action="{{ route('student.login.submit') }}" style="display:grid;gap:16px;">
        @csrf
        <div>
            <label for="email" style="display:block;margin-bottom:6px;font-weight:600;">البريد الإلكتروني</label>
            <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus
                   style="width:100%;padding:12px;border-radius:10px;border:1px solid var(--card-border);background:var(--bg-sand);color:var(--text-earth);">
        </div>

        <div>
            <label for="password" style="display:block;margin-bottom:6px;font-weight:600;">كلمة المرور</label>
            <input id="password" type="password" name="password" required
                   style="width:100%;padding:12px;border-radius:10px;border:1px solid var(--card-border);background:var(--bg-sand);color:var(--text-earth);">
        </div>

        <label style="display:flex;align-items:center;gap:8px;font-size:0.9rem;color:var(--muted-stone);">
            <input type="checkbox" name="remember" value="1">
            تذكرني على هذا الجهاز
        </label>

        <button type="submit" class="btn-cta" style="width:100%;text-align:center;border:none;cursor:pointer;padding:12px 20px;">
            تسجيل الدخول
        </button>
    </form>

    <p style="margin-top:20px;font-size:0.88rem;color:var(--muted-stone);text-align:center;">
        لا تملك حساباً بعد؟ التسجيل في المنصة اختياري، ويتم إرسال رابط تفعيل حسابك تلقائياً عند انضمامك لأحد المعسكرات.
    </p>
</div>
@endsection
