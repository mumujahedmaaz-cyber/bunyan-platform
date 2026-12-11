@extends('layouts.public')

@section('title', 'عن فريق بُنيان')

@section('content')
<section class="journey-panel">
    <h1>عن فريق بُنيان</h1>
    <p>بُنيان فريق تطوعي ينظّم معسكرات وورشات تدريبية تساعد المتعلّمين على تطوير مهاراتهم بالممارسة والإرشاد.</p>
    <p>نسترشد بقيمنا الإسلامية في الأمانة والإحسان والتعاون. يساهم المتطوعون بخبراتهم في التدريب والإرشاد وتنظيم الأنشطة.</p>
    <a class="btn-cta" href="{{ route('public.home') }}#programs">تصفّح البرامج</a>
    <a class="btn-cta" href="{{ route('public.volunteer') }}">تطوّع معنا</a>
    <a class="btn-cta" href="{{ route('public.support') }}">ادعم بنيان</a>
</section>
@endsection
