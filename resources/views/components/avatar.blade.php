{{--
    Avatar: the profile photo when :photo (a URL) is given, otherwise the name's initials. The photo URL is the
    private profile-photo route, so it shows only to the owner and to administrators allowed to view the profile.
--}}
@props(['name', 'size' => null, 'photo' => null])
@if ($photo)
    <img src="{{ $photo }}" alt="" {{ $attributes->class(['pmm-avatar', 'pmm-avatar-img', 'pmm-avatar-'.$size => $size]) }} loading="lazy" decoding="async">
@else
    @php $initials = collect(preg_split('/\s+/', trim($name)))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode(''); @endphp
    <span {{ $attributes->class(['pmm-avatar', 'pmm-avatar-'.$size => $size]) }} aria-hidden="true">{{ $initials }}</span>
@endif
