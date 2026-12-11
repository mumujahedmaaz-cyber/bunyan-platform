@extends('layouts.admin')
@section('title', 'الإرشاد — بُنيان')
@section('header_title', $run->cohort_title ?? 'معسكراتي للإرشاد')

@section('content')
@if(isset($runs))
    <ul class="card">
        @forelse($runs as $assigned)
            <li><a href="{{ route('admin.mentor.show', $assigned) }}">{{ $assigned->cohort_title }}</a></li>
        @empty
            <li>لم تُسند إليك معسكرات بعد.</li>
        @endforelse
    </ul>
    {{ $runs->links() }}
@else
    <a href="{{ route('admin.mentor.index') }}">العودة إلى معسكراتي</a>
    <section class="card">
        <h2>تقدّم الطلاب</h2>
        <ul>
            @forelse($enrollments as $enrollment)
                <li>{{ $enrollment->application?->student?->full_name }} — {{ $enrollment->currentStage?->title ?? 'بانتظار بدء المرحلة' }}</li>
            @empty
                <li>لا يوجد طلاب مسجّلون بعد.</li>
            @endforelse
        </ul>
        {{ $enrollments->links() }}
    </section>
    <section class="card">
        <h2>تسليمات تحتاج مراجعة</h2>
        @forelse($submissions as $submission)
            <form method="POST" action="{{ route('admin.bootcamp.submissions.review', $submission) }}" class="card">
                @csrf
                <p>{{ $submission->enrollment?->application?->student?->full_name }} — {{ $submission->task?->title }}</p>
                @if($submission->github_repo_url && in_array(parse_url($submission->github_repo_url, PHP_URL_SCHEME), ['http', 'https'], true))
                    <p><a href="{{ $submission->github_repo_url }}" rel="noreferrer">افتح التسليم</a></p>
                @endif
                <p>{{ $submission->explanation_text }}</p>
                <label for="review-{{ $submission->id }}">القرار</label>
                <select id="review-{{ $submission->id }}" name="decision_status" class="form-control">
                    <option value="approved">مقبول</option>
                    <option value="approved_distinction">مقبول بامتياز</option>
                    <option value="changes_requested">يحتاج تعديلاً</option>
                </select>
                <label for="feedback-{{ $submission->id }}">ملاحظات للطالب</label>
                <textarea id="feedback-{{ $submission->id }}" name="feedback_text" class="form-control"></textarea>
                <button class="btn-primary">حفظ المراجعة</button>
            </form>
        @empty
            <p>لا توجد تسليمات تنتظر المراجعة.</p>
        @endforelse
        {{ $submissions->links() }}
    </section>
    <section class="card">
        <h2>طلاب طلبوا المساعدة</h2>
        @forelse($blockers as $blocker)
            <form method="POST" action="{{ route('admin.bootcamp.daily-logs.resolve-blocker', $blocker) }}" class="card">
                @csrf
                <p>{{ $blocker->enrollment?->application?->student?->full_name }} — {{ $blocker->blocker_details }}</p>
                <button class="btn-secondary" name="blocker_status" value="in_progress">قيد المتابعة</button>
                <button class="btn-primary" name="blocker_status" value="resolved">تم الحل</button>
            </form>
        @empty
            <p>لا توجد طلبات مساعدة مفتوحة.</p>
        @endforelse
        {{ $blockers->links() }}
    </section>
@endif
@endsection
