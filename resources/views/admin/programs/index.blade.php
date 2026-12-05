@extends('layouts.admin')

@section('title', 'دليل البرامج التدريبية — لوحة تحكم بنيان')
@section('header_title', 'دليل البرامج التدريبية والمعسكرات')

@section('page_description', 'ابدأ بالبرامج المسجلة، وافتح نموذج الإضافة عندما تحتاج إلى إطلاق تجربة جديدة.')

@section('content')
<div class="record-layout">
    <!-- Create Program Form -->
    <details class="card create-panel" @if($errors->any()) open @endif><summary>إضافة برنامج جديد</summary>

        <form action="{{ route('admin.programs.store') }}" method="POST">
            @csrf
            <div style="margin-bottom: 1rem;">
                <label style="display: block; font-weight: 700; margin-bottom: 0.35rem; font-size: 0.85rem;">عنوان البرنامج *</label>
                <input type="text" name="title" class="form-control" value="{{ old('title') }}" required placeholder="مثال: معسكر هندسة البرمجيات المتكامل">
            </div>

            <div style="margin-bottom: 1rem;">
                <label style="display: block; font-weight: 700; margin-bottom: 0.35rem; font-size: 0.85rem;">نوع البرنامج *</label>
                <select name="type" class="form-control" required>
                    <option value="bootcamp" {{ old('type') === 'bootcamp' ? 'selected' : '' }}>معسكر تدريبي (Bootcamp)</option>
                    <option value="workshop" {{ old('type') === 'workshop' ? 'selected' : '' }}>ورشة عمل تخصصية (Workshop)</option>
                </select>
            </div>

            <div style="margin-bottom: 1rem;">
                <label style="display: block; font-weight: 700; margin-bottom: 0.35rem; font-size: 0.85rem;">المسار</label>
                <input type="text" name="slug" class="form-control" value="{{ old('slug') }}" placeholder="مثال: fullstack-software-engineering (اختياري)">
                <small style="color: var(--muted-stone); font-size: 0.75rem; display: block; margin-top: 0.25rem;">يُترك فارغاً للتوليد التلقائي بناءً على عنوان البرنامج</small>
            </div>

            <div style="margin-bottom: 1rem;">
                <label style="display: block; font-weight: 700; margin-bottom: 0.35rem; font-size: 0.85rem;">الوصف الموجز *</label>
                <textarea name="short_description" class="form-control" rows="2" required placeholder="ملخص سريع للبرنامج يظهر في البطاقات...">{{ old('short_description') }}</textarea>
            </div>

            <div style="margin-bottom: 1rem;">
                <label style="display: block; font-weight: 700; margin-bottom: 0.35rem; font-size: 0.85rem;">المحتوى الكامل والتفاصيل *</label>
                <textarea name="full_content" class="form-control" rows="4" required placeholder="شرح كامل للبرنامج، المخرجات، والمتطلبات...">{{ old('full_content') }}</textarea>
            </div>

            <div style="margin-bottom: 1.5rem;">
                <label style="display: flex; align-items: center; gap: 0.5rem; font-weight: 700; font-size: 0.85rem; cursor: pointer;">
                    <input type="checkbox" name="is_published_on_catalog" value="1" {{ old('is_published_on_catalog', true) ? 'checked' : '' }}>
                    نشر البرنامج وإظهاره في الدليل العام
                </label>
            </div>

            <button type="submit" class="btn-cta" style="width: 100%; justify-content: center;">
                حفظ البرنامج الجديد
            </button>
        </form>
    </details>
    <!-- Programs List -->
    <div class="card">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.25rem;">
            <h2 class="card-title" style="margin-bottom: 0;">البرامج المسجلة ({{ $programs->count() }})</h2>
        </div>

        <div class="table-responsive">
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>البرنامج</th>
                        <th>النوع</th>
                        <th>المسار</th>
                        <th>الدفعات</th>
                        <th>الحالة</th>
                        <th>تاريخ الإنشاء</th>
                        <th>إجراءات</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($programs as $prog)
                        <tr>
                            <td>
                                <strong style="color: var(--text-earth-dark); display: block;">{{ $prog->title }}</strong>
                                <span style="font-size: 0.8rem; color: var(--muted-stone);">{{ Str::limit($prog->short_description, 50) }}</span>
                            </td>
                            <td>
                                @if($prog->type === 'bootcamp')
                                    <span class="badge" style="background: var(--surface-3); color: var(--sand);">معسكر تدريبي</span>
                                @else
                                    <span class="badge" style="background: var(--warning-bg); color: var(--warning);">ورشة عمل</span>
                                @endif
                            </td>
                            <td>
                                <span style="color: var(--text-earth); font-size: 0.9rem;">
                                    {{ $prog->slug }}
                                </span>
                            </td>
                            <td>
                                <a href="{{ route('admin.runs.index') }}" style="font-weight: 700; color: var(--accent-orange); text-decoration: underline;">
                                    {{ $prog->runs_count }} دفعة
                                </a>
                            </td>
                            <td>
                                @if($prog->is_published_on_catalog)
                                    <span class="badge badge-active">معروض بالدليل</span>
                                @else
                                    <span class="badge" style="background: var(--surface-3); color: var(--secondary-text);">مخفي</span>
                                @endif
                            </td>
                            <td style="font-size: 0.8rem; color: var(--muted-stone);">
                                {{ $prog->created_at->format('Y-m-d') }}
                            </td>
                            <td>
                                <form action="{{ route('admin.programs.destroy', $prog) }}" method="POST" onsubmit="return confirm('هل أنت متأكد من حذف هذا البرنامج نهائياً؟');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn-danger" style="font-size: 0.78rem; padding: 0.25rem 0.6rem;">حذف</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" style="text-align: center; padding: 2rem; color: var(--muted-stone);">
                                لا توجد برامج مسجلة حتى الآن.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>


</div>
@endsection
