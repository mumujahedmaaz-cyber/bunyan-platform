@extends('layouts.admin')

@section('title', 'الدفعات التشغيلية — لوحة تحكم بنيان')
@section('header_title', 'الدفعات التشغيلية والمعسكرات الجارية')

@section('page_description', 'تابع التسجيل والمقاعد والطلبات، وانتقل مباشرة إلى غرفة عمليات كل دفعة.')

@section('content')
<div class="record-layout">
    <!-- Create Run Form -->
    <details class="card create-panel" @if($errors->any()) open @endif><summary>إنشاء دفعة تشغيلية جديدة</summary>

        <form action="{{ route('admin.runs.store') }}" method="POST">
            @csrf
            <div style="margin-bottom: 1rem;">
                <label style="display: block; font-weight: 700; margin-bottom: 0.35rem; font-size: 0.85rem;">البرنامج التدريبي الأساسي *</label>
                <select name="program_id" class="form-control" required>
                    <option value="">— اختر البرنامج —</option>
                    @foreach($programs as $prog)
                        <option value="{{ $prog->id }}" {{ old('program_id') == $prog->id ? 'selected' : '' }}>
                            {{ $prog->title }} ({{ $prog->type === 'bootcamp' ? 'معسكر' : 'ورشة' }})
                        </option>
                    @endforeach
                </select>
            </div>

            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 0.75rem; margin-bottom: 1rem;">
                <div>
                    <label style="display: block; font-weight: 700; margin-bottom: 0.35rem; font-size: 0.85rem;">رمز الدفعة *</label>
                    <input type="text" name="run_code" class="form-control" value="{{ old('run_code') }}" required placeholder="SE-B1-2026">
                </div>
                <div>
                    <label style="display: block; font-weight: 700; margin-bottom: 0.35rem; font-size: 0.85rem;">المقاعد المتاحة</label>
                    <input type="number" name="capacity_limit" class="form-control" value="{{ old('capacity_limit', 30) }}" min="1">
                </div>
            </div>

            <div style="margin-bottom: 1rem;">
                <label style="display: block; font-weight: 700; margin-bottom: 0.35rem; font-size: 0.85rem;">عنوان الدفعة *</label>
                <input type="text" name="cohort_title" class="form-control" value="{{ old('cohort_title') }}" required placeholder="معسكر هندسة البرمجيات — الدفعة الأولى">
            </div>
        <div><label for="index-participant_requirements">لمن البرنامج وما متطلبات المشاركة؟</label><textarea id="index-participant_requirements" name="participant_requirements" maxlength="1500" class="form-control">{{ old('participant_requirements') }}</textarea></div>
        <div><label for="index-time_commitment">الوقت المطلوب من المشارك</label><textarea id="index-time_commitment" name="time_commitment" maxlength="500" class="form-control">{{ old('time_commitment') }}</textarea></div>

            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 0.75rem; margin-bottom: 1rem;">
                <div>
                    <label style="display: block; font-weight: 700; margin-bottom: 0.35rem; font-size: 0.85rem;">حالة النشر *</label>
                    <select name="status" class="form-control" required>
                        <option value="draft" {{ old('status') === 'draft' ? 'selected' : '' }}>مسودة</option>
                        <option value="registration_open" {{ old('status') === 'registration_open' ? 'selected' : '' }}>التسجيل مفتوح</option>
                        <option value="registration_closed" {{ old('status') === 'registration_closed' ? 'selected' : '' }}>التسجيل مغلق</option>
                        <option value="ongoing" {{ old('status') === 'ongoing' ? 'selected' : '' }}>قيد التنفيذ</option>
                        <option value="completed" {{ old('status') === 'completed' ? 'selected' : '' }}>مكتملة</option>
                    </select>
                </div>
                <div>
                    <label style="display: block; font-weight: 700; margin-bottom: 0.35rem; font-size: 0.85rem;">المدرب / المشرف</label>
                    <input type="text" name="instructor_or_lead_name" class="form-control" value="{{ old('instructor_or_lead_name') }}" placeholder="اسم المدرب أو قائد المعسكر">
                </div>
            </div>

            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 0.75rem; margin-bottom: 1rem;">
                <div>
                    <label style="display: block; font-weight: 700; margin-bottom: 0.35rem; font-size: 0.85rem;">بدء التسجيل</label>
                    <input type="datetime-local" name="registration_starts_at" class="form-control" value="{{ old('registration_starts_at') }}">
                </div>
                <div>
                    <label style="display: block; font-weight: 700; margin-bottom: 0.35rem; font-size: 0.85rem;">إغلاق التسجيل</label>
                    <input type="datetime-local" name="registration_ends_at" class="form-control" value="{{ old('registration_ends_at') }}">
                </div>
            </div>

            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 0.75rem; margin-bottom: 1rem;">
                <div>
                    <label style="display: block; font-weight: 700; margin-bottom: 0.35rem; font-size: 0.85rem;">تاريخ الانطلاق</label>
                    <input type="datetime-local" name="starts_at" class="form-control" value="{{ old('starts_at') }}">
                </div>
                <div>
                    <label style="display: block; font-weight: 700; margin-bottom: 0.35rem; font-size: 0.85rem;">تاريخ الانتهاء</label>
                    <input type="datetime-local" name="ends_at" class="form-control" value="{{ old('ends_at') }}">
                </div>
            </div>

            <div style="margin-bottom: 1rem;">
                <label style="display: block; font-weight: 700; margin-bottom: 0.35rem; font-size: 0.85rem;">رابط البث المباشر (Google Meet / Zoom)</label>
                <input type="url" name="live_meeting_url" class="form-control" value="{{ old('live_meeting_url') }}" placeholder="https://meet.google.com/...">
            </div>

            <div style="margin-bottom: 1.5rem;">
                <label style="display: block; font-weight: 700; margin-bottom: 0.35rem; font-size: 0.85rem;">رابط التسجيلات المسجلة</label>
                <input type="url" name="recorded_video_url" class="form-control" value="{{ old('recorded_video_url') }}" placeholder="https://youtube.com/playlist?...">
            </div>

            <button type="submit" class="btn-cta" style="width: 100%; justify-content: center;">
                إنشاء الدفعة التشغيلية
            </button>
        </form>
    </details>
    <!-- Runs List -->
    <div class="card">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.25rem;">
            <h2 class="card-title" style="margin-bottom: 0;">قائمة الدفعات ({{ $runs->count() }})</h2>
        </div>

        <div class="table-responsive">
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>الدفعة / الرمز</th>
                        <th>البرنامج التابع</th>
                        <th>الحالة</th>
                        <th>فترة التسجيل</th>
                        <th>المقاعد</th>
                        <th>الطلبات</th>
                        <th>إجراءات</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($runs as $run)
                        <tr>
                            <td>
                                <strong style="color: var(--text-earth-dark); display: block;">{{ $run->cohort_title }}</strong>
                                <span style="font-size: 0.8rem; color: var(--accent-orange); font-weight: 700;">{{ $run->run_code }}</span>
                            </td>
                            <td style="font-size: 0.85rem;">
                                {{ $run->program->title }}
                            </td>
                            <td>
                                @if($run->status === 'registration_open')
                                    <span class="badge" style="background: var(--success-bg); color: var(--success);">التسجيل مفتوح</span>
                                @elseif($run->status === 'draft')
                                    <span class="badge" style="background: var(--warning-bg); color: var(--warning);">مسودة</span>
                                @elseif($run->status === 'ongoing')
                                    <span class="badge" style="background: var(--surface-3); color: var(--sand);">جارية التنفيذ</span>
                                @elseif($run->status === 'completed')
                                    <span class="badge" style="background: var(--surface-3); color: var(--sand);">مكتملة</span>
                                @else
                                    <span class="badge" style="background: var(--surface-3); color: var(--secondary-text);">{{ $run->status }}</span>
                                @endif
                            </td>
                            <td style="font-size: 0.8rem; color: var(--muted-stone);">
                                {{ $run->registration_starts_at?->format('Y-m-d') }}
                                <br>إلى {{ $run->registration_ends_at?->format('Y-m-d') }}
                            </td>
                            <td style="font-weight: 700;">
                                {{ $run->capacity_limit ?? 'غير محدد' }}
                            </td>
                            <td>
                                <a href="{{ route('admin.runs.applications.index', $run) }}" style="color: var(--accent-orange); font-weight: 700; text-decoration: underline;">
                                    {{ $run->applications_count }} طلب
                                </a>
                            </td>
                            <td>
                                <div style="display: flex; gap: 0.4rem; flex-wrap: wrap;">
                                    <a href="{{ route('admin.runs.show', $run) }}" class="btn-secondary" style="font-size: 0.8rem; padding: 0.3rem 0.6rem;">
                                        غرفة العمليات &larr;
                                    </a>
                                    <form action="{{ route('admin.runs.destroy', $run) }}" method="POST" onsubmit="return confirm('هل أنت متأكد من حذف الدفعة وكافة طلباتها وبياناتها (في حال عدم وجود شهادات صادرة)؟');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn-danger" style="font-size: 0.8rem; padding: 0.3rem 0.6rem;">حذف</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" style="text-align: center; padding: 2rem; color: var(--muted-stone);">
                                لا توجد دفعات تشغيلية مسجلة بعد.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>


</div>
@endsection
