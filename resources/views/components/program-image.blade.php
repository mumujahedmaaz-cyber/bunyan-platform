@props(['type', 'sizes'])

@if(in_array($type, ['bootcamp', 'workshop'], true))
    <img {{ $attributes->class('program-image') }}
         src="{{ asset('images/programs/'.$type.'-480.webp') }}"
         srcset="{{ asset('images/programs/'.$type.'-480.webp') }} 480w, {{ asset('images/programs/'.$type.'-720.webp') }} 720w, {{ asset('images/programs/'.$type.'-960.webp') }} 960w"
         sizes="{{ $sizes }}" width="480" height="360" alt="" loading="lazy" decoding="async">
@endif
