@extends('layouts.public')

@section('title', 'بنيان — تمكين وبناء الكفاءات التقنية الرائدة')

@push('styles')
<style>
    .hero {
        background: var(--surface-1);
        border: 2px solid var(--card-border);
        border-radius: 20px;
        padding: 4rem 2.5rem;
        text-align: center;
        margin-bottom: 3.5rem;
        box-shadow: var(--shadow-subtle);
    }
    .hero h1 {
        font-size: 2.8rem;
        font-weight: 900;
        color: var(--text-earth-dark);
        margin-bottom: 1rem;
        line-height: 1.25;
    }
    .hero p {
        font-size: 1.25rem;
        color: var(--muted-stone);
        max-width: 720px;
        margin: 0 auto 2rem;
    }
    .section-title {
        font-size: 2rem;
        font-weight: 800;
        color: var(--text-earth-dark);
        margin-bottom: 0.5rem;
        text-align: center;
    }
    .section-subtitle {
        color: var(--muted-stone);
        text-align: center;
        margin-bottom: 2.5rem;
        font-size: 1.05rem;
    }
    .metrics-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
        gap: 1.5rem;
        margin-bottom: 4rem;
    }
    .metric-card {
        background: var(--surface-2);
        border: 1px solid var(--card-border);
        border-radius: 12px;
        padding: 1.75rem 1.25rem;
        text-align: center;
        box-shadow: var(--shadow-subtle);
        transition: transform 0.2s;
    }
    .metric-card:hover {
        transform: translateY(-4px);
    }
    .metric-number {
        font-size: 2.5rem;
        font-weight: 900;
        color: var(--accent-orange);
        margin-bottom: 0.25rem;
    }
    .metric-label {
        font-size: 0.95rem;
        font-weight: 700;
        color: var(--text-earth);
    }
    .programs-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(340px, 1fr));
        gap: 2rem;
        margin-bottom: 4rem;
    }
    .program-card {
        background: var(--surface-2);
        border: 1px solid var(--card-border);
        border-radius: 16px;
        overflow: hidden;
        display: flex;
        flex-direction: column;
        box-shadow: var(--shadow-subtle);
        transition: transform 0.2s, box-shadow 0.2s;
    }
    .program-card:hover {
        transform: translateY(-4px);
        box-shadow: var(--shadow-hover);
    }
    .program-header {
        padding: 1.5rem;
        border-bottom: 1px solid var(--card-border);
        display: flex;
        justify-content: space-between;
        align-items: center;
    }
    .badge-type {
        font-size: 0.8rem;
        font-weight: 700;
        padding: 0.25rem 0.65rem;
        border-radius: 6px;
    }
    .badge-bootcamp {
        background-color: var(--surface-3);
        color: var(--sand);
    }
    .badge-workshop {
        background-color: var(--surface-3);
        color: var(--sand);
    }
    .badge-status {
        font-size: 0.75rem;
        font-weight: 700;
        padding: 0.2rem 0.5rem;
        border-radius: 4px;
        background: var(--warning-bg);
        color: var(--warning);
    }
    .program-body {
        padding: 1.5rem;
        flex: 1;
    }
    .program-body h3 {
        font-size: 1.35rem;
        font-weight: 800;
        margin-bottom: 0.5rem;
        color: var(--text-earth-dark);
    }
    .program-body p {
        color: var(--muted-stone);
        font-size: 0.95rem;
        margin-bottom: 1.25rem;
    }
    .run-list {
        display: flex;
        flex-direction: column;
        gap: 0.75rem;
    }
    .run-item {
        background: var(--bg-sand-light);
        border: 1px solid var(--card-border);
        border-radius: 8px;
        padding: 0.75rem 1rem;
        display: flex;
        justify-content: space-between;
        align-items: center;
    }
    .archive-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
        gap: 1.5rem;
        margin-bottom: 4rem;
    }
    .archive-card {
        background: var(--surface-2);
        border: 1px solid var(--card-border);
        border-radius: 12px;
        padding: 1.25rem;
        box-shadow: var(--shadow-subtle);
    }
    .reviews-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
        gap: 1.5rem;
        margin-bottom: 4rem;
    }
    .review-card {
        background: var(--surface-2);
        border: 1px solid var(--card-border);
        border-radius: 12px;
        padding: 1.5rem;
        box-shadow: var(--shadow-subtle);
    }
    .review-stars {
        color: var(--warning);
        font-size: 1.1rem;
        margin-bottom: 0.5rem;
    }
    .inquiry-box {
        background: var(--surface-2);
        border: 2px solid var(--card-border);
        border-radius: 16px;
        padding: 2.5rem;
        max-width: 800px;
        margin: 0 auto 3rem;
        box-shadow: var(--shadow-subtle);
    }
    .form-group {
        margin-bottom: 1.25rem;
    }
    .form-group label {
        display: block;
        font-weight: 700;
        margin-bottom: 0.4rem;
        color: var(--text-earth-dark);
        font-size: 0.95rem;
    }
    .form-control {
        width: 100%;
        padding: 0.75rem 1rem;
        border: 1px solid var(--card-border);
        border-radius: 8px;
        font-family: 'Alexandria', sans-serif;
        font-size: 1rem;
        color: var(--text-earth);
        background-color: var(--bg-sand-light);
        transition: border-color 0.2s;
    }
    .form-control:focus {
        outline: none;
        border-color: var(--accent-orange);
        background-color: var(--surface-2);
    }
    .quick-filter-pills {
        display: flex;
        flex-wrap: wrap;
        justify-content: center;
        gap: 0.65rem;
        margin-bottom: 1.5rem;
    }
    .quick-filter-btn {
        padding: 0.45rem 1.05rem;
        border-radius: 999px;
        border: 1px solid var(--card-border);
        background: var(--surface-2);
        color: var(--text-earth);
        font-weight: 700;
        font-size: 0.9rem;
        cursor: pointer;
        transition: all 0.2s;
    }
    .quick-filter-btn[aria-pressed="true"] {
        background: var(--accent-orange);
        border-color: var(--accent-orange);
        color: #ffffff;
    }
    .faq-list {
        max-width: 820px;
        margin: 0 auto 4rem;
        display: grid;
        gap: 0.9rem;
    }
    .faq-item {
        background: var(--surface-2);
        border: 1px solid var(--card-border);
        border-radius: 12px;
        padding: 1rem 1.25rem;
    }
    .faq-item summary {
        font-weight: 800;
        font-size: 1.02rem;
        color: var(--text-earth-dark);
        cursor: pointer;
    }
    .faq-item p {
        margin-top: 0.75rem;
        color: var(--muted-stone);
        font-size: 0.95rem;
        line-height: 1.75;
    }
</style>
@endpush

@section('content')
<!-- Hero Section -->
<section class="hero">
    <div class="hero-copy">
        <span class="eyebrow">بنيان / مجتمع يتعلّم ويَبني</span>
        <h1>المعرفة بداية.<br><em>والبناء أثر.</em></h1>
        <p>طوّر مهاراتك التقنية بالتطبيق. معسكرات متعمقة وورش عملية، تجمعك بخبراء ومتعلمين يؤمنون أن أفضل طريقة للتعلّم هي أن تبني.</p>
        <div class="hero-actions">
            <a href="#programs" class="btn-cta">اكتشف برنامجك القادم <x-icon name="arrow" /></a>
            <a href="#archive" class="btn-secondary"><x-icon name="play" /> تعلّم من الورش المسجلة</a>
        </div>
        <div class="hero-note">تعلّم تطبيقي · مجتمع تقني · إنجاز موثّق</div>
    </div>
    <div class="architecture" aria-hidden="true">
        <svg viewBox="0 0 400 380" fill="none"><defs><linearGradient id="building-light" x1="70" y1="310" x2="300" y2="30" gradientUnits="userSpaceOnUse"><stop stop-color="#5d4037" stop-opacity=".2"/><stop offset="1" stop-color="#d59a65" stop-opacity=".7"/></linearGradient></defs><path d="M35 300 200 365 365 300M35 260 200 325 365 260M35 220 200 285 365 220" stroke="#74523a" stroke-opacity=".4"/><path d="m85 245 115 45 115-45V110L200 65 85 110v135Z" fill="url(#building-light)" stroke="#9e704d"/><path d="m85 110 115 45 115-45M200 155v135M125 126v134M165 142v134M240 140v134M280 125v135" stroke="#b98b62" stroke-opacity=".5"/><path d="m115 105 85-34 85 34-85 34-85-34Z" fill="#171210" stroke="#b58a63"/><path d="M200 71V28m0 0-12 12m12-12 12 12" stroke="#edaa78"/><path d="m45 180 32-13m246 0 32 13M200 320v24" stroke="#edaa78"/><circle cx="200" cy="28" r="4" fill="#edaa78"/></svg>
        <span class="architecture-label">كل مهارة لبنة. وكل تجربة تبني.</span>
    </div>
</section>
<nav class="journey-strip" aria-label="اختر مسارك">
    <a href="#programs"><x-icon name="layers" /><span><strong>ابنِ مهارة جديدة</strong><small>اكتشف المعسكرات والورش المتاحة</small></span></a>
    <a href="{{ route('public.certificates.index') }}"><x-icon name="shield" /><span><strong>تحقق من إنجاز</strong><small>ابحث في سجل شهادات بنيان</small></span></a>
    <a href="#inquiries"><x-icon name="users" /><span><strong>كن جزءًا من الأثر</strong><small>شارك بخبرتك أو ادعم المجتمع</small></span></a>
</nav>

<!-- Active Programs Catalog -->
<section id="programs">
    <span class="section-index">01 / مسارات التعلّم</span><h2 class="section-title">خطوتك القادمة، تبدأ هنا.</h2>
    <p class="section-subtitle">اختر تجربة تناسبك، ثم استعرض تفاصيل الدفعة ومواعيدها وحالة التسجيل.</p>
    <div class="quick-filter-pills" role="group" aria-label="تصفية سريعة للبرامج واللقاءات">
        <button type="button" class="quick-filter-btn" data-quick-filter="all" aria-pressed="true">الكل</button>
        <button type="button" class="quick-filter-btn" data-quick-filter="bootcamp" aria-pressed="false">معسكرات</button>
        <button type="button" class="quick-filter-btn" data-quick-filter="workshop" aria-pressed="false">ورشات</button>
        <button type="button" class="quick-filter-btn" data-quick-filter="recorded" aria-pressed="false">لقاءات مسجّلة</button>
    </div>
    <div class="catalog-tools">
        <div><label for="program-search">ابحث عن برنامج يناسبك</label><input id="program-search" type="search" placeholder="اسم البرنامج أو المهارة…" aria-describedby="catalog-count"></div>
        <div><label for="program-type">نوع التجربة</label><select id="program-type"><option value="all">جميع البرامج</option><option value="bootcamp">المعسكرات</option><option value="workshop">ورش العمل</option></select></div>
        <div><label for="program-availability">حالة التسجيل</label><select id="program-availability"><option value="all">جميع الحالات</option><option value="open">التسجيل مفتوح</option></select></div>
    </div><p id="catalog-count" role="status" aria-live="polite">{{ $catalogPrograms->count() }} برامج في الدليل</p><div id="catalog-empty" class="empty-state" hidden><x-icon name="search" /><p>لا توجد برامج تطابق اختياراتك.</p><button type="button" class="btn-secondary" id="catalog-reset">مسح البحث والتصفية</button></div>
    <div class="programs-grid">
        @forelse($catalogPrograms as $program)
            <article class="program-card" data-type="{{ $program->type }}" data-open-registration="{{ $program->runs->contains('status', 'registration_open') ? 'true' : 'false' }}">
                <div class="program-header">
                    <span class="badge-type {{ $program->type === 'bootcamp' ? 'badge-bootcamp' : 'badge-workshop' }}">
                        <x-icon :name="$program->type === 'bootcamp' ? 'layers' : 'code'" /> {{ $program->type === 'bootcamp' ? 'معسكر تدريبي مكثف' : 'ورشة عمل تطبيقية' }}
                    </span>
                    <span class="badge-status">{{ $program->runs->count() }} دفعات منشورة</span>
                </div>
                <div class="program-body">
                    <h3>{{ $program->title }}</h3>
                    <p>{{ $program->short_description }}</p>

                    <div class="run-list">
                        @foreach($program->runs as $run)
                            @php
                                $durationLabel = null;
                                if ($run->starts_at && $run->ends_at && $run->ends_at->gt($run->starts_at)) {
                                    $diffHours = max(1, (int) $run->starts_at->diffInHours($run->ends_at));
                                    if ($diffHours >= 24 * 7) {
                                        $weeks = (int) ceil($diffHours / (24 * 7));
                                        $durationLabel = $weeks === 1 ? 'أسبوع واحد' : ($weeks === 2 ? 'أسبوعان' : "{$weeks} أسابيع");
                                    } elseif ($diffHours >= 24) {
                                        $days = (int) ceil($diffHours / 24);
                                        $durationLabel = $days === 1 ? 'يوم واحد' : ($days === 2 ? 'يومان' : "{$days} أيام");
                                    } else {
                                        $durationLabel = $diffHours === 1 ? 'ساعة واحدة' : ($diffHours === 2 ? 'ساعتان' : "{$diffHours} ساعات");
                                    }
                                }
                            @endphp
                            <div class="run-item" style="flex-wrap: wrap; gap: 0.65rem;">
                                <div>
                                    <div style="display: flex; align-items: center; gap: 0.5rem; flex-wrap: wrap; margin-bottom: 0.25rem;">
                                        <strong style="color: var(--text-earth-dark);">{{ $run->cohort_title }}</strong>
                                        <span class="badge-status" style="{{ $run->status === 'registration_open' ? 'background: var(--success-bg); color: var(--success);' : '' }}">
                                            {{ $run->status === 'registration_open' ? 'التسجيل مفتوح' : 'جارية حالياً' }}
                                        </span>
                                    </div>
                                    <div style="display: flex; gap: 0.75rem; flex-wrap: wrap; font-size: 0.8rem; color: var(--muted-stone);">
                                        @if($run->starts_at)
                                            <span>تاريخ البدء: <strong>{{ $run->starts_at->format('Y-m-d') }}</strong></span>
                                        @elseif($run->registration_starts_at)
                                            <span>فتح التسجيل: <strong>{{ $run->registration_starts_at->format('Y-m-d') }}</strong></span>
                                        @endif
                                        @if($durationLabel)
                                            <span>المدة: <strong>{{ $durationLabel }}</strong></span>
                                        @endif
                                    </div>
                                </div>
                                <a href="{{ route('public.runs.show', ['programSlug' => $program->slug, 'runCode' => $run->run_code]) }}" class="btn-cta" style="padding: 0.4rem 0.9rem; font-size: 0.85rem;">
                                    {{ $run->status === 'registration_open' ? 'عرض البرنامج والتقديم' : 'عرض تفاصيل الدفعة' }}
                                </a>
                            </div>
                        @endforeach
                        @if($program->runs->isEmpty())
                            <p class="no-cohorts">لا توجد دفعات مفتوحة حالياً. تابع الدليل للاطلاع على المواعيد القادمة.</p>
                        @endif
                    </div>
                </div>
            </article>
        @empty
            <div style="grid-column: 1 / -1; text-align: center; color: var(--muted-stone); padding: 3rem;">
                لا توجد برامج متاحة للتسجيل حالياً، تابعنا للمزيد من الإعلانات قريباً.
            </div>
        @endforelse
    </div>
</section>

<!-- Metrics Section -->
<section id="metrics">
    <span class="section-index">02 / أثر مشترك</span><h2 class="section-title">أثر بنيان بالأرقام</h2>
    <p class="section-subtitle">إحصائيات حية وموثقة تعكس مسيرة التعلم والإنجاز</p>
    <div class="metrics-grid">
        @forelse($metrics as $metric)
            <div class="metric-card">
                <div class="metric-number">{{ number_format($metric->display_total ?? ($metric->historical_base_value + $metric->cached_live_value)) }}</div>
                <div class="metric-label">{{ $metric->label_ar }}</div>
            </div>
        @empty
            <div style="grid-column: 1 / -1; text-align: center; color: var(--muted-stone);">
                لا توجد إحصائيات معروضة حالياً.
            </div>
        @endforelse
    </div>
</section>

<!-- Recorded Workshops Archive -->
<section id="archive">
    <span class="section-index">03 / معرفة متاحة</span><h2 class="section-title">أرشيف الورش المسجلة</h2>
    <p class="section-subtitle">تسجيلات مجانية متاحة للمجتمع للاستفادة والتعلم الذاتي</p>
    <div class="archive-grid">
        @forelse($recordedWorkshops as $workshopRun)
            <div class="archive-card">
                <span class="badge-type badge-workshop" style="margin-bottom: 0.5rem; display: inline-block;">ورشة مسجلة</span>
                <h4 style="font-size: 1.15rem; margin-bottom: 0.35rem; color: var(--text-earth-dark);">{{ $workshopRun->cohort_title }}</h4>
                <p style="font-size: 0.85rem; color: var(--muted-stone); margin-bottom: 1rem;">
                    {{ $workshopRun->program?->title ?? 'ورشة بنيان' }}
                </p>
                <a href="{{ $workshopRun->recorded_video_url }}" target="_blank" rel="noopener noreferrer" class="btn-secondary" style="width: 100%; justify-content: center; font-size: 0.9rem; padding: 0.45rem;">
                    <x-icon name="play" /> مشاهدة التسجيل
                </a>
            </div>
        @empty
            <div style="grid-column: 1 / -1; text-align: center; color: var(--muted-stone); padding: 2rem;">
                سيتم إضافة تسجيلات الورش المكتملة قريباً.
            </div>
        @endforelse
    </div>
</section>

<!-- Featured Reviews -->
@if($featuredReviews->isNotEmpty())
<section id="reviews" style="margin-bottom: 4rem;">
    <h2 class="section-title">آراء وقصص نجاح خريجينا الموثقين</h2>
    <p class="section-subtitle">تقييمات موثقة حصرياً من المشاركين الذين أكملوا برامجنا</p>
    <div class="reviews-grid">
        @foreach($featuredReviews as $review)
            <div class="review-card">
                <div class="review-stars">
                    {{ str_repeat('★', $review->rating) }}{{ str_repeat('☆', 5 - $review->rating) }}
                </div>
                <p style="font-size: 0.95rem; margin-bottom: 1rem; color: var(--text-earth); line-height: 1.5;">
                    "{{ $review->comment }}"
                </p>
                <div style="display: flex; justify-content: space-between; align-items: center; border-top: 1px solid var(--card-border); padding-top: 0.75rem;">
                    <strong style="font-size: 0.9rem; color: var(--text-earth-dark);">{{ $review->student?->full_name }}</strong>
                    <span style="font-size: 0.75rem; background: var(--success-bg); color: var(--success); padding: 0.2rem 0.5rem; border-radius: 4px; font-weight: 700;">
                        موثق ✓
                    </span>
                </div>
            </div>
        @endforeach
    </div>
</section>
@endif

<!-- FAQ Section -->
<section id="faq">
    <span class="section-index">04 / أسئلة شائعة</span>
    <h2 class="section-title">الأسئلة الشائعة</h2>
    <p class="section-subtitle">إجابات مختصرة حول برامج بنيان وشروط الالتحاق والشهادات</p>
    <div class="faq-list">
        <details class="faq-item" open>
            <summary>هل برامج ومعسكرات منصة بنيان مجانية؟</summary>
            <p>نعم، كافة المعسكرات التدريبية وورش العمل واللقاءات المسجّلة مجانية بالكامل ومقدمة كمبادرة تقنية مجتمعية دون أي رسوم مالية.</p>
        </details>
        <details class="faq-item">
            <summary>ما الالتزام الأسبوعي المطلوب في المعسكرات؟</summary>
            <p>تتطلب المعسكرات المكثفة متابعة يومية منتظمة (بمتوسط 10 إلى 15 ساعة أسبوعياً)، تشمل تسجيل الإنجاز اليومي، حضور الجلسات التفاعلية، وتسليم المشاريع التطبيقية في مواعيدها.</p>
        </details>
        <details class="faq-item">
            <summary>كيف تتم آلية التقديم والفرز والقبول؟</summary>
            <p>تُملأ استمارة الدفعة المتاحة على صفحة البرنامج، ثم يتم تأكيد البريد الإلكتروني عبر رابط التحقق المرسل إليك، وتخضع الطلبات للمراجعة والفرز (مع مقابلة سريعة للمعسكرات) قبل إرسال قرار القبول النهائي.</p>
        </details>
        <details class="faq-item">
            <summary>هل تمنح المنصة شهادات موثّقة وقابلة للتحقق؟</summary>
            <p>نعم، يحصل المشاركون المؤكّد حضورهم في الورش وخريجو المعسكرات على شهادات رقمية برمز تحقق فريد ورابط عام قابل للطباعة والإضافة المباشرة إلى ملف LinkedIn.</p>
        </details>
    </div>
</section>

<!-- Community Inquiries / Join Us -->
<section id="inquiries" class="inquiry-layout"><div class="inquiry-intro"><span class="section-index">معًا نبني الأثر</span><h2>خبرتك تصنع<br>بداية لغيرك.</h2><p>مساحة للمرشدين والمتطوعين والشركاء. أخبرنا بما يمكنك تقديمه، وسيتواصل فريق بنيان معك لمناقشة فرص التعاون.</p></div>
    <div class="inquiry-box">
        <h2 style="font-size: 1.8rem; font-weight: 800; text-align: center; margin-bottom: 0.5rem; color: var(--text-earth-dark);">
            انضم إلى مجتمع بنيان
        </h2>
        <p style="text-align: center; color: var(--muted-stone); margin-bottom: 2rem;">
            سواء كنت ترغب بالتطوع، الإرشاد التقني، أو رعاية إحدى المبادرات التدريبية، يسعدنا تواصلك.
        </p>

        @if(session('inquiry_success'))
            <div class="alert alert-success" style="margin-bottom: 1.5rem;">
                {{ session('inquiry_success') }}
            </div>
        @endif

        <form action="{{ route('public.inquiries.store') }}" method="POST">
            @csrf
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1.25rem;">
                <div class="form-group">
                    <label for="inquiry_type">نوع المشاركة *</label>
                    <select name="inquiry_type" id="inquiry_type" class="form-control" required>
                        <option value="volunteer" @selected(old('inquiry_type', 'volunteer') === 'volunteer')>متطوع في التنظيم / التنسيق</option>
                        <option value="mentor" @selected(old('inquiry_type', 'volunteer') === 'mentor')>مرشد تقني أو مدرب</option>
                        <option value="sponsor" @selected(old('inquiry_type', 'volunteer') === 'sponsor')>شريك راعٍ أو ممول للبرامج</option>
                    </select>
                </div>
                <div class="form-group">
                    <label for="full_name">الاسم الثلاثي *</label>
                    <input type="text" name="full_name" id="full_name" class="form-control" required maxlength="150" value="{{ old('full_name') }}">
                </div>
            </div>

            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1.25rem;">
                <div class="form-group">
                    <label for="email">البريد الإلكتروني *</label>
                    <input type="email" name="email" id="email" class="form-control" required maxlength="255" value="{{ old('email') }}">
                </div>
                <div class="form-group">
                    <label for="phone_or_telegram">رقم الهاتف أو معرّف تيليغرام *</label>
                    <input type="text" name="phone_or_telegram" id="phone_or_telegram" class="form-control" required maxlength="100" value="{{ old('phone_or_telegram') }}">
                </div>
            </div>

            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1.25rem;">
                <div class="form-group">
                    <label for="organization_name">اسم المنظمة أو جهة العمل (اختياري)</label>
                    <input type="text" name="organization_name" id="organization_name" class="form-control" maxlength="150" value="{{ old('organization_name') }}">
                </div>
                <div class="form-group">
                    <label for="role_or_specialty">المسمى الوظيفي أو التخصص (اختياري)</label>
                    <input type="text" name="role_or_specialty" id="role_or_specialty" class="form-control" maxlength="150" value="{{ old('role_or_specialty') }}">
                </div>
            </div>

            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1.25rem;">
                <div class="form-group">
                    <label for="weekly_availability_hours">ساعات التفرغ الأسبوعية المتوقعة (اختياري)</label>
                    <input type="number" name="weekly_availability_hours" id="weekly_availability_hours" class="form-control" min="1" max="60" value="{{ old('weekly_availability_hours') }}">
                </div>
                <div class="form-group">
                    <label for="portfolio_or_linkedin_url">رابط لينكد إن أو معرض الأعمال (اختياري)</label>
                    <input type="url" name="portfolio_or_linkedin_url" id="portfolio_or_linkedin_url" class="form-control" maxlength="500" value="{{ old('portfolio_or_linkedin_url') }}">
                </div>
            </div>

            <div class="form-group">
                <label for="message_or_proposal">الرسالة أو مقترح التعاون *</label>
                <textarea name="message_or_proposal" id="message_or_proposal" rows="4" class="form-control" required maxlength="2000">{{ old('message_or_proposal') }}</textarea>
            </div>

            <div style="text-align: center; margin-top: 1.5rem;">
                <button type="submit" class="btn-cta" style="font-size: 1.1rem; padding: 0.75rem 2.5rem;">
                    إرسال طلب الانضمام
                </button>
            </div>
        </form>
    </div>
</section>
@endsection
