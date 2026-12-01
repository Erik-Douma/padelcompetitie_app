@props(['user', 'size' => null])
@php($cls = 'avatar'.($size ? ' avatar--'.$size : ''))
@if ($user->photo_path)
    <img src="{{ route('team.photo', $user) }}?v={{ substr(md5($user->photo_path), 0, 8) }}" alt="" class="{{ $cls }}" loading="lazy">
@else
    <span class="{{ $cls }}" aria-hidden="true">{{ $user->initials() }}</span>
@endif
