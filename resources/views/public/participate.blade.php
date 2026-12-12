@extends('layouts.public')

@section('title', $support ? 'ادعم بنيان' : 'تطوّع معنا')

@section('content')
@php($illustration = $support ? 'support' : 'volunteer')

<section class="participation-intro" aria-labelledby="participation-title">
    <div class="participation-copy">
        <h1 id="participation-title">{{ $support ? 'ادعم بنيان' : 'تطوّع معنا' }}</h1>
        @if($support)
            <p>اقترح دعماً للمعسكرات والورشات، سواء كنت تمثّل جهة أو ترغب بالمساهمة كفرد.</p>
            <ul>
                <li>موارد ومحتوى تدريبي</li>
                <li>أدوات للورشات والمعسكرات</li>
                <li>رعاية أو شراكة تدريبية</li>
            </ul>
            <p>بعد الإرسال، يتواصل معك الفريق لمناقشة العرض.</p>
        @else
            <p>ساهم بوقتك وخبرتك في المعسكرات والورشات التقنية.</p>
            <dl>
                <div><dt>التنظيم والتنسيق</dt><dd>ساعد في تجهيز الورشات وتنسيق مواعيدها ومتابعة التسجيل.</dd></div>
                <div><dt>الإرشاد والتدريب</dt><dd>تابع تقدّم الطلاب وساعدهم في تجاوز العوائق ومراجعة التسليمات.</dd></div>
            </dl>
            <p>اذكر الوقت الذي تقدر تخصّصه أسبوعياً لنتفق معك على المواعيد والالتزام.</p>
        @endif
        <a class="btn-cta" href="#participation-form">{{ $support ? 'اكتب عرض الدعم' : 'قدّم للتطوّع' }} <x-icon name="arrow" /></a>
    </div>
    <img class="participation-image"
         src="{{ asset('images/participation/'.$illustration.'-480.webp') }}"
         srcset="{{ asset('images/participation/'.$illustration.'-480.webp') }} 480w, {{ asset('images/participation/'.$illustration.'-720.webp') }} 720w, {{ asset('images/participation/'.$illustration.'-960.webp') }} 960w"
         sizes="(max-width: 700px) calc(100vw - 32px), (max-width: 1150px) 46vw, 520px"
         width="480" height="320" alt="" decoding="async">
</section>

<section id="participation-form" class="journey-panel" aria-labelledby="participation-form-title" tabindex="-1">
    <h2 id="participation-form-title">{{ $support ? 'عرض الدعم' : 'طلب التطوّع' }}</h2>
    @if(session('inquiry_success'))
        <p role="status">{{ session('inquiry_success') }}</p>
    @endif
    <form method="POST" action="{{ route('public.inquiries.store') }}">
        @csrf
        @if($support)
            <input type="hidden" name="inquiry_type" value="sponsor">
        @else
            <label for="participation-type">الدور</label>
            <select id="participation-type" name="inquiry_type" class="form-control">
                <option value="volunteer" @selected(old('inquiry_type') === 'volunteer')>التنظيم والتنسيق</option>
                <option value="mentor" @selected(old('inquiry_type') === 'mentor')>الإرشاد والتدريب</option>
            </select>
        @endif
        <label for="participation-name">الاسم</label>
        <input id="participation-name" name="full_name" value="{{ old('full_name') }}" autocomplete="name" class="form-control" maxlength="150" required>
        <label for="participation-email">البريد الإلكتروني</label>
        <input id="participation-email" type="email" name="email" value="{{ old('email') }}" autocomplete="email" class="form-control" maxlength="255" required>
        @if($support)
            <label for="participation-org">اسم الجهة، إن وجدت</label>
            <input id="participation-org" name="organization_name" value="{{ old('organization_name') }}" autocomplete="organization" class="form-control" maxlength="150">
        @else
            <label for="participation-hours">الساعات المتاحة أسبوعياً (اختياري)</label>
            <input id="participation-hours" type="number" name="weekly_availability_hours" value="{{ old('weekly_availability_hours') }}" class="form-control" min="1" max="60">
        @endif
        <label for="participation-message">{{ $support ? 'كيف ترغب في دعم الفريق؟' : 'خبرتك وما ترغب بالمساعدة فيه' }}</label>
        <textarea id="participation-message" name="message_or_proposal" rows="4" class="form-control" required maxlength="2000">{{ old('message_or_proposal') }}</textarea>
        <p>نستخدم بياناتك للتواصل بشأن طلبك. <a href="{{ route('public.privacy') }}">سياسة الخصوصية</a></p>
        <button type="submit" class="btn-cta">{{ $support ? 'إرسال عرض الدعم' : 'إرسال طلب التطوع' }}</button>
    </form>
</section>
@endsection
