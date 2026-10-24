@extends('layouts.public')
@section('title', 'تعذر إكمال الطلب — بنيان')
@section('content')
<section class="cert-container">
    <div class="cert-card">
        <span class="eyebrow">بنيان / @yield('code')</span>
        <x-icon name="alert" />
        <h1>@yield('message')</h1>
        <p style="margin-block:20px 28px">@yield('guidance')</p>
        <a href="{{ route('public.home') }}" class="btn-cta">العودة إلى بنيان <x-icon name="arrow" /></a>
        @auth
            <a href="{{ route('admin.runs.index') }}" class="btn-secondary">مساحة الإدارة</a>
        @else
            <a href="{{ route('admin.login') }}" class="btn-secondary">تسجيل الدخول</a>
        @endauth
    </div>
</section>
@endsection
