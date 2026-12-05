@extends('layouts.public')

@section('title', 'التحقق من صحة الشهادة' . ($payload ? ' — ' . e($payload['verification_code']) : '') . ' | بنيان')

@push('styles')
<style>
    .cert-container {
        max-width: 780px;
        margin: 2rem auto 4rem;
    }
    .cert-card {
        background: var(--surface-2);
        border: 3px double var(--card-border);
        border-radius: 20px;
        padding: 3.5rem 3rem;
        box-shadow: 0 10px 40px -10px rgba(93, 64, 55, 0.15);
        position: relative;
        text-align: center;
    }
    .cert-badge-active {
        background-color: var(--success-bg);
        color: var(--success);
        border: 2px solid var(--success-border);
        padding: 0.6rem 1.5rem;
        border-radius: 30px;
        font-weight: 800;
        font-size: 1.1rem;
        display: inline-flex;
        align-items: center;
        gap: 0.5rem;
        margin-bottom: 2rem;
    }
    .cert-badge-revoked {
        background-color: var(--danger-bg);
        color: var(--danger);
        border: 2px solid var(--danger-border);
        padding: 0.6rem 1.5rem;
        border-radius: 30px;
        font-weight: 800;
        font-size: 1.1rem;
        display: inline-flex;
        align-items: center;
        gap: 0.5rem;
        margin-bottom: 2rem;
    }
    .cert-code {
        font-family: monospace;
        letter-spacing: 2px;
        font-size: 1.15rem;
        background: var(--bg-sand-light);
        padding: 0.4rem 1rem;
        border-radius: 6px;
        border: 1px dashed var(--card-border);
        display: inline-block;
        margin-bottom: 1.5rem;
        color: var(--text-earth-dark);
        font-weight: 700;
    }
    .cert-recipient {
        font-size: 2.2rem;
        font-weight: 900;
        color: var(--text-earth-dark);
        margin-bottom: 0.75rem;
    }
    .cert-details-grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 1.5rem;
        margin: 2.5rem 0;
        text-align: right;
        background: var(--bg-sand-light);
        padding: 1.5rem 2rem;
        border-radius: 12px;
        border: 1px solid var(--card-border);
    }
    .detail-item small {
        display: block;
        color: var(--muted-stone);
        font-size: 0.85rem;
        font-weight: 700;
        margin-bottom: 0.25rem;
    }
    .detail-item strong {
        font-size: 1.1rem;
        color: var(--text-earth-dark);
    }
    .cert-brand-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        border-bottom: 2px solid var(--card-border);
        padding-bottom: 1rem;
        margin-bottom: 1.75rem;
        text-align: right;
    }
    .cert-seal {
        border: 2px solid var(--accent-orange);
        color: var(--accent-orange);
        padding: 0.35rem 0.9rem;
        border-radius: 999px;
        font-size: 0.85rem;
        font-weight: 800;
    }
    .cert-actions {
        display: flex;
        justify-content: center;
        gap: 0.75rem;
        flex-wrap: wrap;
        margin-top: 1.75rem;
    }
    @media print {
        @page {
            size: A4 landscape;
            margin: 14mm;
        }
        body {
            background: #ffffff !important;
            color: #1f1916 !important;
        }
        .navbar,
        footer,
        #scrollToTopBtn,
        .cert-actions {
            display: none !important;
        }
        .public-main {
            padding: 0 !important;
            margin: 0 !important;
        }
        .cert-container {
            max-width: 100% !important;
            margin: 0 !important;
        }
        .cert-card {
            background: #ffffff !important;
            color: #1f1916 !important;
            border: 4px double #8c5a3c !important;
            box-shadow: none !important;
            padding: 2rem !important;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        .cert-recipient,
        .cert-code,
        .detail-item strong {
            color: #1f1916 !important;
        }
        .cert-details-grid {
            background: #faf7f2 !important;
            border-color: #d6c8b8 !important;
        }
    }
</style>
@endpush

@section('content')
<div class="cert-container">
    <div class="cert-card">
        @if($notFound)
            <div class="cert-badge-revoked" style="background-color: var(--warning-bg); color: var(--warning); border-color: var(--warning);">
                <span><x-icon name="search" /></span>
                <span>رمز الشهادة غير مسجل</span>
            </div>

            <div style="margin: 1.5rem 0;">
                <span class="cert-code" style="color: var(--danger);">{{ $searchedCode }}</span>
            </div>

            <h1 class="cert-recipient" style="font-size: 1.6rem; color: var(--danger);">لم يتم العثور على هذه الشهادة</h1>

            <p style="color: var(--text-earth); font-size: 1.05rem; max-width: 580px; margin: 1rem auto 2rem; line-height: 1.7;">
                لم نتمكن من العثور على أي شهادة مسجلة برمز التحقق المدخل. يرجى التأكد من كتابة الرمز بدقة كما يظهر على الوثيقة المعتمدة (مثال: <code>BUN-BC-XXXXXX</code> أو <code>BUN-WS-XXXXXX</code>).
            </p>

            <form action="{{ route('public.certificates.index') }}" method="GET" style="display: flex; gap: 0.5rem; justify-content: center; max-width: 440px; margin: 0 auto;">
                <input type="text" name="code" aria-label="رمز الشهادة" placeholder="أدخل رمز الشهادة..." required style="padding: 0.75rem 1rem; border-radius: 8px; border: 1px solid var(--card-border); font-size: 0.95rem; width: 100%; text-align: center; font-family: monospace;">
                <button type="submit" class="btn-cta" style="padding: 0.75rem 1.5rem; white-space: nowrap; font-size: 0.95rem;">إعادة الفحص</button>
            </form>

            <div style="margin-top: 2.5rem; border-top: 1px solid var(--card-border); padding-top: 1.5rem;">
                <a href="{{ route('public.home') }}" style="color: var(--muted-stone); font-size: 0.9rem;">&larr; العودة للصفحة الرئيسية</a>
            </div>
        @elseif($payload === null)
            <div style="font-size: 3rem; margin-bottom: 1rem;"><x-icon name="award" /></div>
            <h1 class="cert-recipient" style="font-size: 1.8rem;">التحقق من صحة وموثوقية الشهادات</h1>
            <p style="color: var(--muted-stone); font-size: 1.05rem; max-width: 580px; margin: 0.75rem auto 2rem; line-height: 1.7;">
                تتيح منصة بنيان التحقق الفوري من صحة وموثوقية كافة الشهادات الصادرة لخريجي المعسكرات البرمجية والمشاركين في ورش العمل التطبيقية.
            </p>

            <form action="{{ route('public.certificates.index') }}" method="GET" style="display: flex; gap: 0.5rem; justify-content: center; max-width: 460px; margin: 0 auto;">
                <input type="text" name="code" aria-label="رمز الشهادة" placeholder="أدخل رمز الشهادة (مثال: BUN-BC-...)" required style="padding: 0.75rem 1rem; border-radius: 8px; border: 1px solid var(--card-border); font-size: 1rem; width: 100%; text-align: center; font-family: monospace;">
                <button type="submit" class="btn-cta" style="padding: 0.75rem 1.5rem; white-space: nowrap; font-size: 1rem;">فحص الشهادة</button>
            </form>

            <div style="margin-top: 3rem; border-top: 1px solid var(--card-border); padding-top: 1.5rem;">
                <p style="font-size: 0.85rem; color: var(--muted-stone);">
                    جميع الشهادات الصادرة عن منصة بنيان تحمل رمزاً فريداً ومسجلة في سجل رقمي غير قابل للتلاعب.
                </p>
            </div>
        @else
            <div class="cert-brand-header">
                <div>
                    <strong style="font-size: 1.25rem; display: block;">منصة بنيان</strong>
                    <span style="font-size: 0.82rem; color: var(--muted-stone);">وثيقة تحقق رقمية معتمدة</span>
                </div>
                <span class="cert-seal">بُنيان · إنجاز موثّق</span>
            </div>

            @if($payload['status'] === 'active')
                <div class="cert-badge-active">
                    <span><x-icon name="check" /></span>
                    <span>شهادة موثقة وفعّالة في سجلات بنيان</span>
                </div>
            @else
                <div class="cert-badge-revoked">
                    <span><x-icon name="alert" /></span>
                    <span>شهادة مسحوبة / ملغاة رسميًا</span>
                </div>
            @endif

        <div>
            <span class="cert-code">{{ $payload['verification_code'] }}</span>
        </div>

        <p style="color: var(--muted-stone); font-size: 1.05rem; margin-bottom: 0.5rem;">{{ $payload['status'] === 'active' ? 'تشهد منصة بنيان للتعليم البرمجي والتقني بأن' : 'سجل شهادة سابقة باسم' }}</p>
        <h1 class="cert-recipient">{{ $payload['recipient_name_on_certificate'] }}</h1>

        <p style="color: var(--text-earth); font-size: 1.15rem; max-width: 600px; margin: 0 auto; line-height: 1.7;">
            @if($payload['status'] !== 'active')
                هذه الشهادة ملغاة ولا تُعد إثباتًا معتمدًا للحضور أو إتمام البرنامج.
            @elseif($payload['certificate_type'] === 'bootcamp_completion')
                قد أتم/ت بنجاح متطلبات <strong>المعسكر التدريبي المكثف</strong> وتطوير المشروع النهائي العملي
            @else
                قد حضر/ت وتفاعل/ت بفعالية في <strong>ورشة العمل التطبيقية</strong> المعتمدة
            @endif
        </p>

        <!-- Details Grid -->
        <div class="cert-details-grid">
            <div class="detail-item">
                <small>اسم البرنامج التدريبي</small>
                <strong>{{ $payload['program_title'] }}</strong>
            </div>

            <div class="detail-item">
                <small>الدفعة / الكوهورت</small>
                <strong>{{ $payload['cohort_title'] }}</strong>
            </div>

            <div class="detail-item">
                <small>تاريخ الإصدار والاعتماد</small>
                <strong>{{ \Illuminate\Support\Carbon::parse($payload['issued_at'])->format('Y-m-d') }}</strong>
            </div>

            <div class="detail-item">
                <small>نوع الإنجاز</small>
                <strong>
                    {{ $payload['certificate_type'] === 'bootcamp_completion' ? 'تخرج وإتمام معسكر' : 'حضور ورشة عمل' }}
                </strong>
            </div>

            @if($payload['status'] === 'revoked' && !empty($payload['revoked_at']))
                <div class="detail-item" style="grid-column: 1 / -1; border-top: 1px dashed var(--danger-border); padding-top: 0.75rem;">
                    <small style="color: var(--danger);">تاريخ سحب الشهادة</small>
                    <strong style="color: var(--danger);">{{ \Illuminate\Support\Carbon::parse($payload['revoked_at'])->format('Y-m-d') }}</strong>
                </div>
            @endif
        </div>

        @if(!empty($payload['final_project_github_url']))
            <div style="margin-top: 1.5rem; text-align: center;">
                <a href="{{ $payload['final_project_github_url'] }}" target="_blank" rel="noopener noreferrer" class="btn-secondary" style="font-size: 1rem;">
                    <x-icon name="code" /> استعراض المشروع النهائي على GitHub &rarr;
                </a>
            </div>
        @endif

        @if($payload['status'] === 'active')
            @php
                $issuedCarbon = \Illuminate\Support\Carbon::parse($payload['issued_at']);
                $certTypeTitle = $payload['certificate_type'] === 'bootcamp_completion' ? 'شهادة إتمام معسكر' : 'شهادة حضور ورشة عمل';
                $certTitleForLinkedIn = trim($certTypeTitle . ': ' . ($payload['program_title'] ?: $payload['cohort_title']));
                $verifyPageUrl = route('public.certificates.verify', ['verificationCode' => $payload['verification_code']]);
                $linkedInAddUrl = 'https://www.linkedin.com/profile/add?' . http_build_query([
                    'startTask' => 'CERTIFICATION_NAME',
                    'name' => $certTitleForLinkedIn,
                    'organizationName' => 'منصة بنيان',
                    'issueYear' => $issuedCarbon->year,
                    'issueMonth' => $issuedCarbon->month,
                    'certUrl' => $verifyPageUrl,
                    'certId' => $payload['verification_code'],
                ]);
            @endphp
            <div class="cert-actions">
                <button type="button" onclick="window.print()" class="btn-cta" style="border: none; cursor: pointer;">
                    <x-icon name="file" /> طباعة / حفظ كـ PDF
                </button>
                <a href="{{ $linkedInAddUrl }}" target="_blank" rel="noopener noreferrer" class="btn-secondary">
                    <x-icon name="award" /> أضفها إلى LinkedIn
                </a>
            </div>
        @endif

        <div style="margin-top: 2.5rem; border-top: 1px solid var(--card-border); padding-top: 1.5rem;">
            <p style="font-size: 0.85rem; color: var(--muted-stone);">
                {{ $payload['status'] === 'active' ? 'هذه الشهادة سارية ومسجلة في سجل بنيان الرقمي.' : 'هذا سجل تحقق لشهادة ملغاة. ظهور بياناتها هنا لا يعني اعتمادها أو سريانها.' }}
            </p>
        </div>
        @endif
    </div>
</div>
@endsection
