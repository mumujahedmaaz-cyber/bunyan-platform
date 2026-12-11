@extends('layouts.public')

@section('title', 'لوحة الطالب — منصة بنيان')

@php
    $applicationStatusLabels = [
        'under_review' => 'قيد المراجعة',
        'accepted' => 'مقبول',
        'waitlisted' => 'قائمة الانتظار',
        'rejected' => 'معتذر عنه',
        'withdrawn' => 'منسحب',
    ];

    $academicStatusLabels = [
        'active' => 'نشط',
        'at_risk' => 'يحتاج متابعة',
        'completed_graduated' => 'متخرج',
        'eliminated' => 'مستبعد',
        'withdrawn' => 'منسحب',
    ];

    $submissionStatusLabels = [
        'pending_review' => 'قيد المراجعة',
        'approved' => 'مقبول',
        'approved_distinction' => 'مقبول بامتياز',
        'changes_requested' => 'مطلوب تعديلات',
    ];

    $isSafeHttpUrl = static function (?string $url): bool {
        if (! is_string($url) || $url === '') {
            return false;
        }

        return in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true);
    };
@endphp

@section('content')
<div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:16px;margin:28px 0;">
    <div>
        <h1 style="font-size:1.8rem;margin-bottom:4px;">أهلاً {{ $user->name }}</h1>
        <p style="color:var(--muted-stone);">متابعة معسكراتك، مهام المرحلة والجلسات، سلسلة الالتزام اليومية، وطلباتك وشهاداتك.</p>
    </div>
    <form method="POST" action="{{ route('student.logout') }}">
        @csrf
        <button type="submit" style="background:transparent;border:1px solid var(--card-border);color:var(--text-earth);padding:10px 18px;border-radius:10px;cursor:pointer;">
            تسجيل الخروج
        </button>
    </form>
</div>

{{-- Active Bootcamp Enrollments --}}
<section style="margin-bottom:36px;">
    <h2 style="font-size:1.3rem;margin-bottom:16px;">معسكراتي الحالية</h2>
    @forelse($enrollments as $enrollment)
        @php
            $canSubmitWork = in_array($enrollment->academic_status, ['active', 'at_risk'], true);
            $stage = $enrollment->currentStage;
            $tasks = $stage?->tasks ?? collect();
            $sessions = $stage?->sessions ?? collect();
        @endphp
        <div style="background:var(--card-bg);border:1px solid var(--card-border);border-radius:16px;padding:24px;margin-bottom:20px;display:grid;gap:20px;">
            <div style="display:flex;justify-content:space-between;flex-wrap:wrap;gap:12px;">
                <div>
                    <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
                        <h3 style="font-size:1.2rem;">{{ $enrollment->programRun?->cohort_title ?? 'معسكر بنيان' }}</h3>
                        <span style="padding:3px 10px;border-radius:999px;background:var(--bg-sand);border:1px solid var(--card-border);font-size:0.8rem;">
                            {{ $academicStatusLabels[$enrollment->academic_status] ?? $enrollment->academic_status }}
                        </span>
                    </div>
                    <p style="color:var(--muted-stone);font-size:0.9rem;margin-top:4px;">
                        المرحلة الحالية: <strong>{{ $stage?->title ?? '—' }}</strong>
                    </p>
                </div>
                <div style="display:flex;gap:12px;flex-wrap:wrap;align-items:flex-start;">
                    <span style="background:var(--bg-sand);padding:8px 14px;border-radius:10px;border:1px solid var(--card-border);">
                        سلسلة الالتزام: <strong>{{ $enrollment->current_streak_days }} يوم</strong>
                    </span>
                    <span style="background:var(--bg-sand);padding:8px 14px;border-radius:10px;border:1px solid var(--card-border);">
                        النقاط: <strong>{{ $enrollment->cached_total_points }}</strong>
                    </span>
                    <span style="background:var(--bg-sand);padding:8px 14px;border-radius:10px;border:1px solid var(--card-border);">
                        الدروع المتبقية: <strong>{{ $enrollment->shields_remaining_in_stage }}</strong>
                    </span>
                </div>
            </div>

            @if($canSubmitWork)
                @php
                    $latestByTask = $enrollment->submissions->unique('task_id')->keyBy('task_id');
                    $nextTask = $tasks->filter(fn ($task) => in_array(
                        $latestByTask->get($task->id)?->status, [null, 'changes_requested'], true
                    ))->sortBy(fn ($task) => $task->deadline_at?->getTimestamp() ?? PHP_INT_MAX)->first();
                    $lastSubmission = $enrollment->submissions->first();
                @endphp
                <section aria-label="الخطوة التالية">
                    <h4>المطلوب الآن</h4>
                    @if($nextTask)
                        <p>{{ $nextTask->title }} @if($nextTask->deadline_at) — قبل {{ $nextTask->deadline_at->format('Y-m-d') }} @endif</p>
                    @else
                        <p>ما في تسليم مطلوب حالياً في هذه المرحلة.</p>
                    @endif
                    @if($lastSubmission)
                        <p>آخر تسليم: {{ $submissionStatusLabels[$lastSubmission->status] ?? 'تم الاستلام' }}</p>
                    @endif
                    <a href="#daily-log-{{ $enrollment->id }}">اطلب مساعدة من المرشد</a>
                </section>
            @endif

            {{-- Stage Progress Bar --}}
            @php
                $allStages = $enrollment->programRun?->stages ?? collect();
            @endphp
            @if($allStages->isNotEmpty())
                <div style="background:var(--bg-sand);padding:16px;border-radius:12px;border:1px solid var(--card-border);">
                    <strong style="display:block;margin-bottom:10px;">مسار تقدم المراحل</strong>
                    <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(170px, 1fr));gap:10px;">
                        @foreach($allStages as $st)
                            @php
                                $progress = $enrollment->stageProgresses->firstWhere('stage_id', $st->id);
                                $isCompleted = $enrollment->academic_status === 'completed_graduated'
                                    || ($progress && in_array($progress->status, ['passed', 'waived_with_plan'], true))
                                    || ($stage && (int) $st->stage_number < (int) $stage->stage_number);
                                $isCurrent = ! $isCompleted && (int) $enrollment->current_stage_id === (int) $st->id;
                            @endphp
                            <div style="padding:10px 12px;border-radius:10px;background:var(--card-bg);border:1px solid {{ $isCurrent ? 'var(--accent-orange)' : ($isCompleted ? '#2ecc71' : 'var(--card-border)') }};">
                                <div style="display:flex;justify-content:space-between;align-items:center;gap:6px;margin-bottom:4px;">
                                    <span style="font-size:0.78rem;color:var(--muted-stone);">المرحلة {{ $st->stage_number }}</span>
                                    @if($isCompleted)
                                        <span style="font-size:0.75rem;color:#2ecc71;font-weight:700;">مكتملة ✓</span>
                                    @elseif($isCurrent)
                                        <span style="font-size:0.75rem;color:var(--accent-orange);font-weight:700;">الحالية</span>
                                    @else
                                        <span style="font-size:0.75rem;color:var(--muted-stone);">قادمة</span>
                                    @endif
                                </div>
                                <div style="font-weight:700;font-size:0.9rem;">{{ $st->title }}</div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            {{-- Active Buddy Card --}}
            @php
                $buddy = $buddyInfoByEnrollment[$enrollment->id] ?? null;
            @endphp
            @if($buddy)
                <div style="background:var(--bg-sand);padding:16px;border-radius:12px;border:1px solid var(--card-border);display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;">
                    <div>
                        <strong style="display:block;margin-bottom:4px;">شريك المعسكر (Buddy)</strong>
                        <div style="font-size:1rem;font-weight:700;">{{ $buddy['name'] }}</div>
                        <div style="font-size:0.86rem;color:var(--muted-stone);display:flex;gap:12px;flex-wrap:wrap;margin-top:2px;">

                        </div>
                    </div>
                    <span style="background:var(--card-bg);padding:8px 14px;border-radius:10px;border:1px solid var(--card-border);font-size:0.9rem;">
                        سلسلة الالتزام المشتركة: <strong>{{ $buddy['shared_streak_days'] }} يوم</strong>
                    </span>
                </div>
            @endif

            {{-- Stage Sessions --}}
            @if($sessions->isNotEmpty())
                <div style="background:var(--bg-sand);padding:16px;border-radius:12px;border:1px solid var(--card-border);">
                    <strong style="display:block;margin-bottom:10px;">جلسات المرحلة الحالية</strong>
                    <div style="display:grid;gap:10px;">
                        @foreach($sessions as $session)
                            <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;padding:10px 12px;background:var(--card-bg);border-radius:8px;border:1px solid var(--card-border);">
                                <div>
                                    <div style="font-weight:600;">{{ $session->title }}</div>
                                    <div style="font-size:0.85rem;color:var(--muted-stone);">{{ $session->scheduled_at?->format('Y-m-d H:i') }}</div>
                                </div>
                                <div style="display:flex;gap:8px;flex-wrap:wrap;">
                                    @if($isSafeHttpUrl($session->meeting_url))
                                        <a href="{{ $session->meeting_url }}" target="_blank" rel="noopener noreferrer"
                                           style="padding:6px 12px;border-radius:8px;background:var(--accent-orange);color:#fff;font-size:0.82rem;">
                                            دخول الجلسة
                                        </a>
                                    @endif
                                    @if($isSafeHttpUrl($session->recording_or_summary_url))
                                        <a href="{{ $session->recording_or_summary_url }}" target="_blank" rel="noopener noreferrer"
                                           style="padding:6px 12px;border-radius:8px;border:1px solid var(--card-border);font-size:0.82rem;">
                                            التسجيل / الملخص
                                        </a>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            {{-- Stage Tasks & Submissions --}}
            <div style="background:var(--bg-sand);padding:16px;border-radius:12px;border:1px solid var(--card-border);">
                <strong style="display:block;margin-bottom:10px;">مهام المرحلة الحالية</strong>
                @forelse($tasks as $task)
                    @php
                        $latestSub = $enrollment->submissions->firstWhere('task_id', $task->id);
                    @endphp
                    <div style="padding:14px;background:var(--card-bg);border-radius:10px;border:1px solid var(--card-border);margin-bottom:12px;">
                        <div style="display:flex;justify-content:space-between;align-items:flex-start;flex-wrap:wrap;gap:8px;margin-bottom:8px;">
                            <div>
                                <div style="font-weight:700;">{{ $task->title }}</div>
                                @if($task->description)
                                    <p style="font-size:0.88rem;color:var(--muted-stone);margin-top:4px;">{{ $task->description }}</p>
                                @endif
                            </div>
                            <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;font-size:0.82rem;">
                                <span style="padding:3px 10px;border-radius:999px;background:var(--bg-sand);border:1px solid var(--card-border);">
                                    {{ $task->is_mandatory_stage_project ? 'مشروع/مهمة إلزامية' : 'مهمة مرحلة' }}
                                </span>
                                <span style="padding:3px 10px;border-radius:999px;background:var(--bg-sand);border:1px solid var(--card-border);">
                                    المكافأة: {{ $task->base_points_reward }} نقطة
                                </span>
                                @if($task->deadline_at)
                                    <span style="color:var(--muted-stone);">الموعد: {{ $task->deadline_at->format('Y-m-d') }}</span>
                                @endif
                            </div>
                        </div>

                        @if($latestSub)
                            @php
                                $needsRevision = $latestSub->status === 'changes_requested';
                            @endphp
                            <div style="padding:10px 12px;border-radius:8px;background:{{ $needsRevision ? 'rgba(211,84,0,0.14)' : 'var(--bg-sand)' }};border:1px solid {{ $needsRevision ? 'var(--accent-orange)' : 'var(--card-border)' }};margin-bottom:10px;font-size:0.85rem;">
                                <div>
                                    الحالة: <strong>{{ $submissionStatusLabels[$latestSub->status] ?? $latestSub->status }}</strong>
                                    (الإصدار #{{ $latestSub->version_number }})
                                </div>
                                @if($latestSub->reviewer_feedback_text)
                                    <div style="margin-top:4px;color:{{ $needsRevision ? 'var(--text-earth)' : 'var(--muted-stone)' }};">
                                        <strong>{{ $needsRevision ? 'مطلوب تعديلات من المراجع:' : 'ملاحظات المراجع:' }}</strong>
                                        {{ $latestSub->reviewer_feedback_text }}
                                    </div>
                                @endif
                            </div>
                        @endif

                        @if($canSubmitWork && ! in_array($latestSub?->status, ['approved', 'approved_distinction'], true))
                            <form method="POST" action="{{ route('student.tasks.submit', [$enrollment, $task]) }}" style="display:grid;gap:10px;">
                                @csrf
                                <div style="display:grid;grid-template-columns:2fr 1fr;gap:10px;">
                                    <input type="url" name="github_repo_url" aria-label="رابط مستودع GitHub" placeholder="رابط مستودع GitHub (https://github.com/...)" required
                                           value="{{ old('github_repo_url', $latestSub?->github_repo_url) }}"
                                           style="padding:9px;border-radius:8px;border:1px solid var(--card-border);background:var(--bg-sand);color:var(--text-earth);">
                                    <input type="text" name="commit_sha" aria-label="معرّف التعديل (اختياري)" placeholder="Commit SHA (اختياري)" maxlength="64"
                                           value="{{ old('commit_sha', $latestSub?->commit_sha) }}"
                                           style="padding:9px;border-radius:8px;border:1px solid var(--card-border);background:var(--bg-sand);color:var(--text-earth);">
                                </div>
                                <input type="text" name="explanation_text" aria-label="شرح الحل والتغييرات" placeholder="اشرح الحل والتغييرات التي نفذتها (5 أحرف على الأقل)..." required minlength="5" maxlength="2000"
                                       value="{{ old('explanation_text', $latestSub?->explanation_text) }}"
                                       style="padding:9px;border-radius:8px;border:1px solid var(--card-border);background:var(--bg-sand);color:var(--text-earth);">
                                <div>
                                    <button type="submit" class="btn-cta" style="border:none;cursor:pointer;padding:7px 16px;font-size:0.85rem;">
                                        @if($latestSub?->status === 'changes_requested')
                                            إعادة تسليم نسخة جديدة (الإصدار #{{ $latestSub->version_number + 1 }})
                                        @elseif($latestSub)
                                            تحديث تسليم الحل
                                        @else
                                            تسليم الحل
                                        @endif
                                    </button>
                                </div>
                            </form>
                        @endif
                    </div>
                @empty
                    <p style="font-size:0.9rem;color:var(--muted-stone);">لا توجد مهام مضافة لهذه المرحلة حتى الآن.</p>
                @endforelse
            </div>

            {{-- Quick Daily Log Form --}}
            @if($canSubmitWork)
                <form id="daily-log-{{ $enrollment->id }}" method="POST" action="{{ route('student.daily-log.store', $enrollment) }}"
                      style="background:var(--bg-sand);padding:16px;border-radius:12px;border:1px solid var(--card-border);display:grid;gap:12px;">
                    @csrf
                    <strong>تسجيل إنجاز اليوم (تحديث سلسلة الالتزام)</strong>
                    <div style="display:grid;grid-template-columns:160px 1fr;gap:12px;">
                        <input type="number" step="0.25" min="0.25" max="24" name="hours_studied" aria-label="ساعات الدراسة" placeholder="ساعات الدراسة" required
                               value="{{ old('hours_studied') }}"
                               style="padding:10px;border-radius:8px;border:1px solid var(--card-border);background:var(--card-bg);color:var(--text-earth);">
                        <input type="text" name="accomplishment_summary" aria-label="الإنجاز اليومي" placeholder="ماذا أنجزت اليوم؟ (5 أحرف على الأقل)" required minlength="5" maxlength="2000"
                               value="{{ old('accomplishment_summary') }}"
                               style="padding:10px;border-radius:8px;border:1px solid var(--card-border);background:var(--card-bg);color:var(--text-earth);">
                    </div>
                    <div style="display:grid;grid-template-columns:auto 1fr;gap:12px;align-items:center;">
                        <label style="display:flex;align-items:center;gap:6px;font-size:0.88rem;cursor:pointer;white-space:nowrap;">
                            <input type="checkbox" name="has_blocker" value="1" {{ old('has_blocker') ? 'checked' : '' }}>
                            أواجه عائقاً اليوم (تبليغ المشرف)
                        </label>
                        <input type="text" name="blocker_details" aria-label="تفاصيل العائق لطلب مساعدة" placeholder="تفاصيل العائق إن وجد..." maxlength="1000"
                               value="{{ old('blocker_details') }}"
                               style="padding:9px;border-radius:8px;border:1px solid var(--card-border);background:var(--card-bg);color:var(--text-earth);">
                    </div>
                    <div>
                        <button type="submit" class="btn-cta" style="border:none;cursor:pointer;padding:8px 18px;">حفظ الإنجاز اليومي</button>
                    </div>
                </form>
            @endif

            {{-- Recent Daily Logs --}}
            @if($enrollment->dailyLogs->isNotEmpty())
                <div style="background:var(--bg-sand);padding:16px;border-radius:12px;border:1px solid var(--card-border);">
                    <strong style="display:block;margin-bottom:10px;">آخر السجلات اليومية</strong>
                    <div style="display:grid;gap:8px;">
                        @foreach($enrollment->dailyLogs as $log)
                            <div style="padding:10px 12px;background:var(--card-bg);border-radius:8px;border:1px solid var(--card-border);display:flex;justify-content:space-between;align-items:flex-start;flex-wrap:wrap;gap:8px;font-size:0.86rem;">
                                <div>
                                    <div>
                                        <strong>{{ $log->log_date?->format('Y-m-d') ?? $log->log_date }}</strong>
                                        — <span>{{ $log->hours_studied }} ساعة</span>
                                    </div>
                                    <div style="color:var(--muted-stone);margin-top:2px;">{{ $log->accomplishment_summary }}</div>
                                    @if($log->has_blocker && $log->blocker_details)
                                        <div style="color:#e67e22;margin-top:2px;">العائق: {{ $log->blocker_details }}</div>
                                    @endif
                                </div>
                                @if($log->has_blocker)
                                    <span style="padding:2px 8px;border-radius:999px;background:rgba(211,84,0,0.2);border:1px solid var(--accent-orange);font-size:0.78rem;">
                                        يوجد عائق
                                    </span>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>
    @empty
        <div style="background:var(--card-bg);border:1px solid var(--card-border);border-radius:12px;padding:20px;color:var(--muted-stone);">
            لا توجد معسكرات نشطة حالياً. يمكنك استكشاف <a href="{{ route('public.home') }}#programs" style="color:var(--accent-orange);">البرامج المتاحة</a>.
        </div>
    @endforelse
</section>

{{-- Certificates --}}
<section style="margin-bottom:36px;">
    <h2 style="font-size:1.3rem;margin-bottom:16px;">شهاداتي</h2>
    @forelse($certificates as $certificate)
        <div style="background:var(--card-bg);border:1px solid var(--card-border);border-radius:12px;padding:16px;margin-bottom:12px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;">
            <div>
                <strong>{{ $certificate->programRun?->cohort_title ?? 'شهادة بنيان' }}</strong>
                <div style="font-size:0.88rem;color:var(--muted-stone);">رمز التحقق: {{ $certificate->verification_code }}</div>
            </div>
            <a href="{{ route('public.certificates.verify', $certificate->verification_code) }}" class="btn-cta" style="padding:8px 16px;">عرض الشهادة</a>
        </div>
    @empty
        <p style="color:var(--muted-stone);">لم تصدر لك شهادات بعد.</p>
    @endforelse
</section>

{{-- Applications --}}
<section style="margin-bottom:36px;">
    <h2 style="font-size:1.3rem;margin-bottom:16px;">طلبات التسجيل</h2>
    @forelse($applications as $application)
        <div style="background:var(--card-bg);border:1px solid var(--card-border);border-radius:12px;padding:16px;margin-bottom:10px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;">
            <div>
                <strong>{{ $application->programRun?->cohort_title ?? 'برنامج' }}</strong>
                <span style="color:var(--muted-stone);font-size:0.88rem;"> — {{ $application->created_at?->format('Y-m-d') }}</span>
            </div>
            <span style="padding:4px 12px;border-radius:999px;background:var(--bg-sand);border:1px solid var(--card-border);font-size:0.85rem;">
                {{ $applicationStatusLabels[$application->status] ?? $application->status }}
            </span>
        </div>
    @empty
        <p style="color:var(--muted-stone);">لا توجد طلبات مسجلة بهذا البريد حتى الآن.</p>
    @endforelse
</section>
@endsection
