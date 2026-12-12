@extends('layouts.public')

@section('title', 'دخول الإدارة — بُنيان')

@section('content')
<section class="journey-panel">
    <h1>دخول الإدارة</h1>
    <p>استخدم حساب الفريق للدخول إلى مساحة العمل.</p>
    <form action="{{ route('admin.login') }}" method="POST">
        @csrf
        <label for="email">البريد الإلكتروني</label>
        <input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="username" required>
        <label for="password">كلمة المرور</label>
        <input id="password" name="password" type="password" autocomplete="current-password" required>
        <label class="inline-choice"><input type="checkbox" name="remember" value="1"> تذكّرني</label>
        <button type="submit" class="btn-cta">تسجيل الدخول</button>
    </form>
</section>
@endsection
