@extends('layouts.public')

@section('title', $support ? 'ادعم بنيان' : 'تطوّع معنا')

@section('content')
<section class="journey-panel">
    <h1>{{ $support ? 'ادعم بنيان' : 'تطوّع معنا' }}</h1>
    @if($support)
        <p>إذا كنت تمثّل جهة أو ترغب بالمساهمة كفرد، أخبرنا بما يمكنك تقديمه للمعسكرات والورشات، مثل الموارد التدريبية أو الأدوات أو الرعاية. يتواصل الفريق معك لمناقشة العرض.</p>
    @else
        <p><strong>التنظيم:</strong> ساعد في تجهيز الورشات وتنسيق مواعيدها ومتابعة التسجيل.</p>
        <p><strong>الإرشاد:</strong> تابع تقدّم الطلاب وساعدهم في تجاوز العوائق ومراجعة التسليمات.</p>
        <p>أخبرنا بعدد الساعات التي تستطيع تخصيصها أسبوعياً. يتفق منسّق البرامج معك على المواعيد والالتزام قبل البدء.</p>
    @endif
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
        @foreach($errors->all() as $error)
            <p role="alert">{{ $error }}</p>
        @endforeach
        <p>نستخدم بياناتك للتواصل بشأن طلبك. <a href="{{ route('public.privacy') }}">سياسة الخصوصية</a></p>
        <button type="submit" class="btn-cta">{{ $support ? 'إرسال عرض الدعم' : 'إرسال طلب التطوع' }}</button>
    </form>
</section>
@endsection
