<!doctype html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'بُنيان — معسكرات وورش تقنية تطوعية')</title>
    <x-theme-head />
    @stack('styles')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bunyan-public @yield('body_class')">
    <a class="skip-link" href="#main-content">انتقل إلى المحتوى</a>

    <header class="navbar site-header">
        <div class="container nav-content">
            <x-brand />
            <button type="button" class="menu-toggle" aria-label="القائمة" aria-expanded="false" aria-controls="public-navigation" data-menu-toggle="public-navigation"><x-icon name="menu" /></button>
            <nav class="public-nav" id="public-navigation" aria-label="التنقّل الرئيسي">
                <ul class="nav-links">
                    <li><a href="{{ route('public.home') }}#programs">البرامج</a></li>
                    <li><a href="{{ route('public.about') }}" @if(request()->routeIs('public.about')) aria-current="page" @endif>عن بنيان</a></li>
                    <li><a href="{{ route('public.volunteer') }}" @if(request()->routeIs('public.volunteer')) aria-current="page" @endif>تطوّع</a></li>
                    <li><a href="{{ route('public.support') }}" @if(request()->routeIs('public.support')) aria-current="page" @endif>ادعم بنيان</a></li>
                    <li><a href="{{ route('public.applications.status') }}" @if(request()->routeIs('public.applications.status*')) aria-current="page" @endif>تابع طلبك</a></li>
                    <li><a href="{{ route('public.certificates.index') }}" @if(request()->routeIs('public.certificates.*')) aria-current="page" @endif>تحقّق من شهادة</a></li>
                </ul>
            </nav>
            <div class="header-actions">
                <x-theme-toggle />
                @auth
                    @if(auth()->user()->isStaff())
                        <a href="{{ route('admin.login') }}" class="btn-secondary">لوحة الإدارة</a>
                    @else
                        <a href="{{ route('student.dashboard') }}" class="btn-secondary">لوحتي</a>
                    @endif
                @else
                    <a href="{{ route('student.login') }}" class="btn-secondary">دخول الطالب</a>
                @endauth
            </div>
        </div>
    </header>

    <main class="public-main" id="main-content" tabindex="-1">
        <div class="container">
            <x-feedback />
            @yield('content')
        </div>
    </main>

    <footer class="site-footer">
        <div class="container footer-content">
            <div>
                <x-brand />
                <p>فريق تطوعي للتعلّم التقني بالممارسة والإرشاد.</p>
            </div>
            <nav aria-label="روابط التذييل">
                <a href="{{ route('public.home') }}#programs">البرامج</a>
                <a href="{{ route('public.workshops.archive') }}">أرشيف الورش</a>
                <a href="{{ route('public.about') }}">عن بنيان</a>
                <a href="{{ route('public.privacy') }}">الخصوصية</a>
            </nav>
            <nav aria-label="خدمات المنصة">
                <a href="{{ route('public.applications.status') }}">تابع طلبك</a>
                <a href="{{ route('public.certificates.index') }}">تحقّق من شهادة</a>
                <a href="{{ route('public.volunteer') }}">التطوع</a>
                <a href="{{ route('public.support') }}">الدعم</a>
            </nav>
        </div>
        <div class="container footer-bottom">© {{ date('Y') }} فريق بُنيان</div>
    </footer>
    <script type="application/json" id="form-errors">@json($errors->messages())</script>
    @stack('scripts')
</body>
</html>
