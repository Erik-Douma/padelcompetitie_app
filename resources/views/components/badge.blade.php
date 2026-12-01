@props(['tone' => 'info'])
<span {{ $attributes->merge(['class' => 'badge badge--'.$tone]) }}>{{ $slot }}</span>
