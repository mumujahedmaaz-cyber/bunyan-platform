@extends('layouts.admin')

@section('title', 'إدارة الشهادات الموثقة — لوحة تحكم بنيان')
@section('header_title', 'إدارة الشهادات الموثقة وإبطالها')

@section('content')
<div class="card" style="padding: 0; overflow: hidden;">
    <div style="padding: 1.25rem; border-bottom: 1px solid var(--card-border); display: flex; justify-content: space-between; align-items: center;">
        <h2 class="card-title" style="margin-bottom: 0;">سجل الشهادات الرقمية الصادرة ({{ $certificates->total() }})</h2>
        <div style="display: flex; gap: 0.5rem;">
            <a href="{{ route('admin.certificates.index') }}" class="btn-secondary" style="{{ !request('status') ? 'background: var(--accent-orange); color: var(--sand);' : '' }}">الكل</a>
            <a href="{{ route('admin.certificates.index', ['status' => 'active']) }}" class="btn-secondary" style="{{ request('status') === 'active' ? 'background: var(--success); color: var(--sand);' : '' }}">سارية المفعول</a>
            <a href="{{ route('admin.certificates.index', ['status' => 'revoked']) }}" class="btn-secondary" style="{{ request('status') === 'revoked' ? 'background: var(--danger); color: var(--sand);' : '' }}">المبطلة</a>
        </div>
    </div>

    <div class="table-responsive">
        <table class="admin-table">
            <thead>
                <tr>
                    <th>كود الشهادة الفريد</th>
                    <th>الطالب الحاصل على الشهادة</th>
                    <th>البرنامج والدفعة</th>
                    <th>تاريخ الإصدار</th>
                    <th>الحالة الحالية</th>
                    <th>سبب الإبطال (إن وجد)</th>
                    <th>الإجراءات والتحكم</th>
                </tr>
            </thead>
            <tbody>
                @forelse($certificates as $cert)
                    <tr>
                        <td>
                            <code style="font-weight: 800; font-size: 0.9rem; color: var(--accent-orange); background: var(--bg-sand-light); padding: 4px 8px; border-radius: 4px;">
                                {{ $cert->verification_code }}
                            </code>
                            <div style="margin-top: 0.35rem;">
                                <a href="{{ route('public.certificates.verify', ['verificationCode' => $cert->verification_code]) }}" target="_blank" style="font-size: 0.75rem; color: var(--sand); text-decoration: underline;">
                                    <x-icon name="search" /> معاينة صفحة التحقق &rarr;
                                </a>
                            </div>
                        </td>

                        <td>
                            <strong style="color: var(--text-earth-dark); display: block;">{{ $cert->student->full_name }}</strong>
                            <span style="font-size: 0.8rem; color: var(--muted-stone);">{{ $cert->student->email }}</span>
                        </td>

                        <td style="font-size: 0.85rem;">
                            <strong>{{ $cert->programRun->cohort_title }}</strong>
                            <div style="color: var(--muted-stone); font-size: 0.75rem;">{{ $cert->programRun->run_code }}</div>
                        </td>

                        <td style="font-size: 0.8rem; color: var(--muted-stone);">
                            {{ $cert->issued_at?->format('Y-m-d H:i') ?? $cert->created_at->format('Y-m-d H:i') }}
                        </td>

                        <td>
                            @if($cert->status === 'active')
                                <span class="badge badge-accepted">سارية وموثقة</span>
                            @else
                                <span class="badge badge-revoked">مبطلة وملغاة</span>
                            @endif
                        </td>

                        <td style="max-width: 250px; font-size: 0.8rem;">
                            @if($cert->revocation_reason)
                                <div style="color: var(--danger);">
                                    <x-icon name="alert" /> {{ $cert->revocation_reason }}
                                    <div style="font-size: 0.75rem; color: var(--muted-stone);">بتاريخ: {{ $cert->revoked_at?->format('Y-m-d') }}</div>
                                </div>
                            @else
                                <span style="color: var(--muted-stone);">—</span>
                            @endif
                        </td>

                        <td>
                            @if($cert->status === 'active')
                                <details style="cursor: pointer;">
                                    <summary class="btn-danger" style="display: inline-block; font-size: 0.75rem; padding: 0.25rem 0.5rem; user-select: none;">
                                        إبطال الشهادة
                                    </summary>
                                    <form action="{{ route('admin.certificates.revoke', $cert) }}" method="POST" style="margin-top: 0.5rem; background: var(--bg-sand-light); border: 1px solid var(--danger-border); padding: 0.5rem; border-radius: 6px;">
                                        @csrf
                                        <label style="font-size: 0.75rem; font-weight: 700; display: block; margin-bottom: 0.25rem;">سبب الإبطال الإلزامي *</label>
                                        <textarea name="revocation_reason" class="form-control" rows="2" required placeholder="اذكر سبب الإلغاء القانوني أو الأكاديمي..." style="font-size: 0.75rem; margin-bottom: 0.35rem;"></textarea>
                                        <button type="submit" class="btn-danger" style="width: 100%; font-size: 0.75rem;">
                                            تأكيد إبطال الشهادة
                                        </button>
                                    </form>
                                </details>
                            @else
                                <form action="{{ route('admin.certificates.reissue', $cert) }}" method="POST" onsubmit="return confirm('هل تريد إعادة إصدار شهادة بديلة لهذا الطالب؟ ستتولد شهادة بكود فريد جديد.');">
                                    @csrf
                                    <button type="submit" class="btn-secondary" style="font-size: 0.75rem; padding: 0.25rem 0.5rem;">
                                        <x-icon name="refresh" /> إعادة إصدار شهادة جديدة
                                    </button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" style="text-align: center; padding: 3rem; color: var(--muted-stone);">
                            لا توجد شهادات صادرة بهذه التصفية.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if($certificates->hasPages())
        <div style="padding: 1rem; border-top: 1px solid var(--card-border);">
            {{ $certificates->links() }}
        </div>
    @endif
</div>
@endsection
