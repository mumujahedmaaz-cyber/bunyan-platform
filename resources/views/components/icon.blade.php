@props(['name' => 'layers'])
@php
    $paths = [
        'layers' => 'm12 3 10 6-10 6L2 9l10-6ZM2 15l10 6 10-6M2 12l10 6 10-6',
        'chart' => 'M3 3v18h18M7 14v3m5-8v8m5-12v12',
        'book' => 'M12 7v14M3 3h5a4 4 0 0 1 4 4 4 4 0 0 1 4-4h5v16h-5a4 4 0 0 0-4 2 4 4 0 0 0-4-2H3V3Z',
        'arrow' => 'M20 12H4m6-6-6 6 6 6',
        'check' => 'm5 12 4 4L19 6',
        'alert' => 'm12 3 10 18H2L12 3Zm0 6v5m0 3h.01',
        'search' => 'M21 21l-5-5M18 10a8 8 0 1 1-16 0 8 8 0 0 1 16 0Z',
        'award' => 'm8 14-2 8 6-3 6 3-2-8M19 9A7 7 0 1 1 5 9a7 7 0 0 1 14 0Z',
        'users' => 'M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2m20 0v-2a4 4 0 0 0-3-4M13 7a4 4 0 1 1-8 0 4 4 0 0 1 8 0Zm4-4a4 4 0 0 1 0 8',
        'star' => 'm12 3 3 6 7 1-5 5 1 7-6-3-6 3 1-7-5-5 7-1 3-6Z',
        'mail' => 'M3 5h18v14H3V5Zm0 1 9 7 9-7',
        'globe' => 'M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0ZM3 12h18M12 3a17 17 0 0 1 0 18 17 17 0 0 1 0-18Z',
        'menu' => 'M4 6h16M4 12h16M4 18h16',
        'close' => 'm6 6 12 12M6 18 18 6',
        'refresh' => 'M20 7v5h-5M4 17v-5h5M6 6a8 8 0 0 1 13 1l1 5M4 12l1 5a8 8 0 0 0 13 1',
        'code' => 'm8 6-6 6 6 6m8-12 6 6-6 6M14 3l-4 18',
        'play' => 'm8 4 12 8-12 8V4Z',
        'shield' => 'm12 3 9 4v5c0 5-9 9-9 9s-9-4-9-9V7l9-4Zm-4 9 3 3 5-6',
        'clock' => 'M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0ZM12 7v5l3 2',
    ];
@endphp
<svg {{ $attributes->merge(['class' => 'icon']) }} viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="{{ $paths[$name] ?? $paths['layers'] }}" /></svg>
