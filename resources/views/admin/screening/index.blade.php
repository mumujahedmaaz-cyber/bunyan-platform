@extends('layouts.admin')

@section('title', 'غرفة الفرز والقبول — ' . $run->cohort_title)
@section('header_title', 'غرفة الفرز والقبول: ' . $run->cohort_title)

@section('content')
<!-- Header & Run Info Bar -->
<div class="card" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1rem;">
    <div>
        <div style="display: flex; align-items: center; gap: 0.75rem;">
            <a href="{{ route('admin.runs.show', $run) }}" style="color: var(--muted-stone); font-size: 0.9rem;">
                &rarr; العودة لغرفة العمليات
            </a>
            <span style="color: var(--card-border);">|</span>
            <span style="font-size: 1.15rem; font-weight: 800; color: var(--text-earth-dark);">{{ $run->cohort_title }}</span>
            <span class="badge" style="background: var(--bg-sand-light); color: var(--accent-orange);">{{ $run->run_code }}</span>
        </div>
        <div style="font-size: 0.85rem; color: var(--muted-stone); margin-top: 0.25rem;">
            البرنامج: <strong>{{ $run->program->title }} ({{ $run->program->type === 'bootcamp' ? 'معسكر' : 'ورشة' }})</strong> | المقاعد: <strong>{{ $run->capacity_limit ?? 'غير محدد' }}</strong>
        </div>
    </div>

    <!-- Quick Operations Action Bar -->
    <div style="display: flex; gap: 0.75rem; align-items: center; flex-wrap: wrap;">
        <a href="{{ route('admin.runs.applications.export', array_merge(['run' => $run], request()->only(['status', 'interview_confirmed', 'search']))) }}" class="btn-secondary">
            <x-icon name="file" /> تصدير CSV
        </a>

        <!-- Bulk Reject -->
        <form action="{{ route('admin.runs.bulk-reject', $run) }}" method="POST" onsubmit="return confirm('هل أنت متأكد من تحويل جميع الطلبات التي ما زالت (قيد المراجعة) إلى (اعتذار/رفض)؟ لا يمكن التراجع عن هذا الإجراء.');">
            @csrf
            <button type="submit" class="btn-secondary" style="color: var(--danger); border-color: var(--danger-border);">
                <x-icon name="alert" /> اعتذار جماعي للطلبات المتبقية ({{ $statusCounts['under_review'] }})
            </button>
        </form>

        <!-- Dispatch Notifications -->
        <form action="{{ route('admin.runs.dispatch-notifications', $run) }}" method="POST" onsubmit="return confirm('هل ترغب في إرسال إشعارات القرارات (قبول / انتظار / اعتذار) في طابور البريد الإلكتروني إلى جميع المتقدمين الذين لم تُرسل لهم إشعارات بعد؟');">
            @csrf
            <button type="submit" class="btn-cta">
                <x-icon name="mail" /> جدولة وإرسال إشعارات القرارات
            </button>
        </form>
    </div>
</div>

<!-- Status Filters Tabs -->
@php $currentStatus = request('status', 'all'); @endphp
<div style="display: flex; gap: 0.5rem; margin-bottom: 1.5rem; border-bottom: 2px solid var(--card-border); padding-bottom: 0.5rem; overflow-x: auto;">
    <a href="{{ route('admin.runs.applications.index', $run) }}" class="btn-secondary" style="{{ $currentStatus === 'all' ? 'background: var(--accent-orange); color: var(--sand); border-color: var(--accent-orange);' : '' }}">
        الكل ({{ $statusCounts['all'] }})
    </a>
    <a href="{{ route('admin.runs.applications.index', [$run, 'status' => 'under_review']) }}" class="btn-secondary" style="{{ $currentStatus === 'under_review' ? 'background: var(--sand); color: var(--sand); border-color: var(--sand);' : '' }}">
        قيد الفرز ({{ $statusCounts['under_review'] }})
    </a>
    <a href="{{ route('admin.runs.applications.index', [$run, 'status' => 'accepted']) }}" class="btn-secondary" style="{{ $currentStatus === 'accepted' ? 'background: var(--success); color: var(--sand); border-color: var(--success);' : '' }}">
        المقبولون ({{ $statusCounts['accepted'] }})
    </a>
    <a href="{{ route('admin.runs.applications.index', [$run, 'status' => 'waitlisted']) }}" class="btn-secondary" style="{{ $currentStatus === 'waitlisted' ? 'background: var(--warning); color: var(--sand); border-color: var(--warning);' : '' }}">
        قائمة الانتظار ({{ $statusCounts['waitlisted'] }})
    </a>
    <a href="{{ route('admin.runs.applications.index', [$run, 'status' => 'rejected']) }}" class="btn-secondary" style="{{ $currentStatus === 'rejected' ? 'background: var(--danger); color: var(--sand); border-color: var(--danger);' : '' }}">
        المعتذر لهم ({{ $statusCounts['rejected'] }})
    </a>
</div>

<!-- Applications Table -->
<div class="card" style="padding: 0; overflow: hidden;">
    <div class="table-responsive">
        <table class="admin-table mobile-record-table" role="table" aria-label="طلبات التسجيل">
            <thead role="rowgroup">
                <tr role="row">
                    <th role="columnheader" scope="col">المتقدم / البيانات الأساسية</th>
                    <th role="columnheader" scope="col">الإجابات على نموذج التسجيل</th>
                    <th role="columnheader" scope="col">حالة القبول</th>
                    <th role="columnheader" scope="col">المقابلة</th>
                    <th role="columnheader" scope="col">حالة الإشعار</th>
                    <th role="columnheader" scope="col">الحضور / تيليجرام</th>
                    <th role="columnheader" scope="col" style="min-width: 220px;">القرار والإجراءات</th>
                </tr>
            </thead>
            <tbody role="rowgroup">
                @forelse($applications as $app)
                    <tr role="row">
                        <!-- Applicant Details -->
                        <td role="cell">
                            <span class="mobile-cell-label" aria-hidden="true">المتقدّم</span>
                            <strong style="color: var(--text-earth-dark); display: block; font-size: 0.95rem;">
                                {{ $app->student->full_name }}
                            </strong>
                            <div style="font-size: 0.8rem; color: var(--muted-stone);">
                                <x-icon name="mail" /> {{ $app->student->email }}
                                <br><x-icon name="globe" /> {{ $app->student->phone ?? '—' }}
                                @if(!empty($app->applicant_snapshot_json['city']))
                                    <br><x-icon name="globe" /> {{ $app->applicant_snapshot_json['city'] }}
                                @endif
                            </div>
                        </td>

                        <!-- Answers rendered against the exact historical form snapshot -->
                        <td role="cell" style="max-width: 280px;">
                            <span class="mobile-cell-label" aria-hidden="true">إجابات الطلب</span>
                            <details style="cursor: pointer; font-size: 0.85rem;">
                                <summary style="color: var(--accent-orange); font-weight: 700; user-select: none;">
                                    <x-icon name="book" /> عرض الإجابات (الإصدار v{{ $app->formVersion?->version_number ?? '1' }})
                                </summary>
                                <div style="background: var(--bg-sand-light); border: 1px solid var(--card-border); border-radius: 6px; padding: 0.75rem; margin-top: 0.5rem; max-height: 200px; overflow-y: auto;">
                                    @php
                                        $schemaQuestions = $app->formVersion->schema_snapshot_json['questions'] ?? [];
                                        $answers = $app->answers_json ?? $app->answers_payload_json ?? [];
                                    @endphp
                                    @forelse($schemaQuestions as $sq)
                                        @php
                                            $uid = $sq['question_uid'] ?? '';
                                            $val = $answers[$uid] ?? null;
                                        @endphp
                                        <div style="margin-bottom: 0.5rem; border-bottom: 1px dashed var(--card-border); padding-bottom: 0.35rem;">
                                            <div style="font-weight: 700; color: var(--text-earth-dark); font-size: 0.8rem;">
                                                {{ $sq['label_ar'] ?? $uid }}
                                            </div>
                                            <div style="color: var(--text-earth); font-size: 0.85rem;">
                                                @if(is_array($val))
                                                    {{ implode('، ', $val) }}
                                                @elseif(empty($val))
                                                    <span style="color: var(--muted-stone); font-style: italic;">لا توجد إجابة</span>
                                                @else
                                                    {{ $val }}
                                                @endif
                                            </div>
                                        </div>
                                    @empty
                                        <div style="color: var(--muted-stone); font-size: 0.8rem;">لا توجد أسئلة معرفة في هذا الإصدار.</div>
                                    @endforelse
                                </div>
                            </details>
                            <span style="font-size: 0.75rem; color: var(--muted-stone); display: block; margin-top: 0.25rem;">
                                قُدّم بتاريخ: {{ $app->created_at->format('Y-m-d H:i') }}
                            </span>
                        </td>

                        <!-- Status Badge -->
                        <td role="cell">
                            <span class="mobile-cell-label" aria-hidden="true">حالة القبول</span>
                            @if($app->status === 'accepted')
                                <span class="badge badge-accepted">مقبول</span>
                            @elseif($app->status === 'waitlisted')
                                <span class="badge badge-waitlisted">قائمة انتظار</span>
                            @elseif($app->status === 'under_review')
                                <span class="badge badge-under_review">قيد الفرز</span>
                            @elseif($app->status === 'rejected')
                                <span class="badge badge-rejected">معتذر له</span>
                            @else
                                <span class="badge" style="background: var(--surface-3);">{{ $app->status }}</span>
                            @endif
                        </td>

                        <!-- Interview Confirmed -->
                        <td role="cell" style="font-size: 0.85rem;">
                            <span class="mobile-cell-label" aria-hidden="true">المقابلة</span>
                            @if($app->interview_confirmed)
                                <span style="color: var(--success); font-weight: 700;"><x-icon name="check" /> أجرى المقابلة</span>
                            @else
                                <span style="color: var(--muted-stone);">لم تجرَ بعد</span>
                            @endif
                        </td>

                        <!-- Notification Delivery -->
                        <td role="cell" style="font-size: 0.8rem;">
                            <span class="mobile-cell-label" aria-hidden="true">الإشعار</span>
                            @php $d = $latestDeliveries->get($app->id); @endphp
                            @if($d)
                                <span>{{ $d->statusLabel() }}</span>
                                <div class="text-sm">إشعار #{{ $d->id }} · المحاولات: {{ $d->attempts_count }}</div>
                                @if($d->failureGuidance())
                                    <p class="text-sm">{{ $d->failureGuidance() }}</p>
                                @endif
                            @else
                                <span style="color: var(--muted-stone);">لم يُرسل بعد</span>
                            @endif
                        </td>

                        <!-- Attendance / Telegram -->
                        <td role="cell" style="font-size: 0.8rem;">
                            <span class="mobile-cell-label" aria-hidden="true">الحضور</span>
                            <div>
                                @if($app->attendance_status === 'confirmed_present')
                                    <span style="color: var(--success); font-weight: 700;"><x-icon name="check" /> حاضر ({{ $app->attendance_confirmed_at?->format('m-d') }})</span>
                                @else
                                    <span style="color: var(--muted-stone);">غير مسجل حضور</span>
                                @endif
                            </div>
                            <div>
                                @if($app->joined_telegram_group_at)
                                    <span style="color: var(--sand); font-weight: 700;"><x-icon name="arrow" /> منضم لتيليجرام</span>
                                @else
                                    <span style="color: var(--muted-stone);">لم ينضم</span>
                                @endif
                            </div>
                        </td>

                        <!-- Decision and Actions -->
                        <td role="cell">
                            <span class="mobile-cell-label" aria-hidden="true">القرار والإجراءات</span>
                            <!-- Decision Form -->
                            <form action="{{ route('admin.applications.decision', $app) }}" method="POST" style="margin-bottom: 0.5rem;">
                                @csrf
                                <div style="display: flex; flex-wrap: wrap; gap: 0.35rem; margin-bottom: 0.35rem;">
                                    <button type="submit" name="status" value="accepted" class="btn-success" style="padding: 0.3rem 0.5rem; font-size: 0.75rem;">
                                        قبول
                                    </button>
                                    <button type="submit" name="status" value="waitlisted" class="btn-secondary" style="padding: 0.3rem 0.5rem; font-size: 0.75rem; color: var(--warning);">
                                        انتظار
                                    </button>
                                    <button type="submit" name="status" value="rejected" class="btn-danger" style="padding: 0.3rem 0.5rem; font-size: 0.75rem;">
                                        اعتذار
                                    </button>
                                </div>
                                <div style="display: flex; align-items: center; gap: 0.4rem;">
                                    <input type="text" name="reason" placeholder="سبب القرار (اختياري)..." class="form-control" style="font-size: 0.75rem; padding: 0.25rem 0.4rem; height: 26px;">
                                    <label style="font-size: 0.75rem; white-space: nowrap; display: flex; align-items: center; gap: 2px; cursor: pointer;">
                                        <input type="checkbox" name="interview_confirmed" value="1" {{ $app->interview_confirmed ? 'checked' : '' }}>
                                        مقابلة
                                    </label>
                                </div>
                            </form>

                            <!-- Workshop Specific Fast Actions -->
                            @if($run->program->type === 'workshop')
                                <div style="display: flex; gap: 0.35rem; border-top: 1px dashed var(--card-border); padding-top: 0.4rem;">
                                    @if($app->attendance_status !== 'confirmed_present')
                                        <form action="{{ route('admin.applications.confirm-attendance', $app) }}" method="POST">
                                            @csrf
                                            <button type="submit" class="btn-secondary" style="font-size: 0.75rem; padding: 0.25rem 0.45rem;">
                                                تأكيد الحضور
                                            </button>
                                        </form>
                                    @endif

                                    @if($app->attendance_status === 'confirmed_present')
                                        <form action="{{ route('admin.applications.issue-certificate', $app) }}" method="POST">
                                            @csrf
                                            <button type="submit" class="btn-cta" style="font-size: 0.75rem; padding: 0.25rem 0.45rem;">
                                                إصدار الشهادة
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            @endif

                            @if($run->program->type === 'bootcamp' && $app->status === 'accepted')
                                <div style="display: flex; gap: 0.35rem; border-top: 1px dashed var(--card-border); padding-top: 0.4rem; margin-top: 0.4rem;">
                                    <form action="{{ route('admin.applications.enroll-and-activate', $app) }}" method="POST">
                                        @csrf
                                        <button type="submit" class="btn-cta" style="font-size: 0.75rem; padding: 0.25rem 0.45rem;">
                                            {{ $app->enrollment ? 'إعادة إرسال رابط التفعيل' : 'تسجيل في المعسكر وتفعيل حساب الطالب' }}
                                        </button>
                                    </form>
                                </div>
                            @endif

                            <div style="display: flex; gap: 0.35rem; border-top: 1px dashed var(--card-border); padding-top: 0.4rem; margin-top: 0.4rem;">
                                <form action="{{ route('admin.applications.destroy', $app) }}" method="POST" onsubmit="return confirm('هل أنت متأكد من حذف هذا الطلب وبياناته المرتبطة؟');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn-danger" style="font-size: 0.72rem; padding: 0.2rem 0.45rem;">
                                        حذف الطلب
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr role="row">
                        <td role="cell" colspan="7" style="text-align: center; padding: 3rem; color: var(--muted-stone);">
                            لا توجد طلبات متطابقة مع التصفية الحالية.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if($applications->hasPages())
        <div style="padding: 1rem; border-top: 1px solid var(--card-border);">
            {{ $applications->links() }}
        </div>
    @endif
</div>
@endsection
