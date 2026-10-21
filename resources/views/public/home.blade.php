@extends('layouts.public')

@section('title', 'بنيان — تمكين وبناء الكفاءات التقنية الرائدة')

@push('styles')
<style>
    .hero {
        background: linear-gradient(135deg, rgba(255, 255, 255, 0.9) 0%, rgba(244, 234, 213, 0.8) 100%);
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
        background: #FFFFFF;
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
        background: #FFFFFF;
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
        background-color: #EDE7F6;
        color: #5E35B1;
    }
    .badge-workshop {
        background-color: #E0F2F1;
        color: #00796B;
    }
    .badge-status {
        font-size: 0.75rem;
        font-weight: 700;
        padding: 0.2rem 0.5rem;
        border-radius: 4px;
        background: #FFF3E0;
        color: #E65100;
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
        background: #FFFFFF;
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
        background: #FFFFFF;
        border: 1px solid var(--card-border);
        border-radius: 12px;
        padding: 1.5rem;
        box-shadow: var(--shadow-subtle);
    }
    .review-stars {
        color: #F57F17;
        font-size: 1.1rem;
        margin-bottom: 0.5rem;
    }
    .inquiry-box {
        background: #FFFFFF;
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
        font-family: 'Tajawal', sans-serif;
        font-size: 1rem;
        color: var(--text-earth);
        background-color: var(--bg-sand-light);
        transition: border-color 0.2s;
    }
    .form-control:focus {
        outline: none;
        border-color: var(--accent-orange);
        background-color: #FFFFFF;
    }
</style>
@endpush

@section('content')
<!-- Hero Section -->
<section class="hero">
    <h1>ابنِ مستقبلك التقني مع نخبة الخبراء</h1>
    <p>معسكرات تدريبية متقدمة، ورش عمل تطبيقية ومكثفة، وبيئة تعليمية عملية تؤهلك مباشرة لسوق العمل البرمجي مع شهادات موثقة رقمياً.</p>
    <div style="display: flex; justify-content: center; gap: 1rem; flex-wrap: wrap;">
        <a href="#programs" class="btn-cta" style="font-size: 1.1rem; padding: 0.75rem 2rem;">
            استكشف المعسكرات المتاحة
        </a>
        <a href="#archive" class="btn-secondary" style="font-size: 1.1rem;">
            أرشيف الورش المسجلة
        </a>
    </div>
</section>

<!-- Metrics Section -->
<section id="metrics">
    <h2 class="section-title">أثر بنيان بالأرقام</h2>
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

<!-- Active Programs Catalog -->
<section id="programs">
    <h2 class="section-title">البرامج والمعسكرات التدريبية</h2>
    <p class="section-subtitle">برامج صُممت وفق أعلى المعايير الهندسية والبرمجية الحديثة</p>
    <div class="programs-grid">
        @forelse($catalogPrograms as $program)
            <div class="program-card">
                <div class="program-header">
                    <span class="badge-type {{ $program->type === 'bootcamp' ? 'badge-bootcamp' : 'badge-workshop' }}">
                        {{ $program->type === 'bootcamp' ? 'معسكر تدريبي مكثف' : 'ورشة عمل تطبيقية' }}
                    </span>
                    <span class="badge-status">{{ $program->runs->count() }} دفعات متاحة</span>
                </div>
                <div class="program-body">
                    <h3>{{ $program->title }}</h3>
                    <p>{{ $program->short_description }}</p>

                    <div class="run-list">
                        @foreach($program->runs as $run)
                            <div class="run-item">
                                <div>
                                    <strong style="color: var(--text-earth-dark); display: block;">{{ $run->cohort_title }}</strong>
                                    <small style="color: var(--muted-stone);">
                                        {{ $run->status === 'registration_open' ? '🟢 التسجيل مفتوح' : '🔵 جارية حالياً' }}
                                    </small>
                                </div>
                                <a href="{{ route('public.runs.show', ['programSlug' => $program->slug, 'runCode' => $run->run_code]) }}" class="btn-cta" style="padding: 0.4rem 0.9rem; font-size: 0.85rem;">
                                    تفاصيل والتسجيل
                                </a>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        @empty
            <div style="grid-column: 1 / -1; text-align: center; color: var(--muted-stone); padding: 3rem;">
                لا توجد برامج متاحة للتسجيل حالياً، تابعنا للمزيد من الإعلانات قريباً.
            </div>
        @endforelse
    </div>
</section>

<!-- Recorded Workshops Archive -->
<section id="archive">
    <h2 class="section-title">أرشيف الورش المسجلة</h2>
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
                    📺 مشاهدة التسجيل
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
                    <span style="font-size: 0.75rem; background: #E8F5E9; color: #2E7D32; padding: 0.2rem 0.5rem; border-radius: 4px; font-weight: 700;">
                        موثق ✓
                    </span>
                </div>
            </div>
        @endforeach
    </div>
</section>
@endif

<!-- Community Inquiries / Join Us -->
<section id="inquiries">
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
                        <option value="volunteer">متطوع في التنظيم / التنسيق</option>
                        <option value="mentor">مرشد تقني أو مدرب</option>
                        <option value="sponsor">شريك راعٍ أو ممول للبرامج</option>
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
