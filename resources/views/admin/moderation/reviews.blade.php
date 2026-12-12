@extends('layouts.admin')

@section('title', 'مراجعة واعتماد تقييمات الطلاب — لوحة تحكم بنيان')
@section('header_title', 'مراجعة واعتماد تقييمات وتجارب الطلاب')

@section('content')
<div class="card" style="padding: 0; overflow: hidden;">
    <div style="padding: 1.25rem; border-bottom: 1px solid var(--card-border); display: flex; justify-content: space-between; align-items: center;">
        <h2 class="card-title" style="margin-bottom: 0;">سجل التقييمات ({{ $reviews->total() }})</h2>
        <div style="display: flex; gap: 0.5rem;">
            <a href="{{ route('admin.reviews.index') }}" class="btn-secondary" style="{{ !request('status') ? 'background: var(--accent-orange); color: var(--sand);' : '' }}">الكل</a>
            <a href="{{ route('admin.reviews.index', ['status' => 'pending']) }}" class="btn-secondary" style="{{ request('status') === 'pending' ? 'background: var(--warning); color: var(--sand);' : '' }}">قيد المراجعة</a>
            <a href="{{ route('admin.reviews.index', ['status' => 'approved']) }}" class="btn-secondary" style="{{ request('status') === 'approved' ? 'background: var(--success); color: var(--sand);' : '' }}">المعتمدة</a>
            <a href="{{ route('admin.reviews.index', ['status' => 'rejected']) }}" class="btn-secondary" style="{{ request('status') === 'rejected' ? 'background: var(--danger); color: var(--sand);' : '' }}">المرفوضة</a>
        </div>
    </div>

    <div class="table-responsive">
        <table class="admin-table">
            <thead>
                <tr>
                    <th>الطالب / البرنامج</th>
                    <th>التقييم</th>
                    <th>نص المراجعة والشهادة</th>
                    <th>الحالة</th>
                    <th>تثبيت بالرئيسية</th>
                    <th>الإجراء والتحديث</th>
                </tr>
            </thead>
            <tbody>
                @forelse($reviews as $rev)
                    <tr>
                        <td>
                            <strong style="color: var(--text-earth-dark); display: block;">{{ $rev->student->full_name }}</strong>
                            <span style="font-size: 0.8rem; color: var(--muted-stone);">
                                {{ $rev->programRun->cohort_title }}
                            </span>
                            <div style="font-size: 0.75rem; color: var(--muted-stone);">
                                {{ $rev->created_at->format('Y-m-d H:i') }}
                            </div>
                        </td>

                        <td style="white-space: nowrap;">
                            <span style="color: var(--warning); font-size: 1rem; font-weight: 800;">
                                {{ str_repeat('★', $rev->rating) }}{{ str_repeat('☆', 5 - $rev->rating) }}
                            </span>
                            <span style="font-size: 0.8rem; color: var(--muted-stone);">({{ $rev->rating }}/5)</span>
                        </td>

                        <td style="max-width: 380px;">
                            <blockquote style="background: var(--bg-sand-light); border-right: 3px solid var(--accent-orange); padding: 0.6rem 0.8rem; border-radius: 4px; font-size: 0.85rem; color: var(--text-earth);">
                                "{{ $rev->comment }}"
                            </blockquote>
                        </td>

                        <td>
                            @if($rev->moderation_status === 'approved')
                                <span class="badge badge-accepted">معتمد للنشر</span>
                            @elseif($rev->moderation_status === 'pending')
                                <span class="badge badge-waitlisted">قيد المراجعة</span>
                            @elseif($rev->moderation_status === 'rejected')
                                <span class="badge badge-rejected">مرفوض</span>
                            @else
                                <span class="badge" style="background: var(--surface-3); color: var(--secondary-text);">مخفي</span>
                            @endif
                        </td>

                        <td>
                            @if($rev->is_featured_on_home)
                                <span class="badge" style="background: var(--warning-bg); color: var(--warning); border: 1px solid var(--warning);">
                                    <x-icon name="star" /> يظهر بالرئيسية
                                </span>
                            @else
                                <span style="font-size: 0.8rem; color: var(--muted-stone);">لا</span>
                            @endif
                        </td>

                        <td>
                            <form action="{{ route('admin.reviews.update', $rev) }}" method="POST" style="display: flex; flex-direction: column; gap: 0.35rem;">
                                @csrf
                                @method('PATCH')
                                <div style="display: flex; gap: 0.35rem;">
                                    <select name="moderation_status" class="form-control" style="font-size: 0.8rem; padding: 0.25rem 0.4rem; height: 30px;">
                                        <option value="approved" {{ $rev->moderation_status === 'approved' ? 'selected' : '' }}>اعتماد (نشر)</option>
                                        <option value="pending" {{ $rev->moderation_status === 'pending' ? 'selected' : '' }}>قيد الانتظار</option>
                                        <option value="rejected" {{ $rev->moderation_status === 'rejected' ? 'selected' : '' }}>رفض</option>
                                        <option value="hidden" {{ $rev->moderation_status === 'hidden' ? 'selected' : '' }}>إخفاء</option>
                                    </select>
                                    <button type="submit" class="btn-secondary" style="font-size: 0.75rem; padding: 0.25rem 0.5rem; height: 30px;">
                                        حفظ
                                    </button>
                                </div>
                                <label style="font-size: 0.75rem; display: flex; align-items: center; gap: 0.35rem; cursor: pointer; color: var(--text-earth-dark);">
                                    <input type="hidden" name="is_featured_on_home" value="0">
                                    <input type="checkbox" name="is_featured_on_home" value="1" {{ $rev->is_featured_on_home ? 'checked' : '' }}>
                                    تثبيت في بطاقات الصفحة الرئيسية
                                </label>
                            </form>
                            <form action="{{ route('admin.reviews.destroy', $rev) }}" method="POST" onsubmit="return confirm('هل أنت متأكد من حذف هذا التقييم؟');" style="margin-top: 0.4rem;">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn-danger" style="font-size: 0.75rem; padding: 0.2rem 0.5rem;">
                                    حذف التقييم
                                </button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" style="text-align: center; padding: 3rem; color: var(--muted-stone);">
                            لا توجد تقييمات مسجلة بهذه التصفية.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if($reviews->hasPages())
        <div style="padding: 1rem; border-top: 1px solid var(--card-border);">
            {{ $reviews->links() }}
        </div>
    @endif
</div>
@endsection
