@extends('layouts.admin')

@section('title', $run->cohort_title . ' — غرفة العمليات والمؤشرات')
@section('header_title', 'غرفة عمليات الدفعة: ' . $run->cohort_title)

@section('content')
<!-- Header Summary Bar -->
<div class="card" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1rem;">
    <div>
        <div style="display: flex; align-items: center; gap: 0.75rem;">
            <span style="font-size: 1.25rem; font-weight: 800; color: var(--text-earth-dark);">{{ $run->cohort_title }}</span>
            <span class="badge" style="background: var(--bg-sand-light); color: var(--accent-orange); font-size: 0.85rem;">{{ $run->run_code }}</span>
            @if($run->status === 'registration_open')
                <span class="badge" style="background: #E8F5E9; color: #2E7D32;">التسجيل مفتوح</span>
            @elseif($run->status === 'draft')
                <span class="badge" style="background: #FFF3E0; color: #E65100;">مسودة</span>
            @elseif($run->status === 'ongoing')
                <span class="badge" style="background: #E3F2FD; color: #1565C0;">قيد التنفيذ</span>
            @else
                <span class="badge" style="background: #ECEFF1; color: #455A64;">{{ $run->status }}</span>
            @endif
        </div>
        <div style="font-size: 0.85rem; color: var(--muted-stone); margin-top: 0.25rem;">
            البرنامج: <strong>{{ $run->program->title }}</strong> | المقاعد: <strong>{{ $run->capacity_limit ?? 'غير محدد' }}</strong>
        </div>
    </div>

    <div style="display: flex; gap: 0.75rem;">
        <a href="{{ route('public.runs.show', ['programSlug' => $run->program->slug, 'runCode' => $run->run_code]) }}" target="_blank" class="btn-secondary">
            👁️ معاينة الصفحة العامة
        </a>
        <a href="{{ route('admin.runs.applications.index', $run) }}" class="btn-cta">
            📋 غرفة الفرز والقبول ({{ $funnel['applications_count'] }} طلب) &larr;
        </a>
    </div>
</div>

<!-- Funnel Metrics -->
<h3 style="font-size: 1.15rem; font-weight: 800; margin-bottom: 0.75rem; color: var(--text-earth-dark);">
    🔻 قمع التحويل التشغيلي للدفعة (Admission & Conversion Funnel)
</h3>
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(130px, 1fr)); gap: 1rem; margin-bottom: 1.5rem;">
    <div class="card" style="margin-bottom: 0; text-align: center; border-top: 4px solid #1565C0;">
        <div style="font-size: 0.8rem; color: var(--muted-stone); font-weight: 700;">1. مشاهدات الصفحة</div>
        <div style="font-size: 1.8rem; font-weight: 900; color: var(--text-earth-dark); margin: 0.3rem 0;">{{ number_format($funnel['page_views_total']) }}</div>
        <div style="font-size: 0.75rem; color: var(--muted-stone);">انطباع أولي</div>
    </div>

    <div class="card" style="margin-bottom: 0; text-align: center; border-top: 4px solid #00838F;">
        <div style="font-size: 0.8rem; color: var(--muted-stone); font-weight: 700;">2. بدء التقديم</div>
        <div style="font-size: 1.8rem; font-weight: 900; color: #00838F; margin: 0.3rem 0;">{{ number_format($funnel['form_starts_total']) }}</div>
        <div style="font-size: 0.75rem; color: var(--muted-stone);">مسودات مفتوحة</div>
    </div>

    <div class="card" style="margin-bottom: 0; text-align: center; border-top: 4px solid var(--accent-orange);">
        <div style="font-size: 0.8rem; color: var(--muted-stone); font-weight: 700;">3. طلبات مكتملة</div>
        <div style="font-size: 1.8rem; font-weight: 900; color: var(--accent-orange); margin: 0.3rem 0;">{{ number_format($funnel['applications_count']) }}</div>
        <div style="font-size: 0.75rem; color: var(--muted-stone);">مؤكدة بالبريد</div>
    </div>

    <div class="card" style="margin-bottom: 0; text-align: center; border-top: 4px solid #2E7D32;">
        <div style="font-size: 0.8rem; color: var(--muted-stone); font-weight: 700;">4. المقبولون</div>
        <div style="font-size: 1.8rem; font-weight: 900; color: #2E7D32; margin: 0.3rem 0;">{{ number_format($funnel['accepted_count']) }}</div>
        <div style="font-size: 0.75rem; color: #2E7D32; font-weight: 700;">مقاعد محجوزة</div>
    </div>

    <div class="card" style="margin-bottom: 0; text-align: center; border-top: 4px solid #E65100;">
        <div style="font-size: 0.8rem; color: var(--muted-stone); font-weight: 700;">5. قائمة الانتظار</div>
        <div style="font-size: 1.8rem; font-weight: 900; color: #E65100; margin: 0.3rem 0;">{{ number_format($funnel['waitlisted_count']) }}</div>
        <div style="font-size: 0.75rem; color: var(--muted-stone);">احتياطي مؤهل</div>
    </div>

    <div class="card" style="margin-bottom: 0; text-align: center; border-top: 4px solid #C62828;">
        <div style="font-size: 0.8rem; color: var(--muted-stone); font-weight: 700;">6. الاعتذار</div>
        <div style="font-size: 1.8rem; font-weight: 900; color: #C62828; margin: 0.3rem 0;">{{ number_format($funnel['rejected_count']) }}</div>
        <div style="font-size: 0.75rem; color: var(--muted-stone);">غير مؤهلين</div>
    </div>

    <div class="card" style="margin-bottom: 0; text-align: center; border-top: 4px solid #6A1B9A;">
        <div style="font-size: 0.8rem; color: var(--muted-stone); font-weight: 700;">7. الحضور / تيليجرام</div>
        <div style="font-size: 1.8rem; font-weight: 900; color: #6A1B9A; margin: 0.3rem 0;">{{ number_format($funnel['confirmed_present_count']) }} / {{ number_format($funnel['joined_telegram_count']) }}</div>
        <div style="font-size: 0.75rem; color: var(--muted-stone);">حضور / انضمام</div>
    </div>
</div>

<div style="display: grid; grid-template-columns: 1fr 2fr; gap: 1.5rem; align-items: start;">
    <!-- Traffic Source Breakdown -->
    <div class="card">
        <h3 class="card-title">مصادر الحركة والإحالة (Traffic Sources)</h3>
        <div class="table-responsive">
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>المصدر (UTM Source)</th>
                        <th>عدد الطلبات</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($trafficSources as $ts)
                        <tr>
                            <td>
                                <strong>{{ $ts->traffic_source ?: 'زيارة مباشرة / غير محدد' }}</strong>
                            </td>
                            <td style="font-weight: 700; color: var(--accent-orange);">
                                {{ $ts->count }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="2" style="text-align: center; color: var(--muted-stone); padding: 1.5rem;">
                                لا توجد بيانات إحالة مسجلة بعد.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Form Builder & Versioning Engine -->
    <div class="card">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.25rem;">
            <div>
                <h3 class="card-title" style="margin-bottom: 0.25rem;">إدارة نماذج التسجيل ولقطات الإصدارات (Form Versions)</h3>
                <p style="font-size: 0.85rem; color: var(--muted-stone);">كل إصدار يُنشر هو لقطة تاريخية غير قابلة للتعديل أو الحذف، لحماية إجابات المتقدمين.</p>
            </div>
            @if($run->activeFormVersion)
                <span class="badge" style="background: #E8F5E9; color: #2E7D32; font-size: 0.85rem; padding: 0.4rem 0.8rem;">
                    الإصدار النشط: v{{ $run->activeFormVersion->version_number }}
                </span>
            @else
                <span class="badge" style="background: #FFEBEE; color: #C62828; font-size: 0.85rem; padding: 0.4rem 0.8rem;">
                    لا يوجد نموذج نشط
                </span>
            @endif
        </div>

        <!-- Clone Existing Form -->
        <div style="background: var(--bg-sand-light); border: 1px dashed var(--card-border); border-radius: 8px; padding: 1rem; margin-bottom: 1.5rem;">
            <h4 style="font-size: 0.95rem; font-weight: 800; margin-bottom: 0.5rem; color: var(--text-earth-dark);">
                نسخ حقول نموذج من دفعة سابقة (Clone Form Schema)
            </h4>
            <form action="{{ route('admin.runs.form-versions.clone', $run) }}" method="POST" style="display: flex; gap: 0.75rem;">
                @csrf
                <select name="source_run_id" class="form-control" required style="flex: 1;">
                    <option value="">— اختر الدفعة المصدر لنسخ نموذجها —</option>
                    @foreach($availableSourceRuns as $oRun)
                        <option value="{{ $oRun->id }}">
                            {{ $oRun->cohort_title }} ({{ $oRun->run_code }}) — الإصدار النشط: v{{ $oRun->activeFormVersion?->version_number ?? '1' }}
                        </option>
                    @endforeach
                </select>
                <button type="submit" class="btn-secondary" style="white-space: nowrap;">
                    📋 استنساخ النموذج ونشره كإصدار جديد
                </button>
            </form>
        </div>

        <!-- Active Form Details -->
        @if($run->activeFormVersion)
            <div style="margin-bottom: 1.5rem;">
                <h4 style="font-size: 0.95rem; font-weight: 800; margin-bottom: 0.75rem; color: var(--text-earth-dark);">
                    أسئلة الإصدار النشط حالياً (v{{ $run->activeFormVersion->version_number }})
                </h4>
                <div class="table-responsive">
                    <table class="admin-table">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>معرف الحقل (UID)</th>
                                <th>نص السؤال</th>
                                <th>النوع</th>
                                <th>إلزامي؟</th>
                                <th>الخيارات</th>
                            </tr>
                        </thead>
                        <tbody>
                            @php
                                $questions = $run->activeFormVersion->schema_snapshot_json['questions'] ?? [];
                            @endphp
                            @forelse($questions as $idx => $q)
                                <tr>
                                    <td>{{ $idx + 1 }}</td>
                                    <td><code>{{ $q['question_uid'] ?? '' }}</code></td>
                                    <td><strong>{{ $q['label_ar'] ?? '' }}</strong></td>
                                    <td><span class="badge" style="background: var(--bg-sand-light);">{{ $q['type'] ?? '' }}</span></td>
                                    <td>{{ !empty($q['required']) ? '✅ نعم' : '❌ لا' }}</td>
                                    <td style="font-size: 0.8rem; color: var(--muted-stone);">
                                        @if(!empty($q['options']))
                                            {{ implode('، ', $q['options']) }}
                                        @else
                                            —
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" style="text-align: center; color: var(--muted-stone);">لا توجد أسئلة معرفة في هذا الإصدار.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        <!-- Publish New Version Form -->
        <div style="border-top: 1px solid var(--card-border); padding-top: 1.25rem;">
            <h4 style="font-size: 1rem; font-weight: 800; margin-bottom: 0.5rem; color: var(--text-earth-dark);">
                نشر إصدار جديد للنموذج (Publish Immutable Snapshot)
            </h4>
            <p style="font-size: 0.85rem; color: var(--muted-stone); margin-bottom: 1rem;">
                أدخل مصفوفة الأسئلة بصيغة JSON. كل سؤال يتطلب <code>question_uid</code> (حروف إنجليزية صغيرة وأرقام وشرطة سفلية), <code>label_ar</code>, <code>type</code>, <code>required</code>.
            </p>

            <form action="{{ route('admin.runs.form-versions.store', $run) }}" method="POST">
                @csrf
                <div style="margin-bottom: 1rem;">
                    <textarea name="questions" class="form-control" rows="8" required style="font-family: monospace; font-size: 0.85rem; direction: ltr; text-align: left;">@if($run->activeFormVersion){{ json_encode($run->activeFormVersion->schema_snapshot_json['questions'] ?? [], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}@else[
  {
    "question_uid": "experience_years",
    "label_ar": "عدد سنوات الخبرة العملية في البرمجة",
    "type": "single_select",
    "required": true,
    "options": ["أقل من سنة", "من سنة إلى 3 سنوات", "أكثر من 3 سنوات"]
  },
  {
    "question_uid": "github_url",
    "label_ar": "رابط حسابك على GitHub أو معرض أعمالك",
    "type": "url",
    "required": false
  }
]@endif</textarea>
                </div>

                <div style="display: flex; justify-content: flex-end;">
                    <button type="submit" class="btn-cta">
                        🚀 نشر وتفعيل هذا الإصدار الآن
                    </button>
                </div>
            </form>
        </div>

        <!-- Historical Versions Log -->
        @if($formVersions->count() > 1)
            <div style="margin-top: 2rem; border-top: 1px solid var(--card-border); padding-top: 1rem;">
                <h5 style="font-size: 0.9rem; font-weight: 800; color: var(--muted-stone); margin-bottom: 0.5rem;">
                    سجل الإصدارات التاريخية المحفوظة ({{ $formVersions->count() }})
                </h5>
                <ul style="list-style: none; padding: 0; font-size: 0.85rem;">
                    @foreach($formVersions as $ver)
                        <li style="display: flex; justify-content: space-between; padding: 0.4rem 0; border-bottom: 1px dashed var(--card-border);">
                            <span>
                                <strong>الإصدار {{ $ver->version_number }}</strong>
                                ({{ count($ver->schema_snapshot_json['questions'] ?? []) }} سؤال)
                                @if($run->active_form_version_id === $ver->id)
                                    <span class="badge badge-active" style="margin-right: 0.5rem;">النشط حالياً</span>
                                @endif
                            </span>
                            <span style="color: var(--muted-stone);">
                                نُشر بتاريخ {{ $ver->created_at->format('Y-m-d H:i') }}
                            </span>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif
    </div>
</div>
@endsection
