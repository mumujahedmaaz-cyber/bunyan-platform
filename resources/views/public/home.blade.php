@extends('layouts.public')

@section('title', 'بُنيان — معسكرات وورش تقنية تطوعية')
@section('body_class', 'home-page')

@section('content')
<section class="home-hero" aria-labelledby="home-title">
    <div class="home-intro">
        <p class="home-kicker"><span aria-hidden="true"></span> فريق بُنيان التطوعي</p>
        <h1 id="home-title">تعلّم التقنية<br><em>بالممارسة.</em></h1>
        <p class="home-lede">معسكرات وورش تقنية تطوّر فيها مهاراتك بمشاريع تطبيقية وإرشاد من متطوّعين.</p>
        <div class="home-actions">
            <a href="#programs" class="btn-cta">استكشف البرامج <x-icon name="arrow" /></a>
            <a href="{{ route('public.about') }}" class="text-link">تعرّف على بنيان</a>
        </div>
    </div>
    <div class="home-visual">
        <img src="{{ asset('images/hero-dolls-960.webp') }}"
             srcset="{{ asset('images/hero-dolls-480.webp') }} 480w, {{ asset('images/hero-dolls-720.webp') }} 720w, {{ asset('images/hero-dolls-960.webp') }} 960w, {{ asset('images/hero-dolls-1440.webp') }} 1440w"
             sizes="(max-width: 700px) calc(100vw - 32px), (max-width: 1250px) 48vw, 560px"
             alt="" width="960" height="640" fetchpriority="high">
    </div>
</section>
<nav class="home-shortcuts" aria-label="خدمات سريعة">
    <a href="{{ route('public.applications.status') }}"><x-icon name="search" /> تابع طلبك</a>
    <a href="{{ route('public.certificates.index') }}"><x-icon name="shield" /> تحقّق من شهادة</a>
    <a href="{{ route('public.workshops.archive') }}"><x-icon name="play" /> الورش المسجّلة</a>
</nav>

<section id="programs" class="home-section" aria-labelledby="programs-title">
    <div class="section-heading">
        <h2 id="programs-title">البرامج والمعسكرات</h2>
        <p>قارن الموعد والالتزام وحالة التسجيل قبل اختيار برنامجك.</p>
    </div>
    <div class="catalog-tools" data-catalog-tools hidden>
        <div><label for="program-search">ابحث عن برنامج</label><input id="program-search" type="search" placeholder="اسم البرنامج أو المهارة"></div>
        <div><label for="program-type">النوع</label><select id="program-type"><option value="all">جميع البرامج</option><option value="bootcamp">المعسكرات</option><option value="workshop">الورش</option></select></div>
        <div><label for="program-availability">التسجيل</label><select id="program-availability"><option value="all">جميع الحالات</option><option value="open">مفتوح الآن</option><option value="scheduled">يفتح قريباً</option><option value="closed">مغلق</option></select></div>
    </div>
    <p id="catalog-count" class="catalog-count" role="status"></p>
    <div id="catalog-empty" class="empty-state" hidden><p>لا توجد برامج تطابق اختياراتك.</p><button type="button" class="btn-secondary" id="catalog-reset">مسح التصفية</button></div>
    <div class="home-program-grid">
        @forelse($catalogPrograms as $program)
            <article class="home-program program-card" data-type="{{ $program->type }}">
                <x-program-image :type="$program->type" sizes="(max-width: 700px) calc(100vw - 64px), (max-width: 1240px) 44vw, 550px" />
                <div class="program-type"><x-icon :name="$program->type === 'bootcamp' ? 'layers' : 'code'" /> {{ $program->type === 'bootcamp' ? 'معسكر' : 'ورشة' }}</div>
                <h3>{{ $program->title }}</h3>
                <p>{{ $program->short_description }}</p>
                @forelse($program->runs as $run)
                    @php
                        $open = $run->registrationIsOpen();
                        $scheduled = $run->status === 'registration_open' && $run->registration_starts_at?->isFuture();
                        $duration = $run->starts_at && $run->ends_at && $run->ends_at->gt($run->starts_at)
                            ? (int) ceil($run->starts_at->diffInMinutes($run->ends_at)) : null;
                        $durationLabel = null;
                        if ($duration !== null) {
                            if ($duration >= 10080 && $duration % 10080 === 0) {
                                $weeks = intdiv($duration, 10080);
                                $durationLabel = $weeks === 1 ? 'أسبوع واحد' : ($weeks === 2 ? 'أسبوعان' : $weeks.' أسابيع');
                            } elseif ($duration >= 1440) {
                                $days = (int) ceil($duration / 1440);
                                $durationLabel = $days === 1 ? 'يوم واحد' : ($days === 2 ? 'يومان' : $days.($days <= 10 ? ' أيام' : ' يوماً'));
                            } elseif ($duration >= 60) {
                                $hours = round($duration / 60, 1);
                                $durationLabel = $hours === 1.0 ? 'ساعة واحدة' : ($hours === 2.0 ? 'ساعتان' : $hours.($hours >= 3 && $hours <= 10 && floor($hours) === $hours ? ' ساعات' : ' ساعة'));
                            } else {
                                $durationLabel = $duration.' دقيقة';
                            }
                        }
                    @endphp
                    <div class="catalog-run" data-registration="{{ $open ? 'open' : ($scheduled ? 'scheduled' : 'closed') }}">
                        <div class="catalog-run-title">
                            <strong>{{ $run->cohort_title }}</strong>
                            <span class="state-chip {{ $open ? 'state-open' : '' }}">{{ $open ? 'التسجيل مفتوح' : ($scheduled ? 'يفتح قريباً' : ($run->status === 'ongoing' ? 'جارية حالياً' : 'التسجيل مغلق')) }}</span>
                        </div>
                        <dl>
                            @if($run->starts_at)
                                <div><dt>البداية</dt><dd><time datetime="{{ $run->starts_at->format('Y-m-d') }}"><bdi>{{ $run->starts_at->format('Y-m-d') }}</bdi></time></dd></div>
                            @endif
                            @if($scheduled)
                                <div><dt>فتح التسجيل</dt><dd><time datetime="{{ $run->registration_starts_at->format('Y-m-d') }}"><bdi>{{ $run->registration_starts_at->format('Y-m-d') }}</bdi></time></dd></div>
                            @endif
                            @if($run->time_commitment || $duration !== null)
                                <div><dt>{{ $run->time_commitment ? 'الالتزام' : 'المدة' }}</dt><dd>{{ $run->time_commitment ?: $durationLabel }}</dd></div>
                            @endif
                            @if($run->participant_requirements)
                                <div><dt>متطلبات المشاركة</dt><dd>{{ \Illuminate\Support\Str::limit($run->participant_requirements, 95) }}</dd></div>
                            @endif
                        </dl>
                        <a class="text-link" href="{{ route('public.runs.show', [$program->slug, $run->run_code]) }}">{{ $open ? 'عرض البرنامج والتقديم' : 'عرض تفاصيل الدفعة' }} <x-icon name="arrow" /></a>
                    </div>
                @empty
                    <p class="catalog-run" data-registration="closed">لا توجد دفعات معلنة حالياً.</p>
                @endforelse
            </article>
        @empty
            <p class="empty-state">لا توجد برامج منشورة حالياً.</p>
        @endforelse
    </div>
</section>

<section class="home-section join-section" aria-labelledby="join-title">
    <div class="section-heading"><h2 id="join-title">كيف تنضم؟</h2></div>
    <ol class="join-steps">
        <li><strong>اختر برنامجاً</strong><p>اقرأ المتطلبات وتأكد من ملاءمة الموعد والوقت المطلوب.</p></li>
        <li><strong>قدّم وأكّد بريدك</strong><p>أرسل النموذج وافتح رابط التأكيد لتثبيت الطلب.</p></li>
        <li><strong>تابع حالة طلبك</strong><p>استخدم بريد التسجيل للحصول على رابط المتابعة ومعرفة الخطوة التالية.</p></li>
    </ol>
</section>

<section id="inquiries" class="home-section home-community" aria-labelledby="community-title">
    <div>
        <h2 id="community-title">شارك في بُنيان</h2>
        <p>ساهم بوقتك في التنظيم أو الإرشاد، أو اعرض شراكة تدعم البرامج.</p>
    </div>
    <div class="home-actions">
        <a class="btn-cta" href="{{ route('public.volunteer') }}">تطوّع معنا</a>
        <a class="btn-secondary" href="{{ route('public.support') }}">ادعم بنيان</a>
    </div>
</section>

@php($visibleMetrics = $metrics->filter(fn ($metric) => ($metric->display_total ?? ($metric->historical_base_value + $metric->cached_live_value)) > 0))
@if($visibleMetrics->isNotEmpty())
    <section id="metrics" class="home-section" aria-labelledby="metrics-title">
        <div class="section-heading"><h2 id="metrics-title">أثر بنيان بالأرقام</h2></div>
        <dl class="metrics-grid">
            @foreach($visibleMetrics as $metric)
                <div class="metric-card">
                    <dt>{{ $metric->label_ar }}</dt>
                    <dd class="metric-number"><bdi>{{ number_format($metric->display_total ?? ($metric->historical_base_value + $metric->cached_live_value)) }}</bdi></dd>
                </div>
            @endforeach
        </dl>
    </section>
@endif

<section id="archive" class="home-section archive-section" aria-labelledby="archive-title">
    <div class="section-heading archive-heading">
        <h2 id="archive-title">أرشيف الورش المسجّلة</h2>
        @if($recordedWorkshops->isNotEmpty())
            <a class="text-link" href="{{ route('public.workshops.archive') }}">عرض كل التسجيلات <x-icon name="arrow" /></a>
        @endif
    </div>
    <div class="archive-grid">
        @forelse($recordedWorkshops as $workshopRun)
            <x-workshop-recording :run="$workshopRun" />
        @empty
            <p class="empty-state">لا توجد تسجيلات منشورة حالياً.</p>
        @endforelse
    </div>
</section>


@if($featuredReviews->isNotEmpty())
    <section id="reviews" class="home-section" aria-labelledby="reviews-title">
        <div class="section-heading"><h2 id="reviews-title">من تجارب المشاركين</h2></div>
        <div class="reviews-grid">
            @foreach($featuredReviews as $review)
                <figure class="review-card">
                    <blockquote>{{ $review->comment }}</blockquote>
                    @if($review->student?->full_name)
                        <figcaption>{{ $review->student->full_name }} <span dir="ltr">({{ $review->rating }}/5)</span></figcaption>
                    @endif
                </figure>
            @endforeach
        </div>
    </section>
@endif

<section id="faq" class="home-section" aria-labelledby="faq-title">
    <div class="section-heading"><h2 id="faq-title">الأسئلة الشائعة</h2></div>
    <div class="faq-list">
        <details class="faq-item"><summary>كيف أعرف إن كان البرنامج يناسبني؟</summary><p>تجد في صفحة كل برنامج متطلبات المشاركة والمدة والوقت المتوقع.</p></details>
        <details class="faq-item"><summary>كيف أعرف نتيجة طلبي؟</summary><p>اطلب رابطاً من صفحة <a class="text-link" href="{{ route('public.applications.status') }}">متابعة طلب التسجيل</a> بالبريد الذي قدّمت منه.</p></details>
        <details class="faq-item"><summary>كيف أحصل على شهادة؟</summary><p>توضّح صفحة البرنامج شروط شهادة إتمام المعسكر أو شهادة حضور الورشة.</p></details>
    </div>
</section>
@endsection
