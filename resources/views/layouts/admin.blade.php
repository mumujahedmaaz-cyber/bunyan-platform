<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'لوحة التحكم الإدارية — منصة بنيان')</title>

    <!-- Google Font: Tajawal -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Tajawal:wght@300;400;500;700;800;900&display=swap" rel="stylesheet">

    <style>
        :root {
            --bg-sand: #F4EAD5;
            --bg-sand-light: #FAF5EB;
            --text-earth: #5D4037;
            --text-earth-dark: #3E2723;
            --muted-stone: #8D6E63;
            --muted-stone-light: #D7CCC8;
            --accent-orange: #D35400;
            --accent-orange-hover: #BA4A00;
            --card-bg: #FFFFFF;
            --card-border: #E8DCC4;
            --sidebar-width: 260px;
        }

        html {
            scroll-behavior: smooth;
            scroll-padding-top: 80px;
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: 'Tajawal', sans-serif;
            background-color: var(--bg-sand);
            color: var(--text-earth);
            line-height: 1.6;
            min-height: 100vh;
            display: flex;
        }

        a {
            color: inherit;
            text-decoration: none;
            transition: all 0.2s;
        }

        /* Sidebar */
        .sidebar {
            width: var(--sidebar-width);
            background-color: var(--text-earth-dark);
            color: var(--bg-sand);
            display: flex;
            flex-direction: column;
            position: fixed;
            top: 0;
            bottom: 0;
            right: 0;
            z-index: 100;
            border-left: 3px solid var(--accent-orange);
            overflow-y: auto;
        }

        .sidebar-brand {
            padding: 1.5rem;
            font-size: 1.4rem;
            font-weight: 900;
            color: #FFFFFF;
            border-bottom: 1px solid rgba(244, 234, 213, 0.15);
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .sidebar-brand span.badge {
            background-color: var(--accent-orange);
            color: #FFFFFF;
            font-size: 0.75rem;
            padding: 0.2rem 0.5rem;
            border-radius: 4px;
        }

        .sidebar-nav {
            list-style: none;
            padding: 1rem 0;
            flex: 1;
        }

        .sidebar-nav li a {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            padding: 0.75rem 1.5rem;
            color: var(--bg-sand);
            font-weight: 500;
            font-size: 0.95rem;
        }

        .sidebar-nav li a:hover,
        .sidebar-nav li.active a {
            background-color: rgba(211, 84, 0, 0.2);
            color: #FFFFFF;
            border-right: 4px solid var(--accent-orange);
        }

        .sidebar-footer {
            padding: 1.25rem 1.5rem;
            border-top: 1px solid rgba(244, 234, 213, 0.15);
            font-size: 0.85rem;
        }

        /* Main Wrapper */
        .main-wrapper {
            margin-right: var(--sidebar-width);
            flex: 1;
            display: flex;
            flex-direction: column;
            min-height: 100vh;
        }

        .topbar {
            background: #FFFFFF;
            border-bottom: 1px solid var(--card-border);
            height: 64px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0 2rem;
            position: sticky;
            top: 0;
            z-index: 90;
        }

        .content-area {
            padding: 2rem;
            flex: 1;
        }

        /* Standard Components */
        .card {
            background: #FFFFFF;
            border: 1px solid var(--card-border);
            border-radius: 12px;
            padding: 1.5rem;
            margin-bottom: 1.5rem;
            box-shadow: 0 4px 15px rgba(93, 64, 55, 0.05);
        }

        .card-title {
            font-size: 1.25rem;
            font-weight: 800;
            color: var(--text-earth-dark);
            margin-bottom: 1rem;
        }

        .btn-cta {
            background-color: var(--accent-orange);
            color: #FFFFFF !important;
            padding: 0.5rem 1.25rem;
            border-radius: 6px;
            font-weight: 700;
            border: none;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            font-size: 0.9rem;
            transition: all 0.2s;
        }

        .btn-cta:hover {
            background-color: var(--accent-orange-hover);
        }

        .btn-secondary {
            background-color: var(--bg-sand-light);
            color: var(--text-earth);
            border: 1px solid var(--card-border);
            padding: 0.5rem 1.2rem;
            border-radius: 6px;
            font-weight: 700;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            font-size: 0.9rem;
        }

        .btn-secondary:hover {
            background-color: var(--card-border);
        }

        .btn-danger {
            background-color: #C62828;
            color: #FFFFFF !important;
            padding: 0.45rem 1rem;
            border-radius: 6px;
            font-weight: 700;
            border: none;
            cursor: pointer;
            font-size: 0.85rem;
        }

        .btn-success {
            background-color: #2E7D32;
            color: #FFFFFF !important;
            padding: 0.45rem 1rem;
            border-radius: 6px;
            font-weight: 700;
            border: none;
            cursor: pointer;
            font-size: 0.85rem;
        }

        /* Form Controls */
        .form-control {
            width: 100%;
            padding: 0.6rem 0.9rem;
            border: 1px solid var(--card-border);
            border-radius: 6px;
            font-family: 'Tajawal', sans-serif;
            font-size: 0.95rem;
            color: var(--text-earth);
            background: var(--bg-sand-light);
        }

        .form-control:focus {
            outline: none;
            border-color: var(--accent-orange);
            background: #FFFFFF;
        }

        /* Tables */
        .table-responsive {
            width: 100%;
            overflow-x: auto;
        }

        table.admin-table {
            width: 100%;
            border-collapse: collapse;
            text-align: right;
            font-size: 0.9rem;
        }

        table.admin-table th {
            background-color: var(--bg-sand-light);
            color: var(--text-earth-dark);
            font-weight: 800;
            padding: 0.75rem 1rem;
            border-bottom: 2px solid var(--card-border);
        }

        table.admin-table td {
            padding: 0.75rem 1rem;
            border-bottom: 1px solid var(--card-border);
            color: var(--text-earth);
            vertical-align: middle;
        }

        table.admin-table tr:hover {
            background-color: rgba(244, 234, 213, 0.4);
        }

        /* Badges */
        .badge {
            display: inline-block;
            padding: 0.2rem 0.55rem;
            border-radius: 4px;
            font-size: 0.75rem;
            font-weight: 700;
        }

        .badge-accepted { background: #E8F5E9; color: #2E7D32; }
        .badge-waitlisted { background: #FFF3E0; color: #E65100; }
        .badge-under_review { background: #E3F2FD; color: #1565C0; }
        .badge-rejected { background: #FFEBEE; color: #C62828; }
        .badge-active { background: #E8F5E9; color: #2E7D32; }
        .badge-revoked { background: #FFEBEE; color: #C62828; }

        /* Alerts */
        .alert {
            padding: 0.85rem 1.25rem;
            border-radius: 8px;
            margin-bottom: 1.25rem;
            font-size: 0.95rem;
            font-weight: 500;
        }
        .alert-success { background: #E8F5E9; color: #2E7D32; border: 1px solid #A5D6A7; }
        .alert-error { background: #FFEBEE; color: #C62828; border: 1px solid #EF9A9A; }
    </style>
    @stack('styles')
</head>
<body>
    <!-- Sidebar -->
    <aside class="sidebar">
        <div class="sidebar-brand">
            <span>لوحة تحكم بنيان</span>
            <span class="badge">Admin</span>
        </div>

        <ul class="sidebar-nav">
            @can('manage-overview')
            <li class="{{ request()->routeIs('admin.dashboard') ? 'active' : '' }}">
                <a href="{{ route('admin.dashboard') }}">📊 النظرة العامة والمؤشرات</a>
            </li>
            @endcan
            @can('manage-programs')
            <li class="{{ request()->routeIs('admin.programs.*') ? 'active' : '' }}">
                <a href="{{ route('admin.programs.index') }}">📚 دليل البرامج</a>
            </li>
            <li class="{{ request()->routeIs('admin.runs.*') ? 'active' : '' }}">
                <a href="{{ route('admin.runs.index') }}">🚀 الدفعات التشغيلية</a>
            </li>
            @endcan
            @can('manage-reviews')
            <li class="{{ request()->routeIs('admin.reviews.*') ? 'active' : '' }}">
                <a href="{{ route('admin.reviews.index') }}">⭐ مراجعة التقييمات</a>
            </li>
            @endcan
            @can('manage-certificates')
            <li class="{{ request()->routeIs('admin.certificates.*') ? 'active' : '' }}">
                <a href="{{ route('admin.certificates.index') }}">🎓 الشهادات الموثقة</a>
            </li>
            @endcan
            @can('manage-inquiries')
            <li class="{{ request()->routeIs('admin.inquiries.*') ? 'active' : '' }}">
                <a href="{{ route('admin.inquiries.index') }}">🤝 طلبات الانضمام والشراكة</a>
            </li>
            @endcan
            <li style="margin-top: 2rem; border-top: 1px solid rgba(244, 234, 213, 0.15);">
                <a href="{{ route('public.home') }}" target="_blank">🌐 الموقع العام للمنصة &rarr;</a>
            </li>
        </ul>

        <div class="sidebar-footer">
            <div style="font-weight: 700; color: #FFFFFF;">{{ Auth::user()?->name ?? 'مدير النظام' }}</div>
            <div style="color: var(--muted-stone-light); font-size: 0.8rem;">{{ Auth::user()?->role ?? 'Admin' }}</div>
            <form action="{{ route('admin.logout') }}" method="POST" style="margin-top: 0.75rem;">
                @csrf
                <button type="submit" class="btn-secondary" style="width: 100%; justify-content: center; font-size: 0.8rem; padding: 0.35rem;">
                    تسجيل الخروج
                </button>
            </form>
        </div>
    </aside>

    <!-- Main Content Wrapper -->
    <div class="main-wrapper">
        <div class="topbar">
            <div>
                <strong style="font-size: 1.15rem; color: var(--text-earth-dark);">@yield('header_title', 'لوحة التحكم الإدارية')</strong>
            </div>
            <div>
                <span style="font-size: 0.85rem; color: var(--muted-stone);">التوقيت المعتمد: UTC | {{ now()->format('Y-m-d H:i') }}</span>
            </div>
        </div>

        <div class="content-area">
            @if(session('success_message'))
                <div class="alert alert-success">
                    ✅ {{ session('success_message') }}
                </div>
            @endif

            @if($errors->any())
                <div class="alert alert-error" style="display: flex; align-items: flex-start; gap: 0.75rem;">
                    <span style="font-size: 1.25rem; line-height: 1.2;">⚠️</span>
                    <div style="flex: 1;">
                        <strong style="display: block; margin-bottom: 0.25rem;">يرجى تصحيح الأخطاء التالية:</strong>
                        <ul style="margin: 0; padding-right: 1.25rem; font-size: 0.9rem;">
                            @foreach($errors->all() as $err)
                                <li>{{ $err }}</li>
                            @endforeach
                        </ul>
                    </div>
                </div>
            @endif

            @yield('content')
        </div>
    </div>

    @stack('scripts')
</body>
</html>
