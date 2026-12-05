@extends('layouts.admin')

@section('title', 'طلبات الانضمام والشراكة — لوحة تحكم بنيان')
@section('header_title', 'طلبات الانضمام، التطوع، والشراكة المجتمعية')

@section('content')
<div class="card" style="padding: 0; overflow: hidden;">
    <div style="padding: 1.25rem; border-bottom: 1px solid var(--card-border); display: flex; justify-content: space-between; align-items: center;">
        <h2 class="card-title" style="margin-bottom: 0;">سجل طلبات التواصل ({{ $inquiries->total() }})</h2>
        <div style="display: flex; gap: 0.5rem;">
            <a href="{{ route('admin.inquiries.index') }}" class="btn-secondary" style="{{ !request('status') ? 'background: var(--accent-orange); color: var(--sand);' : '' }}">الكل</a>
            <a href="{{ route('admin.inquiries.index', ['status' => 'new']) }}" class="btn-secondary" style="{{ request('status') === 'new' ? 'background: var(--sand); color: var(--sand);' : '' }}">جديد</a>
            <a href="{{ route('admin.inquiries.index', ['status' => 'under_review']) }}" class="btn-secondary" style="{{ request('status') === 'under_review' ? 'background: var(--warning); color: var(--sand);' : '' }}">قيد المراجعة</a>
            <a href="{{ route('admin.inquiries.index', ['status' => 'contacted']) }}" class="btn-secondary" style="{{ request('status') === 'contacted' ? 'background: var(--sand); color: var(--sand);' : '' }}">تم التواصل</a>
            <a href="{{ route('admin.inquiries.index', ['status' => 'accepted_onboarded']) }}" class="btn-secondary" style="{{ request('status') === 'accepted_onboarded' ? 'background: var(--success); color: var(--sand);' : '' }}">تم القبول</a>
        </div>
    </div>

    <div class="table-responsive">
        <table class="admin-table">
            <thead>
                <tr>
                    <th>المرسل / نوع الطلب</th>
                    <th>بيانات الاتصال</th>
                    <th>نص الرسالة / المقترح</th>
                    <th>الحالة الحالية</th>
                    <th>المسؤول والملاحظات الداخلية</th>
                    <th>تحديث</th>
                </tr>
            </thead>
            <tbody>
                @forelse($inquiries as $inq)
                    <tr>
                        <td>
                            <strong style="color: var(--text-earth-dark); display: block;">{{ $inq->full_name }}</strong>
                            @if($inq->inquiry_type === 'volunteer')
                                <span class="badge" style="background: var(--success-bg); color: var(--success);">تطوع وإشراف</span>
                            @elseif($inq->inquiry_type === 'mentor')
                                <span class="badge" style="background: var(--surface-3); color: var(--sand);">إرشاد وتدريب</span>
                            @elseif($inq->inquiry_type === 'sponsor' || $inq->inquiry_type === 'partner')
                                <span class="badge" style="background: var(--warning-bg); color: var(--warning);">رعاية وشراكة</span>
                            @else
                                <span class="badge" style="background: var(--surface-3); color: var(--secondary-text);">عام</span>
                            @endif
                            <div style="font-size: 0.75rem; color: var(--muted-stone); margin-top: 0.25rem;">
                                {{ $inq->created_at->format('Y-m-d H:i') }}
                            </div>
                        </td>

                        <td style="font-size: 0.85rem;">
                            <div><x-icon name="mail" /> {{ $inq->email }}</div>
                            <div><x-icon name="globe" /> {{ $inq->phone_or_telegram ?? '—' }}</div>
                            @if($inq->organization_name)
                                <div style="color: var(--muted-stone); font-size: 0.8rem;"><x-icon name="layers" /> {{ $inq->organization_name }}</div>
                            @endif
                        </td>

                        <td style="max-width: 320px;">
                            <div style="background: var(--bg-sand-light); border: 1px solid var(--card-border); padding: 0.6rem; border-radius: 6px; font-size: 0.85rem; max-height: 120px; overflow-y: auto;">
                                {{ $inq->message_or_proposal }}
                            </div>
                        </td>

                        <td>
                            @if($inq->status === 'new')
                                <span class="badge badge-under_review">طلب جديد</span>
                            @elseif($inq->status === 'under_review')
                                <span class="badge badge-waitlisted">قيد المراجعة</span>
                            @elseif($inq->status === 'contacted')
                                <span class="badge" style="background: var(--surface-3); color: var(--sand);">تم التواصل</span>
                            @elseif($inq->status === 'accepted_onboarded')
                                <span class="badge badge-accepted">تم القبول والضم</span>
                            @elseif($inq->status === 'declined')
                                <span class="badge badge-rejected">اعتذار</span>
                            @else
                                <span class="badge" style="background: var(--surface-3); color: var(--secondary-text);">مؤرشف</span>
                            @endif
                        </td>

                        <td colspan="2">
                            <form action="{{ route('admin.inquiries.update', $inq) }}" method="POST" style="display: flex; flex-direction: column; gap: 0.35rem; min-width: 200px;">
                                @csrf
                                @method('PATCH')
                                <div style="display: flex; gap: 0.35rem;">
                                    <select name="status" class="form-control" style="font-size: 0.8rem; padding: 0.25rem 0.4rem; height: 30px;">
                                        <option value="new" {{ $inq->status === 'new' ? 'selected' : '' }}>جديد</option>
                                        <option value="under_review" {{ $inq->status === 'under_review' ? 'selected' : '' }}>قيد المراجعة</option>
                                        <option value="contacted" {{ $inq->status === 'contacted' ? 'selected' : '' }}>تم التواصل</option>
                                        <option value="accepted_onboarded" {{ $inq->status === 'accepted_onboarded' ? 'selected' : '' }}>تم القبول</option>
                                        <option value="declined" {{ $inq->status === 'declined' ? 'selected' : '' }}>اعتذار</option>
                                        <option value="archived" {{ $inq->status === 'archived' ? 'selected' : '' }}>أرشفة</option>
                                    </select>

                                    <select name="assigned_to" class="form-control" style="font-size: 0.8rem; padding: 0.25rem 0.4rem; height: 30px;">
                                        <option value="">— غير معين —</option>
                                        @foreach($assignees as $assignee)
                                            <option value="{{ $assignee->id }}" {{ $inq->assigned_to == $assignee->id ? 'selected' : '' }}>
                                                {{ $assignee->name }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>

                                <textarea name="internal_notes" placeholder="ملاحظات المتابعة الداخلية للمتطوعين..." class="form-control" rows="2" style="font-size: 0.75rem; padding: 0.3rem;">{{ $inq->internal_notes }}</textarea>

                                <button type="submit" class="btn-secondary" style="font-size: 0.75rem; padding: 0.25rem 0.5rem; justify-content: center;">
                                    تحديث الحالة والملاحظات
                                </button>
                            </form>
                            <form action="{{ route('admin.inquiries.destroy', $inq) }}" method="POST" onsubmit="return confirm('هل أنت متأكد من حذف هذا الاستفسار؟');" style="margin-top: 0.35rem;">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn-danger" style="font-size: 0.75rem; padding: 0.2rem 0.5rem; width: 100%; justify-content: center;">
                                    حذف
                                </button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" style="text-align: center; padding: 3rem; color: var(--muted-stone);">
                            لا توجد طلبات شراكة أو انضمام بهذه التصفية.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if($inquiries->hasPages())
        <div style="padding: 1rem; border-top: 1px solid var(--card-border);">
            {{ $inquiries->links() }}
        </div>
    @endif
</div>
@endsection
