@props(['run'])

<article class="archive-card workshop-recording">
    @php($title = $run->program->title)
    <h3>{{ $title }}</h3>
    <p>
        {{ $run->cohort_title }}
        @if($run->ends_at)
            · <time datetime="{{ $run->ends_at->toDateString() }}"><bdi>{{ $run->ends_at->toDateString() }}</bdi></time>
        @endif
    </p>
    <a href="{{ $run->recorded_video_url }}" class="text-link" rel="noopener noreferrer" aria-label="مشاهدة التسجيل: {{ $title }} — {{ $run->cohort_title }}">
        <x-icon name="play" /> مشاهدة التسجيل
    </a>
</article>
