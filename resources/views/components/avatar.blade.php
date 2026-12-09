@props(['name', 'size' => null])
@php $initials = collect(preg_split('/\s+/', trim($name)))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode(''); @endphp
<span {{ $attributes->class(['pmm-avatar', 'pmm-avatar-'.$size => $size]) }} aria-hidden="true">{{ $initials }}</span>
