@extends('layouts.public')

@section('title', 'تفعيل الحساب وتعيين كلمة المرور — منصة بنيان')

@section('content')
<div style="max-width:480px;margin:48px auto;background:var(--card-bg);border:1px solid var(--card-border);border-radius:16px;padding:32px;">
    <h1 style="font-size:1.6rem;margin-bottom:8px;">تفعيل حسابك في بنيان</h1>
    <p style="color:var(--muted-stone);margin-bottom:24px;font-size:0.95rem;">
        اختر كلمة مرور لحسابك حتى تتمكن من متابعة تقدمك في المعسكر واستلام شهاداتك.
    </p>

    <form method="POST" action="{{ route('student.password.setup.submit') }}" style="display:grid;gap:16px;">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">

        <div>
            <label for="email" style="display:block;margin-bottom:6px;font-weight:600;">البريد الإلكتروني</label>
            <input id="email" type="email" name="email" value="{{ old('email', $email) }}" required
                   style="width:100%;padding:12px;border-radius:10px;border:1px solid var(--card-border);background:var(--bg-sand);color:var(--text-earth);">
        </div>

        <div>
            <label for="password" style="display:block;margin-bottom:6px;font-weight:600;">كلمة المرور الجديدة (8 أحرف على الأقل)</label>
            <input id="password" type="password" name="password" required minlength="8"
                   style="width:100%;padding:12px;border-radius:10px;border:1px solid var(--card-border);background:var(--bg-sand);color:var(--text-earth);">
        </div>

        <div>
            <label for="password_confirmation" style="display:block;margin-bottom:6px;font-weight:600;">تأكيد كلمة المرور</label>
            <input id="password_confirmation" type="password" name="password_confirmation" required minlength="8"
                   style="width:100%;padding:12px;border-radius:10px;border:1px solid var(--card-border);background:var(--bg-sand);color:var(--text-earth);">
        </div>

        <button type="submit" class="btn-cta" style="width:100%;text-align:center;border:none;cursor:pointer;padding:12px 20px;">
            تفعيل الحساب والدخول
        </button>
    </form>
</div>
@endsection
