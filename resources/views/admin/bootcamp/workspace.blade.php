@extends('layouts.admin')

@section('title', 'مساحة عمليات المعسكر — ' . $run->cohort_title)
@section('header_title', 'مساحة عمليات المعسكر: ' . $run->cohort_title)

@section('page_description', 'انتقل بين مراجعة التسليمات، متابعة الطلاب، وبناء المنهاج دون فقدان سياق الدفعة.')
@section('content')
<nav class="section-nav" aria-label="أقسام المعسكر"><a href="#submissions">التسليمات</a><a href="#learners">الطلاب والتأهيل</a><a href="#curriculum">المنهاج والجلسات</a><a href="#community">الصدارة والرفقاء</a></nav>
<!-- Header & Run Info Bar -->
<div class="card" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1rem; margin-bottom: 1.5rem;">
    <div>
        <div style="display: flex; align-items: center; gap: 0.75rem;">
            <a href="{{ route('admin.runs.show', $run) }}" style="color: var(--muted-stone); font-size: 0.9rem;">
                &larr; العودة لتفاصيل الدفعة
            </a>
            <span style="color: var(--card-border);">|</span>
            <span style="font-size: 1.2rem; font-weight: 800; color: var(--text-earth-dark);">{{ $run->cohort_title }}</span>
            <span class="badge" style="background: var(--bg-sand-light); color: var(--accent-orange);">{{ $run->run_code }}</span>
        </div>
        <div style="font-size: 0.85rem; color: var(--muted-stone); margin-top: 0.25rem;">
            البرنامج: <strong>{{ $run->program->title }}</strong> | النطاق الزمني: <strong>{{ $run->timezone_name }}</strong> | ساعة حسم اليوم: <strong>{{ $run->study_day_cutoff_hour }}:00</strong>
        </div>
    </div>
</div>

@if (session('status'))
    <div class="card" style="background: var(--success-bg); border-color: var(--success-border); color: var(--success); font-weight: 700; margin-bottom: 1.5rem;">
        ✓ {{ session('status') }}
    </div>
@endif

<!-- Pending Submissions Queue -->
<div id="submissions" class="card" style="margin-bottom: 2rem;">
    <h3 style="font-size: 1.15rem; color: var(--text-earth-dark); margin-bottom: 1rem; display: flex; align-items: center; justify-content: space-between;">
        <span><x-icon name="layers" /> طابور مراجعة مهام ومشاريع الطلاب ({{ $pendingSubmissions->count() }})</span>
    </h3>
    @if ($pendingSubmissions->isEmpty())
        <div style="text-align: center; color: var(--muted-stone); padding: 1.5rem;">لا توجد تسليمات بانتظار المراجعة.</div>
    @else
        <div class="table-responsive">
            <table class="admin-table mobile-record-table" role="table" aria-label="تسليمات الطلاب" style="width: 100%; border-collapse: collapse; font-size: 0.85rem;">
                <thead role="rowgroup">
                    <tr role="row" style="border-bottom: 2px solid var(--card-border); color: var(--muted-stone); text-align: right;">
                        <th role="columnheader" scope="col" style="padding: 0.5rem;">الطالب</th>
                        <th role="columnheader" scope="col" style="padding: 0.5rem;">المهمة</th>
                        <th role="columnheader" scope="col" style="padding: 0.5rem; text-align: center;">الإصدار</th>
                        <th role="columnheader" scope="col" style="padding: 0.5rem;">رابط المستودع</th>
                        <th role="columnheader" scope="col" style="padding: 0.5rem;">توضيح الطالب</th>
                        <th role="columnheader" scope="col" style="padding: 0.5rem;">إجراء المراجعة</th>
                    </tr>
                </thead>
                <tbody role="rowgroup">
                    @foreach ($pendingSubmissions as $sub)
                        <tr role="row" style="border-bottom: 1px solid var(--card-border);">
                            <td role="cell" style="padding: 0.5rem; font-weight: 700;"><span class="mobile-cell-label" aria-hidden="true">الطالب</span>{{ $sub->enrollment?->application?->student?->full_name }}</td>
                            <td role="cell" style="padding: 0.5rem;"><span class="mobile-cell-label" aria-hidden="true">المهمة</span>
                                <strong>{{ $sub->task?->title }}</strong>
                                @if ($sub->task?->is_mandatory_stage_project)
                                    <span class="badge" style="background: var(--danger-bg); color: var(--danger);">مشروع تصفية</span>
                                @endif
                            </td>
                            <td role="cell" style="padding: 0.5rem; text-align: center;"><span class="mobile-cell-label" aria-hidden="true">الإصدار</span>v{{ $sub->version_number }}</td>
                            <td role="cell" style="padding: 0.5rem;"><span class="mobile-cell-label" aria-hidden="true">رابط المستودع</span><a href="{{ $sub->github_repo_url }}" target="_blank" style="color: var(--sand);">GitHub &nearr;</a></td>
                            <td role="cell" style="padding: 0.5rem; max-width: 250px;"><span class="mobile-cell-label" aria-hidden="true">توضيح الطالب</span>{{ Str::limit($sub->explanation_text ?? 'تسجيل صوتي', 60) }}</td>
                            <td role="cell" style="padding: 0.5rem;"><span class="mobile-cell-label" aria-hidden="true">إجراء المراجعة</span>
                                <form action="{{ route('admin.bootcamp.submissions.review', $sub) }}" method="POST" style="display: flex; flex-wrap: wrap; gap: 0.25rem; align-items: center;">
                                    @csrf
                                    <input type="text" name="feedback_text" aria-label="ملاحظات المراجعة" placeholder="ملاحظات المراجعة..." style="font-size: 0.75rem; padding: 0.25rem; width: 140px;">
                                    <button type="submit" name="decision_status" value="approved" class="btn-secondary" style="font-size: 0.75rem; padding: 0.25rem 0.5rem; background: var(--success); color: var(--sand);">اعتماد</button>
                                    <button type="submit" name="decision_status" value="approved_distinction" class="btn-secondary" style="font-size: 0.75rem; padding: 0.25rem 0.5rem; background: var(--sand); color: var(--sand);">امتياز</button>
                                    <button type="submit" name="decision_status" value="changes_requested" class="btn-secondary" style="font-size: 0.75rem; padding: 0.25rem 0.5rem; background: var(--danger); color: var(--sand);">طلب تعديل</button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>

<!-- Enrollments & Progression Table -->
<div id="learners" class="card" style="margin-bottom: 2rem;">
    <h3 style="font-size: 1.15rem; color: var(--text-earth-dark); margin-bottom: 1rem;">
        <x-icon name="users" /> طلاب المعسكر وحالة التأهيل الأكاديمي ({{ $enrollments->count() }})
    </h3>
    <div class="table-responsive">
        <table class="admin-table" style="width: 100%; border-collapse: collapse; font-size: 0.85rem;">
            <thead>
                <tr style="border-bottom: 2px solid var(--card-border); color: var(--muted-stone); text-align: right;">
                    <th style="padding: 0.5rem;">الطالب</th>
                    <th style="padding: 0.5rem;">المرحلة الحالية</th>
                    <th style="padding: 0.5rem; text-align: center;">النقاط</th>
                    <th style="padding: 0.5rem; text-align: center;">التتابع</th>
                    <th style="padding: 0.5rem; text-align: center;">الدروع</th>
                    <th style="padding: 0.5rem; text-align: center;">الحالة الأكاديمية</th>
                    <th style="padding: 0.5rem; text-align: center;">أهلية التأهل</th>
                    <th style="padding: 0.5rem;">القرارات والعمليات</th>
                </tr>
            </thead>
            <tbody>
                @forelse($enrollments as $enr)
                    @php $eligibility = $enrollmentEligibilities[$enr->id] ?? null; @endphp
                    <tr style="border-bottom: 1px solid var(--card-border);">
                        <td style="padding: 0.5rem;">
                            <strong>{{ $enr->application?->student?->full_name }}</strong>
                            <div style="font-size: 0.75rem; color: var(--muted-stone);">{{ $enr->application?->student?->email }}</div>
                        </td>
                        <td style="padding: 0.5rem;">
                            المرحلة {{ $enr->currentStage?->stage_number }}: {{ $enr->currentStage?->title }}
                        </td>
                        <td style="padding: 0.5rem; text-align: center; font-weight: 800;">{{ $enr->cached_total_points }}</td>
                        <td style="padding: 0.5rem; text-align: center;"><x-icon name="layers" /> {{ $enr->current_streak_days }}</td>
                        <td style="padding: 0.5rem; text-align: center;"><x-icon name="shield" /> {{ $enr->shields_remaining_in_stage }}</td>
                        <td style="padding: 0.5rem; text-align: center;">
                            @if ($enr->academic_status === 'active')
                                <span class="badge" style="background: var(--success-bg); color: var(--success);">نشط</span>
                            @elseif ($enr->academic_status === 'at_risk')
                                <span class="badge" style="background: var(--warning-bg); color: var(--warning);">مهدد</span>
                            @elseif ($enr->academic_status === 'completed_graduated')
                                <span class="badge" style="background: var(--surface-3); color: var(--sand);">متخرج <x-icon name="award" /></span>
                            @elseif ($enr->academic_status === 'eliminated')
                                <span class="badge" style="background: var(--danger-bg); color: var(--danger);">مستبعد</span>
                            @endif
                        </td>
                        <td style="padding: 0.5rem; text-align: center;">
                            @if ($eligibility && $eligibility['eligible'])
                                <span class="badge" style="background: var(--success-bg); color: var(--success);">مستوفٍ للشروط ✓</span>
                            @else
                                <span class="badge" style="background: var(--danger-bg); color: var(--danger);">غير مستوفٍ</span>
                            @endif
                        </td>
                        <td style="padding: 0.5rem;">
                            <div style="display: flex; gap: 0.25rem; flex-wrap: wrap;">
                                <!-- Stage Transition -->
                                <form action="{{ route('admin.bootcamp.enrollments.stage-transition', $enr) }}" method="POST" style="display: inline-flex; gap: 0.25rem;">
                                    @csrf
                                    <input type="hidden" name="reason" value="قرار مرحلي من الإدارة">
                                    <button type="submit" name="decision" value="passed" class="btn-secondary" style="font-size: 0.7rem; padding: 0.2rem 0.4rem; background: var(--success); color: var(--sand);">تأهيل</button>
                                    <button type="submit" name="decision" value="waived_with_plan" class="btn-secondary" style="font-size: 0.7rem; padding: 0.2rem 0.4rem; background: var(--warning); color: var(--sand);">استثناء</button>
                                    <button type="submit" name="decision" value="failed_eliminated" class="btn-secondary" style="font-size: 0.7rem; padding: 0.2rem 0.4rem; background: var(--danger); color: var(--sand);" onclick="return confirm('تأكيد استبعاد الطالب؟');">استبعاد</button>
                                </form>

                                <!-- Grant Shield or Exam Leave -->
                                <details style="display: inline-block;">
                                    <summary class="btn-secondary" style="font-size: 0.7rem; padding: 0.2rem 0.45rem; cursor: pointer; list-style: none;">درع / إجازة</summary>
                                    <form action="{{ route('admin.bootcamp.enrollments.grant-shield', $enr) }}" method="POST" style="margin-top: 0.35rem; padding: 0.5rem; background: var(--bg-sand-light); border: 1px solid var(--card-border); border-radius: 6px; display: flex; flex-direction: column; gap: 0.3rem; min-width: 210px;">
                                        @csrf
                                        <select name="action_type" class="form-control" style="font-size: 0.72rem; padding: 0.2rem;" required>
                                            <option value="admin_manual_grant">منح درع إضافي (+1)</option>
                                            <option value="exam_leave_granted">إجازة امتحانية</option>
                                            <option value="shield_consumed">استخدام درع (-1)</option>
                                        </select>
                                        <div style="display: flex; gap: 0.25rem;">
                                            <input type="date" name="start_date" value="{{ now()->format('Y-m-d') }}" required class="form-control" style="font-size: 0.7rem; padding: 0.2rem;">
                                            <input type="date" name="end_date" value="{{ now()->format('Y-m-d') }}" required class="form-control" style="font-size: 0.7rem; padding: 0.2rem;">
                                        </div>
                                        <input type="text" name="reason" placeholder="سبب الإجراء..." required maxlength="500" class="form-control" style="font-size: 0.72rem; padding: 0.2rem;">
                                        <button type="submit" class="btn-cta" style="font-size: 0.72rem; padding: 0.25rem;">تطبيق</button>
                                    </form>
                                </details>

                                <!-- Issue Graduation Certificate -->
                                @if ($enr->academic_status === 'completed_graduated')
                                    <form action="{{ route('admin.bootcamp.enrollments.issue-certificate', $enr) }}" method="POST" style="display: inline-flex; flex-direction: column; gap: 0.25rem; background: var(--bg-sand-light); padding: 0.35rem; border-radius: 6px; border: 1px solid var(--card-border);">
                                        @csrf
                                        <input type="url" name="final_project_github_url" placeholder="رابط مشروع التخرج GitHub (اختياري)" class="form-control" style="font-size: 0.7rem; padding: 0.2rem 0.35rem;">
                                        <label style="font-size: 0.7rem; display: flex; align-items: center; gap: 4px; cursor: pointer;">
                                            <input type="checkbox" name="is_project_url_public" value="1">
                                            إظهار رابط المشروع في صفحة التحقق
                                        </label>
                                        <button type="submit" class="btn-cta" style="font-size: 0.7rem; padding: 0.2rem 0.5rem;">إصدار الشهادة <x-icon name="award" /></button>
                                    </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="empty-state">لم ينضم طلاب إلى المعسكر بعد. ستظهر هنا متابعة تقدمهم بعد قبول طلباتهم.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<!-- Grid: Leaderboard & Quick Stats -->
<div id="community" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 1.5rem; margin-bottom: 2rem;">
    <!-- Weekly Leaderboard Preview -->
    <div class="card">
        <h3 style="font-size: 1.1rem; color: var(--text-earth-dark); margin-bottom: 1rem; display: flex; align-items: center; justify-content: space-between;">
            <span><x-icon name="award" /> صدارة الأسبوع الحالي (توقيت المعسكر)</span>
            <span style="font-size: 0.8rem; color: var(--muted-stone);">أعلى 10</span>
        </h3>
        @if ($leaderboard->isEmpty())
            <div style="text-align: center; color: var(--muted-stone); padding: 1rem;">لا توجد نقاط مسجلة لهذا الأسبوع بعد.</div>
        @else
            <div class="table-responsive">
                <table class="admin-table" style="width: 100%; border-collapse: collapse; font-size: 0.85rem;">
                    <thead>
                        <tr style="border-bottom: 2px solid var(--card-border); color: var(--muted-stone); text-align: right;">
                            <th style="padding: 0.5rem;">#</th>
                            <th style="padding: 0.5rem;">الطالب</th>
                            <th style="padding: 0.5rem; text-align: center;">نقاط الأسبوع</th>
                            <th style="padding: 0.5rem; text-align: center;">أيام التتابع</th>
                            <th style="padding: 0.5rem; text-align: center;">إجمالي النقاط</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($leaderboard as $index => $entry)
                            <tr style="border-bottom: 1px solid var(--card-border);">
                                <td style="padding: 0.5rem; font-weight: 700;">{{ $index + 1 }}</td>
                                <td style="padding: 0.5rem; font-weight: 700; color: var(--text-earth-dark);">{{ $entry['student_name'] }}</td>
                                <td style="padding: 0.5rem; text-align: center; color: var(--success); font-weight: 800;">+{{ $entry['weekly_points'] }}</td>
                                <td style="padding: 0.5rem; text-align: center;"><x-icon name="layers" /> {{ $entry['current_streak_days'] }}</td>
                                <td style="padding: 0.5rem; text-align: center; font-weight: 700;">{{ $entry['cached_total_points'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    <!-- Active Buddy Pairs & Blockers -->
    <div class="card">
        <h3 style="font-size: 1.1rem; color: var(--text-earth-dark); margin-bottom: 1rem;">
            <x-icon name="users" /> ثنائيات الرفقاء النشطة ({{ $activeBuddyPairs->count() }})
        </h3>
        @if ($activeBuddyPairs->isEmpty())
            <div style="text-align: center; color: var(--muted-stone); padding: 1rem;">لا توجد ثنائيات نشطة حالياً.</div>
        @else
            <div style="display: flex; flex-direction: column; gap: 0.75rem; margin-bottom: 1rem;">
                @foreach ($activeBuddyPairs as $pair)
                    <div style="background: var(--bg-sand-light); padding: 0.75rem; border-radius: 8px; display: flex; justify-content: space-between; align-items: center;">
                        <div>
                            <strong>{{ $pair->lowEnrollment?->application?->student?->full_name }}</strong> ↔
                            <strong>{{ $pair->highEnrollment?->application?->student?->full_name }}</strong>
                            <div style="font-size: 0.75rem; color: var(--muted-stone); margin-top: 0.25rem;">بدأت: {{ $pair->started_at?->format('Y-m-d') }}</div>
                        </div>
                        <form action="{{ route('admin.bootcamp.buddy-pairs.end', $pair) }}" method="POST" onsubmit="return confirm('إنهاء هذه الثنائية؟');">
                            @csrf
                            <input type="hidden" name="reason" value="إنهاء يدوي من إدارة المعسكر">
                            <button type="submit" class="btn-secondary" style="font-size: 0.75rem; padding: 0.25rem 0.5rem; color: var(--danger);">إنهاء</button>
                        </form>
                    </div>
                @endforeach
            </div>
        @endif

        <!-- Form to pair buddies -->
        <details style="margin-top: 1rem;">
            <summary style="font-size: 0.85rem; font-weight: 700; color: var(--accent-orange); cursor: pointer;">+ تشكيل ثنائية رفقاء جديدة</summary>
            <form action="{{ route('admin.bootcamp.buddy-pairs.store', $run) }}" method="POST" style="margin-top: 0.75rem; display: flex; flex-direction: column; gap: 0.5rem;">
                @csrf
                <select name="enrollment_a_id" required class="form-control" style="font-size: 0.85rem;">
                    <option value="">اختر الطالب الأول...</option>
                    @foreach ($enrollments as $enr)
                        <option value="{{ $enr->id }}">{{ $enr->application?->student?->full_name }} ({{ $enr->academic_status }})</option>
                    @endforeach
                </select>
                <select name="enrollment_b_id" required class="form-control" style="font-size: 0.85rem;">
                    <option value="">اختر الطالب الثاني...</option>
                    @foreach ($enrollments as $enr)
                        <option value="{{ $enr->id }}">{{ $enr->application?->student?->full_name }} ({{ $enr->academic_status }})</option>
                    @endforeach
                </select>
                <button type="submit" class="btn-cta" style="font-size: 0.85rem; padding: 0.4rem;">تفعيل الثنائية</button>
            </form>
        </details>
    </div>

    <!-- Open Daily Blockers -->
    <div id="blockers" class="card">
        <h3 style="font-size: 1.1rem; color: var(--text-earth-dark); margin-bottom: 1rem; display: flex; align-items: center; justify-content: space-between;">
            <span><x-icon name="alert" /> العوائق اليومية المفتوحة ({{ $openBlockers->total() }})</span>
        </h3>
        @if ($openBlockers->isEmpty())
            <div style="text-align: center; color: var(--muted-stone); padding: 1rem;">لا توجد عوائق يومية مفتوحة حالياً.</div>
        @else
            <div style="display: flex; flex-direction: column; gap: 0.75rem;">
                @foreach ($openBlockers as $blocker)
                    <div style="background: var(--bg-sand-light); padding: 0.75rem; border-radius: 8px; border: 1px solid var(--card-border);">
                        <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 0.5rem;">
                            <div>
                                <strong>{{ $blocker->enrollment?->application?->student?->full_name ?? 'طالب' }}</strong>
                                <span style="font-size: 0.75rem; color: var(--muted-stone);"> — {{ $blocker->log_date?->format('Y-m-d') ?? $blocker->log_date }}</span>
                                <p style="font-size: 0.82rem; margin-top: 0.25rem; color: var(--text-earth);">{{ $blocker->blocker_details ?: $blocker->accomplishment_summary }}</p>
                            </div>
                            <span class="badge" style="background: var(--warning-bg); color: var(--warning);">
                                {{ $blocker->blocker_status === 'in_progress' ? 'قيد المتابعة' : 'مفتوح' }}
                            </span>
                        </div>
                        <div style="display: flex; gap: 0.35rem; margin-top: 0.5rem;">
                            <form action="{{ route('admin.bootcamp.daily-logs.resolve-blocker', $blocker) }}" method="POST">
                                @csrf
                                <input type="hidden" name="blocker_status" value="resolved">
                                <button type="submit" class="btn-cta" style="font-size: 0.75rem; padding: 0.25rem 0.6rem;">تحديد كمحلول</button>
                            </form>
                            @if ($blocker->blocker_status === 'open')
                                <form action="{{ route('admin.bootcamp.daily-logs.resolve-blocker', $blocker) }}" method="POST">
                                    @csrf
                                    <input type="hidden" name="blocker_status" value="in_progress">
                                    <button type="submit" class="btn-secondary" style="font-size: 0.75rem; padding: 0.25rem 0.6rem;">قيد المتابعة</button>
                                </form>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</div>

<!-- Curriculum Stages, Tasks & Sessions -->
<div id="curriculum" class="card">
    <h3 style="font-size: 1.15rem; color: var(--text-earth-dark); margin-bottom: 1rem; display: flex; justify-content: space-between; align-items: center;">
        <span><x-icon name="book" /> مراحل المعسكر والمنهاج التدريبي ({{ $run->stages->count() }})</span>
    </h3>

    <!-- Create Stage Form -->
    <details style="margin-bottom: 1.5rem; background: var(--bg-sand-light); padding: 1rem; border-radius: 8px;">
        <summary style="font-weight: 700; color: var(--accent-orange); cursor: pointer;">+ إنشاء مرحلة تدريبية جديدة</summary>
        <form action="{{ route('admin.bootcamp.stages.store', $run) }}" method="POST" style="margin-top: 1rem; display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 0.75rem;">
            @csrf
            <div>
                <label style="font-size: 0.8rem; font-weight: 700;">رقم المرحلة:</label>
                <input type="number" name="stage_number" value="{{ $run->stages->count() + 1 }}" required class="form-control">
            </div>
            <div>
                <label style="font-size: 0.8rem; font-weight: 700;">عنوان المرحلة:</label>
                <input type="text" name="title" required class="form-control">
            </div>
            <div>
                <label style="font-size: 0.8rem; font-weight: 700;">تاريخ البدء:</label>
                <input type="datetime-local" name="starts_at" required class="form-control">
            </div>
            <div>
                <label style="font-size: 0.8rem; font-weight: 700;">تاريخ الانتهاء:</label>
                <input type="datetime-local" name="ends_at" required class="form-control">
            </div>
            <div>
                <label style="font-size: 0.8rem; font-weight: 700;">حصة الدروع (Shields Quota):</label>
                <input type="number" name="shield_refill_quota" value="2" required class="form-control">
            </div>
            <div style="grid-column: 1 / -1;">
                <button type="submit" class="btn-cta" style="padding: 0.5rem 1rem;">حفظ المرحلة</button>
            </div>
        </form>
    </details>

    <!-- Stages List -->
    <div style="display: flex; flex-direction: column; gap: 1.5rem;">
        @foreach ($run->stages as $stage)
            <div style="border: 1px solid var(--card-border); border-radius: 8px; padding: 1rem;">
                <div style="display: flex; justify-content: space-between; align-items: center; gap: 0.75rem; flex-wrap: wrap; margin-bottom: 0.5rem;">
                    <div>
                        <h4 style="font-size: 1rem; color: var(--text-earth-dark);">المرحلة {{ $stage->stage_number }}: {{ $stage->title }}</h4>
                        <span style="font-size: 0.8rem; color: var(--muted-stone);">من {{ $stage->starts_at->format('Y-m-d') }} إلى {{ $stage->ends_at->format('Y-m-d') }} | حصة الدروع: {{ $stage->shield_refill_quota }}</span>
                    </div>
                    <form action="{{ route('admin.bootcamp.stages.destroy', $stage) }}" method="POST" onsubmit="return confirm('هل أنت متأكد من حذف المرحلة {{ $stage->title }} ومهامها وجلساتها؟');">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn-danger" style="font-size: 0.75rem; padding: 0.25rem 0.5rem;">حذف المرحلة</button>
                    </form>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; margin-top: 0.75rem;">
                    <!-- Tasks in Stage -->
                    <div style="background: var(--bg-sand-light); padding: 0.75rem; border-radius: 6px;">
                        <h5 style="font-size: 0.85rem; margin-bottom: 0.5rem;">المهام والمشاريع ({{ $stage->tasks->count() }})</h5>
                        @foreach ($stage->tasks as $t)
                            <div style="font-size: 0.8rem; border-bottom: 1px dashed var(--card-border); padding: 0.3rem 0; display: flex; justify-content: space-between; align-items: center; gap: 0.5rem;">
                                <div>
                                    <strong>{{ $t->title }}</strong> (أساسي: +{{ $t->base_points_reward }} | تحسين: +{{ $t->improvement_points_reward }})
                                    @if ($t->is_mandatory_stage_project) <span style="color: var(--danger);">[مشروع إلزامي]</span> @endif
                                </div>
                                <form action="{{ route('admin.bootcamp.tasks.destroy', $t) }}" method="POST" onsubmit="return confirm('حذف المهمة «{{ $t->title }}»؟');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn-danger" style="font-size: 0.7rem; padding: 0.15rem 0.45rem;">حذف</button>
                                </form>
                            </div>
                        @endforeach
                        <!-- Add Task -->
                        <details style="margin-top: 0.5rem;">
                            <summary style="font-size: 0.75rem; color: var(--accent-orange); cursor: pointer;">+ إضافة مهمة</summary>
                            <form action="{{ route('admin.bootcamp.tasks.store', $stage) }}" method="POST" style="margin-top: 0.5rem; display: flex; flex-direction: column; gap: 0.25rem;">
                                @csrf
                                <input type="text" name="title" placeholder="عنوان المهمة" required class="form-control" style="font-size: 0.75rem;">
                                <textarea name="description" placeholder="وصف المهمة" required class="form-control" style="font-size: 0.75rem; height: 50px;"></textarea>
                                <textarea name="acceptance_criteria" placeholder="معايير القبول" required class="form-control" style="font-size: 0.75rem; height: 50px;"></textarea>
                                <div style="display: flex; gap: 0.25rem;">
                                    <input type="number" name="base_points_reward" value="10" placeholder="نقاط أساسية" required class="form-control" style="font-size: 0.75rem;">
                                    <input type="number" name="improvement_points_reward" value="5" placeholder="نقاط تحسين" required class="form-control" style="font-size: 0.75rem;">
                                </div>
                                <input type="datetime-local" name="deadline_at" required class="form-control" style="font-size: 0.75rem;">
                                <label style="font-size: 0.75rem;"><input type="checkbox" name="is_mandatory_stage_project" value="1"> مشروع تصفية إلزامي</label>
                                <button type="submit" class="btn-cta" style="font-size: 0.75rem; padding: 0.25rem;">إضافة المهمة</button>
                            </form>
                        </details>
                    </div>

                    <!-- Sessions in Stage -->
                    <div style="background: var(--bg-sand-light); padding: 0.75rem; border-radius: 6px;">
                        <h5 style="font-size: 0.85rem; margin-bottom: 0.5rem;">الجلسات المباشرة ({{ $stage->sessions->count() }})</h5>
                        @foreach ($stage->sessions as $s)
                            <div style="font-size: 0.8rem; border-bottom: 1px dashed var(--card-border); padding: 0.35rem 0;">
                                <div style="display: flex; justify-content: space-between; align-items: center; gap: 0.5rem;">
                                    <div>
                                        <strong>{{ $s->title }}</strong> — {{ $s->scheduled_at->format('Y-m-d H:i') }}
                                    </div>
                                    <form action="{{ route('admin.bootcamp.sessions.destroy', $s) }}" method="POST" onsubmit="return confirm('حذف الجلسة «{{ $s->title }}»؟');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn-danger" style="font-size: 0.7rem; padding: 0.15rem 0.45rem;">حذف</button>
                                    </form>
                                </div>
                                @if ($enrollments->isNotEmpty())
                                    <details style="margin-top: 0.3rem;">
                                        <summary style="font-size: 0.72rem; color: var(--accent-orange); cursor: pointer;">تسجيل حضور الطلاب</summary>
                                        <form action="{{ route('admin.bootcamp.sessions.attendance', $s) }}" method="POST" style="margin-top: 0.35rem; display: flex; flex-wrap: wrap; gap: 0.25rem; align-items: center;">
                                            @csrf
                                            <select name="enrollment_id" required class="form-control" style="font-size: 0.72rem; padding: 0.2rem; width: auto; min-width: 140px;">
                                                @foreach ($enrollments as $enr)
                                                    <option value="{{ $enr->id }}">{{ $enr->application?->student?->full_name }}</option>
                                                @endforeach
                                            </select>
                                            <select name="status" required class="form-control" style="font-size: 0.72rem; padding: 0.2rem; width: auto;">
                                                <option value="present_live">حاضر مباشر</option>
                                                <option value="excused_completed_summary">معذور بملخص</option>
                                                <option value="absent">غائب</option>
                                                <option value="unverified">غير مؤكد</option>
                                            </select>
                                            <select name="evidence_source" required class="form-control" style="font-size: 0.72rem; padding: 0.2rem; width: auto;">
                                                <option value="moderator_manual">توثيق مشرف</option>
                                                <option value="bot_checkin">تسجيل بوت</option>
                                                <option value="summary_submission">ملخص مسلّم</option>
                                                <option value="none">بدون</option>
                                            </select>
                                            <button type="submit" class="btn-cta" style="font-size: 0.72rem; padding: 0.2rem 0.5rem;">حفظ الحضور</button>
                                        </form>
                                    </details>
                                @endif
                            </div>
                        @endforeach
                        <!-- Add Session -->
                        <details style="margin-top: 0.5rem;">
                            <summary style="font-size: 0.75rem; color: var(--accent-orange); cursor: pointer;">+ جدولة جلسة</summary>
                            <form action="{{ route('admin.bootcamp.sessions.store', $stage) }}" method="POST" style="margin-top: 0.5rem; display: flex; flex-direction: column; gap: 0.25rem;">
                                @csrf
                                <input type="text" name="title" placeholder="عنوان الجلسة" required class="form-control" style="font-size: 0.75rem;">
                                <input type="datetime-local" name="scheduled_at" required class="form-control" style="font-size: 0.75rem;">
                                <input type="url" name="meeting_url" placeholder="رابط اللقاء المباشر" class="form-control" style="font-size: 0.75rem;">
                                <button type="submit" class="btn-cta" style="font-size: 0.75rem; padding: 0.25rem;">جدولة الجلسة</button>
                            </form>
                        </details>
                    </div>
                </div>
            </div>
        @endforeach
    </div>
</div>
@endsection
