@extends('layouts.public')

@section('title', 'أرشيف الورش المسجّلة — بُنيان')

@section('content')
<section class="public-editorial archive-section" aria-labelledby="archive-title">
    <header class="section-heading">
        <h1 id="archive-title">أرشيف الورش المسجّلة</h1>
        <p>شاهد التسجيلات المنشورة للورش التي قدّمها فريق بُنيان.</p>
    </header>
    <div class="archive-grid">
        @forelse($recordings as $run)
            <x-workshop-recording :run="$run" />
        @empty
            <div class="empty-state">
                <p>لا توجد تسجيلات منشورة حالياً.</p>
                <a class="text-link" href="{{ route('public.home') }}#programs">تصفّح البرامج المتاحة</a>
            </div>
        @endforelse
    </div>
    @if($recordings->hasPages())
        <div class="archive-pagination">{{ $recordings->links() }}</div>
    @endif
</section>
@endsection
