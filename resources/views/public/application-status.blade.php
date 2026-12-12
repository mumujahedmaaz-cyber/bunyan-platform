@extends('layouts.public')

@section('title', 'متابعة طلب التسجيل — بُنيان')

@section('content')
<section class="journey-panel">
    <h1>متابعة طلب التسجيل</h1>
    @if($application)
        <h2>{{ $application->programRun->cohort_title }}</h2>
        @switch($application->status)
            @case('under_review')
                <p><strong>قيد المراجعة.</strong> تابع بريدك لمعرفة القرار.</p>
                @break
            @case('accepted')
                <p><strong>مقبول.</strong> راجع بريدك لمعرفة {{ $application->programRun->program_type === 'bootcamp' ? 'خطوات تفعيل حسابك والانضمام للمعسكر' : 'تفاصيل حضور النشاط' }}.</p>
                @break
            @case('waitlisted')
                <p><strong>على قائمة الانتظار.</strong> سنتواصل معك إذا توفّر مكان.</p>
                @break
            @case('rejected')
                <p><strong>لم يُقبل الطلب.</strong> يمكنك الاطلاع على البرامج القادمة.</p>
                @break
            @default
                <p>الطلب مغلق.</p>
        @endswitch
    @else
        @if($invalid)
            <p role="alert">هذا الرابط غير صالح أو انتهت مدته. اطلب رابطاً جديداً من هنا.</p>
        @endif
        <p>أدخل البريد الذي قدّمت منه. إذا كان طلبك بانتظار تأكيد البريد، رح يصلك رابط التأكيد مجدداً.</p>
        <form method="POST" action="{{ route('public.applications.status.resend') }}">
            @csrf
            <label for="status-email">بريد التسجيل</label>
            <input id="status-email" type="email" name="email" autocomplete="email" value="{{ old('email') }}" class="form-control" required>
            @error('email') <p role="alert">{{ $message }}</p> @enderror
            <button type="submit" class="btn-cta">أرسل الرابط إلى بريدي</button>
        </form>
    @endif
</section>
@endsection
