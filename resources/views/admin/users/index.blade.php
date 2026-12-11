@extends('layouts.admin')

@section('title', 'إدارة المستخدمين والطلاب — لوحة تحكم بنيان')
@section('header_title', 'إدارة المستخدمين والطلاب')
@section('page_description', 'تصفّح حسابات المديرين والطلاب، أضف مديرين جدد، وفعّل أو عطّل الحسابات بأمان.')

@section('content')
<div class="record-layout">
    <!-- Add Admin User Form -->
    <details class="card create-panel" @if($errors->hasAny(['name', 'email', 'password'])) open @endif>
        <summary>إضافة مدير جديد</summary>

        <form action="{{ route('admin.users.store') }}" method="POST">
            @csrf
            <div class="form-group">
                <label for="new-staff-role">مسؤولية الحساب</label>
                <select name="role" id="new-staff-role" class="form-control">
                    <option value="coordinator">منسّق برامج</option>
                    <option value="mentor">مرشد</option>
                    <option value="admin">مسؤول المنصة</option>
                </select>
            </div>
            <div style="margin-bottom: 1rem;">
                <label style="display: block; font-weight: 700; margin-bottom: 0.35rem; font-size: 0.85rem;">الاسم الكامل *</label>
                <input type="text" name="name" class="form-control" value="{{ old('name') }}" required maxlength="150" placeholder="مثال: أحمد العبدالله">
            </div>

            <div style="margin-bottom: 1rem;">
                <label style="display: block; font-weight: 700; margin-bottom: 0.35rem; font-size: 0.85rem;">البريد الإلكتروني *</label>
                <input type="email" name="email" class="form-control" value="{{ old('email') }}" required maxlength="255" placeholder="admin@bunyan.org" dir="ltr">
            </div>

            <div style="margin-bottom: 1.5rem;">
                <label style="display: block; font-weight: 700; margin-bottom: 0.35rem; font-size: 0.85rem;">كلمة المرور *</label>
                <input type="password" name="password" class="form-control" required minlength="8" maxlength="128" placeholder="8 أحرف على الأقل" dir="ltr">
            </div>

            <button type="submit" class="btn-cta" style="width: 100%; justify-content: center;">
                إنشاء حساب المدير
            </button>
        </form>
    </details>

    <!-- Users Directory -->
    <div class="card" style="padding: 0; overflow: hidden;">
        <div style="padding: 1.25rem; border-bottom: 1px solid var(--card-border); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1rem;">
            <div style="display: flex; gap: 0.5rem; align-items: center; flex-wrap: wrap;">
                <h2 class="card-title" style="margin-bottom: 0; margin-left: 0.5rem;">الحسابات ({{ $users->total() }})</h2>
                <a href="{{ route('admin.users.index', array_filter(['search' => $search])) }}" class="btn-secondary" style="{{ !$currentRole ? 'background: var(--accent-orange); color: var(--sand);' : '' }}">الكل</a>
                <a href="{{ route('admin.users.index', array_filter(['role' => 'admin', 'search' => $search])) }}" class="btn-secondary" style="{{ $currentRole === 'admin' ? 'background: var(--accent-orange); color: var(--sand);' : '' }}">المديرون</a>
                <a href="{{ route('admin.users.index', array_filter(['role' => 'student', 'search' => $search])) }}" class="btn-secondary" style="{{ $currentRole === 'student' ? 'background: var(--accent-orange); color: var(--sand);' : '' }}">الطلاب</a>
            </div>

            <form action="{{ route('admin.users.index') }}" method="GET" style="display: flex; gap: 0.4rem;">
                @if($currentRole)
                    <input type="hidden" name="role" value="{{ $currentRole }}">
                @endif
                <input type="text" name="search" value="{{ $search }}" placeholder="ابحث بالاسم أو البريد..." class="form-control" style="width: 220px;">
                <button type="submit" class="btn-secondary"><x-icon name="search" /> بحث</button>
            </form>
        </div>

        <div class="table-responsive">
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>المستخدم</th>
                        <th>الدور</th>
                        <th>الحالة</th>
                        <th>تاريخ الإنشاء</th>
                        <th>إجراءات</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($users as $u)
                        @php
                            $isActive = $u->is_active && $u->deactivated_at === null;
                            $isSelf = $u->id === (int) Auth::id();
                        @endphp
                        <tr>
                            <td>
                                <strong style="color: var(--text-earth-dark); display: block;">{{ $u->name }}</strong>
                                <span style="font-size: 0.85rem; color: var(--muted-stone);" dir="ltr">{{ $u->email }}</span>
                            </td>
                            <td>
                                @if($u->isAdmin())
                                    <span class="badge" style="background: var(--surface-3); color: var(--sand);">مسؤول المنصة</span>
                                @elseif($u->isStaff())
                                    <span class="badge">{{ implode("، ", array_filter([$u->hasStaffResponsibility("coordinator") ? "منسّق برامج" : null, $u->hasStaffResponsibility("mentor") ? "مرشد" : null])) }}</span>
                                @else
                                    <span class="badge" style="background: var(--warning-bg); color: var(--warning);">طالب</span>
                                @endif
                            </td>
                            <td>
                                @if($isActive)
                                    <span class="badge badge-active">نشط</span>
                                @else
                                    <span class="badge badge-revoked">معطّل</span>
                                @endif
                            </td>
                            <td style="font-size: 0.8rem; color: var(--muted-stone);">
                                {{ $u->created_at?->format('Y-m-d') }}
                            </td>
                            <td>
                                @if($isSelf)
                                    <span class="badge" style="background: var(--bg-sand-light); color: var(--muted-stone);">حسابك الحالي</span>
                                @else
                                    <div style="display: flex; gap: 0.4rem; flex-wrap: wrap;">
                                        @if($u->role === 'staff')
                                            <form action="{{ route('admin.users.responsibilities', $u) }}" method="POST">
                                                @csrf
                                                @method('PATCH')
                                                <fieldset>
                                                    <legend>المسؤوليات</legend>
                                                    <label><input type="checkbox" name="responsibilities[]" value="coordinator" @checked($u->hasStaffResponsibility('coordinator'))> منسّق برامج</label>
                                                    <label><input type="checkbox" name="responsibilities[]" value="mentor" @checked($u->hasStaffResponsibility('mentor'))> مرشد</label>
                                                </fieldset>
                                                <fieldset>
                                                    <legend>المعسكرات المسندة للإرشاد</legend>
                                                    @forelse($bootcamps as $bootcamp)
                                                        <label><input type="checkbox" name="runs[]" value="{{ $bootcamp->id }}" @checked($u->mentoredRuns->contains($bootcamp))> {{ $bootcamp->cohort_title }}</label>
                                                    @empty
                                                        <p>لا توجد معسكرات بعد.</p>
                                                    @endforelse
                                                </fieldset>
                                                <button class="btn-secondary">حفظ المسؤوليات</button>
                                            </form>
                                        @endif
                                        <form action="{{ route('admin.users.toggle-active', $u) }}" method="POST">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit" class="btn-secondary" style="font-size: 0.78rem; padding: 0.25rem 0.6rem;">
                                                {{ $isActive ? 'تعطيل' : 'تفعيل' }}
                                            </button>
                                        </form>

                                        <form action="{{ route('admin.users.destroy', $u) }}" method="POST" onsubmit="return confirm('هل أنت متأكد من حذف حساب {{ $u->name }}؟');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn-danger" style="font-size: 0.78rem; padding: 0.25rem 0.6rem;">
                                                حذف
                                            </button>
                                        </form>
                                    </div>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" style="text-align: center; padding: 2.5rem; color: var(--muted-stone);">
                                لا توجد حسابات مطابقة للتصفية الحالية.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($users->hasPages())
            <div style="padding: 1rem; border-top: 1px solid var(--card-border);">
                {{ $users->links() }}
            </div>
        @endif
    </div>
</div>
@endsection
