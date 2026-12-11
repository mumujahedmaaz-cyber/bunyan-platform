@extends('layouts.admin')

@section('title', $run->cohort_title . ' — غرفة العمليات والمؤشرات')
@section('header_title', 'غرفة عمليات الدفعة: ' . $run->cohort_title)

@section('page_description', 'تابع رحلة القبول، وراجع نموذج التسجيل وإصداراته من سياق الدفعة نفسها.')
@section('content')
<!-- Header Summary Bar -->
<div class="card" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1rem;">
    <div>
        <div class="cohort-heading" style="display: flex; align-items: center; gap: 0.75rem;">
            <span style="font-size: 1.25rem; font-weight: 800; color: var(--text-earth-dark);">{{ $run->cohort_title }}</span>
            <span class="badge" style="background: var(--bg-sand-light); color: var(--accent-orange); font-size: 0.85rem;">{{ $run->run_code }}</span>
            @if($run->status === 'registration_open')
                <span class="badge" style="background: var(--success-bg); color: var(--success);">التسجيل مفتوح</span>
            @elseif($run->status === 'draft')
                <span class="badge" style="background: var(--warning-bg); color: var(--warning);">مسودة</span>
            @elseif($run->status === 'ongoing')
                <span class="badge" style="background: var(--surface-3); color: var(--sand);">قيد التنفيذ</span>
            @else
                <span class="badge" style="background: var(--surface-3); color: var(--secondary-text);">{{ $run->status }}</span>
            @endif
        </div>
        <div style="font-size: 0.85rem; color: var(--muted-stone); margin-top: 0.25rem;">
            البرنامج: <strong>{{ $run->program->title }}</strong> | المقاعد: <strong>{{ $run->capacity_limit ?? 'غير محدد' }}</strong>
        </div>
    </div>

    <div class="cohort-actions" style="display: flex; gap: 0.75rem; flex-wrap: wrap;">
        <a href="{{ route('public.runs.show', ['programSlug' => $run->program->slug, 'runCode' => $run->run_code]) }}" target="_blank" class="btn-secondary">
            <x-icon name="search" /> معاينة الصفحة العامة
        </a>
        <a href="{{ route('admin.runs.applications.index', $run) }}" class="btn-cta">
            <x-icon name="book" /> غرفة الفرز والقبول ({{ $funnel['applications_count'] }} طلب) &larr;
        </a>
        <form action="{{ route('admin.runs.destroy', $run) }}" method="POST" onsubmit="return confirm('هل أنت متأكد من حذف هذه الدفعة وكافة توابعها؟ لا يمكن التراجع عن هذا الإجراء.');">
            @csrf
            @method('DELETE')
            <button type="submit" class="btn-danger">حذف الدفعة</button>
        </form>
    </div>
</div>

<nav class="section-nav" aria-label="أدوات الدفعة"><a href="#admissions-funnel">مؤشرات القبول</a><a href="#registration-builder">نموذج التسجيل</a>@if($run->program->type === 'bootcamp') @can('view-bootcamp')<a href="{{ route('admin.bootcamp.workspace', $run) }}">مساحة المعسكر <x-icon name="arrow" /></a>@endcan @endif</nav>
<!-- Funnel Metrics -->
<details class="card" @if($errors->hasAny(['cohort_title', 'registration_starts_at', 'registration_ends_at', 'starts_at', 'ends_at', 'capacity_limit', 'instructor_or_lead_name', 'live_meeting_url', 'recorded_video_url'])) open @endif>
    <summary>تعديل بيانات الدفعة ومواعيد التسجيل</summary>
    <form action="{{ route('admin.runs.update', $run) }}" method="POST" class="grid gap-4 mt-4 md:grid-cols-2">
        @csrf
        @method('PATCH')
        <p class="md:col-span-2">التوقيت المستخدم: <bdi>{{ config('app.timezone') }}</bdi>. حالة فتح التسجيل تُدار من أداة تغيير الحالة الحالية.</p>
        <div><label for="edit-cohort-title">اسم الدفعة</label><input id="edit-cohort-title" name="cohort_title" value="{{ old('cohort_title', $run->cohort_title) }}" required maxlength="200" class="form-control"></div>
        <div><label for="show-participant_requirements">لمن البرنامج وما متطلبات المشاركة؟</label><textarea id="show-participant_requirements" name="participant_requirements" maxlength="1500" class="form-control">{{ old('participant_requirements', $run->participant_requirements) }}</textarea></div>
        <div><label for="show-time_commitment">الوقت المطلوب من المشارك</label><textarea id="show-time_commitment" name="time_commitment" maxlength="500" class="form-control">{{ old('time_commitment', $run->time_commitment) }}</textarea></div>
        <div><label for="edit-lead">المدرب أو المسؤول</label><input id="edit-lead" name="instructor_or_lead_name" value="{{ old('instructor_or_lead_name', $run->instructor_or_lead_name) }}" maxlength="150" class="form-control"></div>
        @foreach(['registration_starts_at' => 'فتح التسجيل', 'registration_ends_at' => 'إغلاق التسجيل', 'starts_at' => 'بداية الدفعة', 'ends_at' => 'نهاية الدفعة'] as $field => $label)
            <div><label for="edit-{{ $field }}">{{ $label }}</label><input id="edit-{{ $field }}" type="datetime-local" name="{{ $field }}" value="{{ old($field, $run->$field?->format('Y-m-d\TH:i')) }}" class="form-control" dir="ltr"></div>
        @endforeach
        <div><label for="edit-capacity">عدد المقاعد</label><input id="edit-capacity" name="capacity_limit" type="number" min="1" value="{{ old('capacity_limit', $run->capacity_limit) }}" class="form-control"></div>
        @foreach(['live_meeting_url' => 'رابط اللقاء المباشر', 'recorded_video_url' => 'رابط التسجيل المرئي'] as $field => $label)
            <div><label for="edit-{{ $field }}">{{ $label }}</label><input id="edit-{{ $field }}" type="url" name="{{ $field }}" value="{{ old($field, $run->$field) }}" maxlength="500" class="form-control" dir="ltr"></div>
        @endforeach
        <div class="md:col-span-2"><button class="btn-cta" type="submit">حفظ بيانات الدفعة</button></div>
    </form>
</details>
<h3 style="font-size: 1.15rem; font-weight: 800; margin-bottom: 0.75rem; color: var(--text-earth-dark);">
    <x-icon name="chart" /> رحلة القبول في هذه الدفعة
</h3>
<div id="admissions-funnel" class="operations-metrics" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(130px, 1fr)); gap: 1rem; margin-bottom: 1.5rem;">
    <div class="card" style="margin-bottom: 0; text-align: center; border-top: 4px solid var(--sand);">
        <div style="font-size: 0.8rem; color: var(--muted-stone); font-weight: 700;">1. مشاهدات الصفحة</div>
        <div style="font-size: 1.8rem; font-weight: 900; color: var(--text-earth-dark); margin: 0.3rem 0;">{{ number_format($funnel['page_views_total']) }}</div>
        <div style="font-size: 0.75rem; color: var(--muted-stone);">انطباع أولي</div>
    </div>

    <div class="card" style="margin-bottom: 0; text-align: center; border-top: 4px solid var(--sand);">
        <div style="font-size: 0.8rem; color: var(--muted-stone); font-weight: 700;">2. بدء التقديم</div>
        <div style="font-size: 1.8rem; font-weight: 900; color: var(--sand); margin: 0.3rem 0;">{{ number_format($funnel['form_starts_total']) }}</div>
        <div style="font-size: 0.75rem; color: var(--muted-stone);">مسودات مفتوحة</div>
    </div>

    <div class="card" style="margin-bottom: 0; text-align: center; border-top: 4px solid var(--accent-orange);">
        <div style="font-size: 0.8rem; color: var(--muted-stone); font-weight: 700;">3. طلبات مكتملة</div>
        <div style="font-size: 1.8rem; font-weight: 900; color: var(--accent-orange); margin: 0.3rem 0;">{{ number_format($funnel['applications_count']) }}</div>
        <div style="font-size: 0.75rem; color: var(--muted-stone);">مؤكدة بالبريد</div>
    </div>

    <div class="card" style="margin-bottom: 0; text-align: center; border-top: 4px solid var(--success);">
        <div style="font-size: 0.8rem; color: var(--muted-stone); font-weight: 700;">4. المقبولون</div>
        <div style="font-size: 1.8rem; font-weight: 900; color: var(--success); margin: 0.3rem 0;">{{ number_format($funnel['accepted_count']) }}</div>
        <div style="font-size: 0.75rem; color: var(--success); font-weight: 700;">مقاعد محجوزة</div>
    </div>

    <div class="card" style="margin-bottom: 0; text-align: center; border-top: 4px solid var(--warning);">
        <div style="font-size: 0.8rem; color: var(--muted-stone); font-weight: 700;">5. قائمة الانتظار</div>
        <div style="font-size: 1.8rem; font-weight: 900; color: var(--warning); margin: 0.3rem 0;">{{ number_format($funnel['waitlisted_count']) }}</div>
        <div style="font-size: 0.75rem; color: var(--muted-stone);">احتياطي مؤهل</div>
    </div>

    <div class="card" style="margin-bottom: 0; text-align: center; border-top: 4px solid var(--danger);">
        <div style="font-size: 0.8rem; color: var(--muted-stone); font-weight: 700;">6. الاعتذار</div>
        <div style="font-size: 1.8rem; font-weight: 900; color: var(--danger); margin: 0.3rem 0;">{{ number_format($funnel['rejected_count']) }}</div>
        <div style="font-size: 0.75rem; color: var(--muted-stone);">غير مؤهلين</div>
    </div>

    <div class="card" style="margin-bottom: 0; text-align: center; border-top: 4px solid var(--sand);">
        <div style="font-size: 0.8rem; color: var(--muted-stone); font-weight: 700;">7. الحضور / تيليجرام</div>
        <div style="font-size: 1.8rem; font-weight: 900; color: var(--sand); margin: 0.3rem 0;">{{ number_format($funnel['confirmed_present_count']) }} / {{ number_format($funnel['joined_telegram_count']) }}</div>
        <div style="font-size: 0.75rem; color: var(--muted-stone);">حضور / انضمام</div>
    </div>
</div>

<div style="display: grid; grid-template-columns: 1fr 2fr; gap: 1.5rem; align-items: start;">
    <!-- Traffic Source Breakdown -->
    <div class="card">
        <h3 class="card-title">مصادر الوصول إلى الدفعة</h3>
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
    <div class="card" id="registration-builder">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.25rem;">
            <div>
                <h3 class="card-title" style="margin-bottom: 0.25rem;">نموذج التسجيل وإصداراته</h3>
                <p style="font-size: 0.85rem; color: var(--muted-stone);">كل إصدار يُنشر هو لقطة تاريخية غير قابلة للتعديل أو الحذف، لحماية إجابات المتقدمين.</p>
            </div>
            @if($run->activeFormVersion)
                <span class="badge" style="background: var(--success-bg); color: var(--success); font-size: 0.85rem; padding: 0.4rem 0.8rem;">
                    الإصدار النشط: v{{ $run->activeFormVersion->version_number }}
                </span>
            @else
                <span class="badge" style="background: var(--danger-bg); color: var(--danger); font-size: 0.85rem; padding: 0.4rem 0.8rem;">
                    لا يوجد نموذج نشط
                </span>
            @endif
        </div>

        <!-- Clone Existing Form -->
        <div style="background: var(--bg-sand-light); border: 1px dashed var(--card-border); border-radius: 8px; padding: 1rem; margin-bottom: 1.5rem;">
            <h4 style="font-size: 0.95rem; font-weight: 800; margin-bottom: 0.5rem; color: var(--text-earth-dark);">
                نسخ نموذج من دفعة سابقة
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
                    <x-icon name="book" /> استنساخ النموذج ونشره كإصدار جديد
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
                                    <td>{{ !empty($q['required']) ? ' نعم' : ' لا' }}</td>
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
                تحرير الأسئلة ونشر إصدار جديد
            </h4>
            <p style="font-size: 0.85rem; color: var(--muted-stone); margin-bottom: 1rem;">
                حرّر الأسئلة وأنواع الإجابات ثم انشر الإصدار الجديد. تبقى إجابات المتقدمين السابقين مرتبطة بإصداراتها الأصلية.
            </p>

            <form action="{{ route('admin.runs.form-versions.store', $run) }}" method="POST">
                @csrf
                <div style="margin-bottom: 1rem;">
                    <textarea data-schema-editor name="questions" class="form-control" rows="8" required style="font-family: monospace; font-size: 0.85rem; direction: ltr; text-align: left;">@if($run->activeFormVersion){{ json_encode($run->activeFormVersion->schema_snapshot_json['questions'] ?? [], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}@else[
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
                        <x-icon name="layers" /> نشر وتفعيل هذا الإصدار الآن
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
