@extends('layouts.public')

@section('title', 'تأكيد طلب التقديم — منصة بنيان')

@section('content')
<div style="max-width: 640px; margin: 3rem auto;">
    <div class="card" style="text-align: center; padding: 3rem 2rem;">
        @if($status === 'verified_success')
            <div style="font-size: 3.5rem; margin-bottom: 1rem;"><x-icon name="check" /></div>
            <h1 style="font-size: 1.8rem; font-weight: 900; color: var(--success); margin-bottom: 0.75rem;">
                تم التحقق من بريدك الإلكتروني بنجاح!
            </h1>
            <p style="font-size: 1.05rem; color: var(--text-earth); line-height: 1.7; margin-bottom: 1.5rem;">
                تم تثبيت طلب تقديمك وهو الآن في مرحلة <strong>المراجعة والفرز الأولي</strong>. سنقوم بإشعارك بالنتيجة عبر البريد الإلكتروني فور الانتهاء من التقييم.
            </p>
            @if(isset($application))
                <div style="background: var(--bg-sand-light); border: 1px solid var(--card-border); border-radius: 10px; padding: 1rem; margin-bottom: 2rem; font-size: 0.95rem;">
                    <div>رقم الطلب المرجعي: <strong>#{{ $application->id }}</strong></div>
                    <a href="{{ route('public.applications.status.token', $statusToken) }}">افتح رابط متابعة طلبك</a>
                </div>
            @endif
            <a href="{{ route('public.home') }}" class="btn-cta">
                العودة إلى الصفحة الرئيسية
            </a>

        @elseif($status === 'already_finalized')
            <div style="font-size: 3.5rem; margin-bottom: 1rem;"><x-icon name="alert" /></div>
            <h1 style="font-size: 1.8rem; font-weight: 900; color: var(--sand); margin-bottom: 0.75rem;">
                الطلب مؤكد مسبقاً
            </h1>
            <p style="font-size: 1.05rem; color: var(--text-earth); line-height: 1.7; margin-bottom: 2rem;">
                لقد تم التحقق من هذا الطلب وتأكيده في وقت سابق بالفعل. ليس هناك أي إجراء إضافي مطلوب منك حالياً.
            </p>
            <a href="{{ route('public.home') }}" class="btn-secondary">
                العودة إلى الرئيسية
            </a>

        @else
            <div style="font-size: 3.5rem; margin-bottom: 1rem;"><x-icon name="alert" /></div>
            <h1 style="font-size: 1.8rem; font-weight: 900; color: var(--danger); margin-bottom: 0.75rem;">
                رابط التحقق غير صالح أو انتهت صلاحيته
            </h1>
            <p style="font-size: 1.05rem; color: var(--text-earth); line-height: 1.7; margin-bottom: 2rem;">
                يبدو أن الرابط المستخدم قد تم استهلاكه مسبقاً، أو انتهت مدة صلاحيته (24 ساعة). يمكنك طلب رابط جديد بالبريد الذي استخدمته عند التسجيل.
            </p>
            <a href="{{ route('public.home') }}" class="btn-cta">
                تصفح البرامج المفتوحة
            </a>
        @endif
    </div>
</div>
<p class="journey-panel"><a href="{{ route('public.applications.status') }}">اطلب رابط متابعة الطلب أو أعد إرسال رابط التأكيد</a></p>
@endsection
