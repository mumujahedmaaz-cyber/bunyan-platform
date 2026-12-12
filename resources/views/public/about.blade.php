@extends('layouts.public')

@section('title', 'عن فريق بُنيان')

@section('content')
<div class="public-editorial about-page">
    <section class="about-layout" aria-labelledby="about-title">
        <div>
            <h1 id="about-title">عن فريق بُنيان</h1>
            <p>بُنيان فريق تطوعي ينظّم معسكرات وورشاً تقنية تساعد المتعلّمين على تطوير مهاراتهم بالممارسة والإرشاد.</p>
            <p>نسترشد بقيمنا الإسلامية في الأمانة والإحسان والتعاون. يساهم المتطوّعون بخبراتهم في التدريب والإرشاد وتنظيم الأنشطة.</p>
            <a class="btn-cta" href="{{ route('public.home') }}#programs">تصفّح البرامج <x-icon name="arrow" /></a>
        </div>
        <img src="{{ asset('images/brand/emblem.webp') }}" width="608" height="608" alt="شعار بُنيان" decoding="async">
    </section>

    <section class="about-section" aria-labelledby="learning-title">
        <h2 id="learning-title">كيف نتعلّم في بُنيان؟</h2>
        <dl class="about-method">
            <div><dt>المعسكرات</dt><dd>يطبّق الطلاب ما يتعلّمونه في مهام ومشاريع، ويتابع المرشدون تقدّمهم ويساعدونهم عند وجود عائق.</dd></div>
            <div><dt>الورش</dt><dd>تركّز كل ورشة على موضوع محدد يجمع الشرح والتطبيق. تُتاح التسجيلات في الأرشيف عند نشرها.</dd></div>
        </dl>
        <a class="text-link" href="{{ route('public.workshops.archive') }}">تصفّح أرشيف الورش <x-icon name="arrow" /></a>
    </section>

    <section class="about-section home-community" aria-labelledby="about-participate">
        <div>
            <h2 id="about-participate">شارك في بُنيان</h2>
            <p>ساعد في التنظيم أو الإرشاد، أو اقترح موارد لمساندة برامج الفريق.</p>
        </div>
        <div class="home-actions">
            <a class="btn-cta" href="{{ route('public.volunteer') }}">تطوّع معنا</a>
            <a class="btn-secondary" href="{{ route('public.support') }}">ادعم بنيان</a>
        </div>
    </section>
</div>
@endsection
