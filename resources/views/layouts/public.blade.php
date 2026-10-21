<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'منصة بنيان — تمكين الكفاءات الرقمية')</title>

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
            --shadow-subtle: 0 4px 20px -2px rgba(93, 64, 55, 0.08);
            --shadow-hover: 0 10px 25px -4px rgba(211, 84, 0, 0.15);
        }

        html {
            scroll-behavior: smooth;
            scroll-padding-top: 85px;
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
            flex-direction: column;
        }

        a {
            color: inherit;
            text-decoration: none;
            transition: all 0.2s ease;
        }

        /* Navbar */
        .navbar {
            background-color: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(8px);
            border-bottom: 2px solid var(--card-border);
            position: sticky;
            top: 0;
            z-index: 50;
            box-shadow: var(--shadow-subtle);
        }

        .container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 0 1.5rem;
        }

        .nav-content {
            display: flex;
            align-items: center;
            justify-content: space-between;
            height: 72px;
        }

        .brand-logo {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            font-weight: 900;
            font-size: 1.5rem;
            color: var(--text-earth-dark);
        }

        .brand-badge {
            background-color: var(--accent-orange);
            color: #FFFFFF;
            padding: 0.2rem 0.6rem;
            border-radius: 6px;
            font-size: 0.85rem;
            font-weight: 700;
        }

        .nav-links {
            display: flex;
            align-items: center;
            gap: 1.75rem;
            list-style: none;
            font-weight: 500;
        }

        .nav-links a:hover {
            color: var(--accent-orange);
        }

        .btn-cta {
            background-color: var(--accent-orange);
            color: #FFFFFF !important;
            padding: 0.6rem 1.4rem;
            border-radius: 8px;
            font-weight: 700;
            border: none;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            transition: all 0.2s ease;
            box-shadow: 0 4px 12px rgba(211, 84, 0, 0.25);
        }

        .btn-cta:hover {
            background-color: var(--accent-orange-hover);
            transform: translateY(-1px);
            box-shadow: 0 6px 16px rgba(211, 84, 0, 0.35);
        }

        .btn-secondary {
            background-color: transparent;
            color: var(--text-earth);
            border: 2px solid var(--text-earth);
            padding: 0.55rem 1.3rem;
            border-radius: 8px;
            font-weight: 700;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            transition: all 0.2s ease;
        }

        .btn-secondary:hover {
            background-color: var(--text-earth);
            color: #FFFFFF;
        }

        /* Flash Alerts */
        .alert {
            padding: 1rem 1.5rem;
            border-radius: 8px;
            margin-bottom: 1.5rem;
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .alert-success {
            background-color: #E8F5E9;
            color: #2E7D32;
            border: 1px solid #A5D6A7;
        }

        .alert-error {
            background-color: #FFEBEE;
            color: #C62828;
            border: 1px solid #EF9A9A;
        }

        .alert-info {
            background-color: #E3F2FD;
            color: #1565C0;
            border: 1px solid #90CAF9;
        }

        /* Main Content */
        main {
            flex: 1;
            padding: 2.5rem 0;
        }

        /* Cards & Components */
        .card {
            background-color: var(--card-bg);
            border: 1px solid var(--card-border);
            border-radius: 14px;
            padding: 2rem;
            box-shadow: var(--shadow-subtle);
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }

        .card:hover {
            box-shadow: var(--shadow-hover);
        }

        /* Footer */
        footer {
            background-color: var(--text-earth-dark);
            color: var(--bg-sand);
            padding: 3rem 0 2rem;
            margin-top: auto;
            border-top: 4px solid var(--accent-orange);
        }

        .footer-content {
            display: grid;
            grid-template-columns: 2fr 1fr 1fr;
            gap: 2.5rem;
            margin-bottom: 2rem;
        }

        .footer-bottom {
            border-top: 1px solid rgba(244, 234, 213, 0.15);
            padding-top: 1.5rem;
            text-align: center;
            font-size: 0.9rem;
            color: var(--muted-stone-light);
        }

        @media (max-width: 768px) {
            .nav-links {
                display: none;
            }
            .footer-content {
                grid-template-columns: 1fr;
                gap: 1.5rem;
            }
        }
    </style>
    @stack('styles')
</head>
<body>
    <!-- Top Navigation -->
    <header class="navbar">
        <div class="container nav-content">
            <a href="{{ route('public.home') }}" class="brand-logo">
                <span>بنيان</span>
                <span class="brand-badge">Bunyan</span>
            </a>

            <nav>
                <ul class="nav-links">
                    <li><a href="{{ route('public.home') }}">الرئيسية</a></li>
                    <li><a href="{{ route('public.home') }}#programs">البرامج والمعسكرات</a></li>
                    <li><a href="{{ route('public.home') }}#archive">أرشيف الورش</a></li>
                    <li><a href="{{ route('public.home') }}#inquiries">انضم كشريك أو مرشد</a></li>
                </ul>
            </nav>

            <div>
                <a href="{{ route('public.home') }}#programs" class="btn-cta">
                    تصفح الفرص المتاحة
                </a>
            </div>
        </div>
    </header>

    <!-- Page Content -->
    <main>
        <div class="container">
            @if(session('success_message') || session('status'))
                <div class="alert alert-success">
                    <span>✅</span>
                    <span>{{ session('success_message') ?? session('status') }}</span>
                </div>
            @endif

            @if(session('error') || $errors->any())
                <div class="alert alert-error">
                    <span>⚠️</span>
                    <div>
                        @if(session('error'))
                            <div>{{ session('error') }}</div>
                        @endif
                        @foreach($errors->all() as $error)
                            <div>{{ $error }}</div>
                        @endforeach
                    </div>
                </div>
            @endif

            @yield('content')
        </div>
    </main>

    <!-- Footer -->
    <footer>
        <div class="container">
            <div class="footer-content">
                <div>
                    <h3 style="font-size: 1.4rem; margin-bottom: 0.75rem; color: #FFFFFF;">منصة بنيان</h3>
                    <p style="color: var(--muted-stone-light); font-size: 0.95rem; max-width: 480px;">
                        مبادرة تقنية مجتمعية متخصصة في تأهيل الكفاءات البرمجية عبر معسكرات مكثفة وورش عمل تطبيقية تفاعلية بإشراف نخبة من الخبراء والمرشدين.
                    </p>
                </div>
                <div>
                    <h4 style="color: #FFFFFF; margin-bottom: 0.75rem;">روابط سريعة</h4>
                    <ul style="list-style: none; display: flex; flex-direction: column; gap: 0.5rem; font-size: 0.9rem;">
                        <li><a href="{{ route('public.home') }}#programs">دليل المعسكرات</a></li>
                        <li><a href="{{ route('public.home') }}#archive">التسجيلات والورش</a></li>
                        <li><a href="{{ route('public.home') }}#metrics">إحصائيات الأثر</a></li>
                    </ul>
                </div>
                <div>
                    <h4 style="color: #FFFFFF; margin-bottom: 0.75rem;">التحقق والتوثيق</h4>
                    <p style="color: var(--muted-stone-light); font-size: 0.9rem; margin-bottom: 0.75rem;">
                        يمكنك التحقق الفوري من صحة وموثوقية أي وثيقة صادرة عن بنيان.
                    </p>
                    <form action="{{ route('public.certificates.index') }}" method="GET" style="display: flex; gap: 0.5rem; margin-bottom: 0.5rem;">
                        <input type="text" name="code" placeholder="رمز الشهادة..." required style="padding: 0.4rem 0.6rem; border-radius: 6px; border: 1px solid rgba(255,255,255,0.25); background: rgba(255,255,255,0.1); color: #fff; font-size: 0.85rem; width: 150px; font-family: monospace;">
                        <button type="submit" style="background: var(--accent-orange); color: #fff; border: none; border-radius: 6px; padding: 0.4rem 0.75rem; font-weight: 700; cursor: pointer; font-size: 0.85rem;">فحص &larr;</button>
                    </form>
                    <a href="{{ route('public.certificates.index') }}" style="color: var(--muted-stone-light); font-size: 0.8rem; text-decoration: underline;">
                        بوابة التحقق من الشهادات
                    </a>
                </div>
            </div>
            <div class="footer-bottom">
                &copy; {{ date('Y') }} منصة بنيان. جميع الحقوق محفوظة.
            </div>
        </div>
    </footer>

    <!-- Floating Scroll-to-Top Button -->
    <button id="scrollToTopBtn" aria-label="الرجوع للأعلى" style="
        position: fixed;
        bottom: 2rem;
        left: 2rem;
        background: var(--accent-orange);
        color: #FFFFFF;
        width: 44px;
        height: 44px;
        border-radius: 50%;
        border: none;
        display: none;
        align-items: center;
        justify-content: center;
        box-shadow: 0 4px 14px rgba(211, 84, 0, 0.35);
        cursor: pointer;
        z-index: 99;
        font-size: 1.2rem;
        transition: transform 0.2s ease, opacity 0.2s ease, background 0.2s ease;
    ">
        ↑
    </button>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            // Enable manual scroll restoration so browser popstate won't abruptly snap
            if ('scrollRestoration' in history) {
                history.scrollRestoration = 'manual';
            }

            // Safely retrieve DOM element by ID or CSS selector without throwing DOMExceptions on invalid characters
            function getTargetElement(selector) {
                if (!selector) return null;
                const cleanId = selector.startsWith('#') ? selector.slice(1) : selector;
                const byId = document.getElementById(cleanId);
                if (byId) return byId;
                try {
                    return document.querySelector(selector);
                } catch (e) {
                    return null;
                }
            }

            // Function to smoothly scroll to an element or top
            function smoothScrollTo(targetSelector, updateHash) {
                if (targetSelector && targetSelector !== '#' && targetSelector !== '#top') {
                    const target = getTargetElement(targetSelector);
                    if (target) {
                        target.scrollIntoView({
                            behavior: 'smooth',
                            block: 'start'
                        });
                        if (updateHash) {
                            history.pushState(null, null, targetSelector);
                        }
                        return true;
                    }
                }

                // If target is top or empty or not found on home page, scroll to top smoothly
                window.scrollTo({
                    top: 0,
                    behavior: 'smooth'
                });
                if (updateHash) {
                    history.pushState(null, null, window.location.pathname + window.location.search);
                }
                return true;
            }

            // Intercept all links targeting the current page (with or without hash)
            document.querySelectorAll('a').forEach(function (anchor) {
                anchor.addEventListener('click', function (e) {
                    const href = this.getAttribute('href');
                    if (!href) return;

                    // Skip mailto, tel, javascript, external links
                    if (href.startsWith('mailto:') || href.startsWith('tel:') || href.startsWith('javascript:')) {
                        return;
                    }

                    try {
                        const url = new URL(href, window.location.href);

                        // Check if the link points to the same origin and pathname (e.g. within the current page)
                        const currentPath = window.location.pathname.replace(/\/$/, '');
                        const targetPath = url.pathname.replace(/\/$/, '');

                        if (url.origin === window.location.origin && currentPath === targetPath) {
                            if (url.hash && url.hash !== '#' && url.hash !== '#top') {
                                const target = getTargetElement(url.hash);
                                if (target) {
                                    e.preventDefault();
                                    smoothScrollTo(url.hash, true);
                                }
                            } else {
                                // Points to the top of current page (e.g. '/' or logo or 'الرئيسية' while scrolled or having a hash)
                                if (window.scrollY > 0 || window.location.hash) {
                                    e.preventDefault();
                                    smoothScrollTo(null, true);
                                }
                            }
                        }
                    } catch (err) {
                        // ignore URL parse errors on irregular hrefs
                    }
                });
            });

            // Smooth scroll on browser Back / Forward (popstate / hashchange)
            window.addEventListener('popstate', function () {
                if (window.location.hash) {
                    const target = getTargetElement(window.location.hash);
                    if (target) {
                        target.scrollIntoView({
                            behavior: 'smooth',
                            block: 'start'
                        });
                        return;
                    }
                }
                // No hash or target not found -> smooth scroll to top
                window.scrollTo({
                    top: 0,
                    behavior: 'smooth'
                });
            });

            // Initial load handling if URL has a hash
            if (window.location.hash) {
                setTimeout(function () {
                    const target = getTargetElement(window.location.hash);
                    if (target) {
                        target.scrollIntoView({
                            behavior: 'smooth',
                            block: 'start'
                        });
                    }
                }, 100);
            }

            // Smooth Scroll-to-Top Button
            const scrollBtn = document.getElementById('scrollToTopBtn');
            if (scrollBtn) {
                window.addEventListener('scroll', function () {
                    if (window.scrollY > 300) {
                        scrollBtn.style.display = 'flex';
                    } else {
                        scrollBtn.style.display = 'none';
                    }
                });

                scrollBtn.addEventListener('click', function () {
                    smoothScrollTo(null, true);
                });
            }
        });
    </script>

    @stack('scripts')
</body>
</html>
