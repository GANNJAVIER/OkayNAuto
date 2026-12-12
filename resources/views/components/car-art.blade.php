{{--
    Decorative line drawing of a car on a road (OkayNAuto's own artwork), for dark backgrounds.
    Screen readers skip it. Colour comes from CSS (currentColor); the headlight is cyan.
    <x-car-art class="ona-hero__car" />
--}}
<svg {{ $attributes->class('ona-car-art') }} viewBox="0 0 480 170" fill="none" aria-hidden="true" focusable="false">
    {{-- body --}}
    <path d="M18 120 L18 101 C18 93 24 87 34 85 L118 76 C142 56 172 40 214 36 L292 36 C318 36 338 48 362 70 L430 80 C450 83 462 92 464 104 L464 120 L408 120 A38 38 0 0 0 332 120 L156 120 A38 38 0 0 0 80 120 Z"
        stroke="currentColor" stroke-width="3" stroke-linejoin="round" />
    {{-- windows --}}
    <path d="M134 76 C152 59 178 47 212 45 L240 45 L240 74 Z" stroke="currentColor" stroke-width="2.5" stroke-linejoin="round" />
    <path d="M250 45 L290 45 C311 45 329 54 346 70 L250 74 Z" stroke="currentColor" stroke-width="2.5" stroke-linejoin="round" />
    {{-- door line and handle --}}
    <path d="M245 76 L245 116" stroke="currentColor" stroke-width="2" />
    <path d="M220 86 L232 86 M270 86 L282 86" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" />
    {{-- wheels --}}
    <circle cx="118" cy="120" r="29" stroke="currentColor" stroke-width="3" />
    <circle cx="118" cy="120" r="11" stroke="currentColor" stroke-width="2.5" />
    <circle cx="370" cy="120" r="29" stroke="currentColor" stroke-width="3" />
    <circle cx="370" cy="120" r="11" stroke="currentColor" stroke-width="2.5" />
    {{-- headlight and its beam, tail light --}}
    <path d="M446 90 L462 94" stroke="#00a8f3" stroke-width="4" stroke-linecap="round" />
    <path d="M470 92 L520 82 L520 112 Z" fill="#00a8f3" opacity="0.18" />
    <path d="M20 96 L30 95" stroke="#ff6b6b" stroke-width="4" stroke-linecap="round" />
    {{-- road --}}
    <path d="M0 152 L480 152" stroke="currentColor" stroke-width="2" opacity="0.5" />
    <path d="M10 164 L470 164" stroke="currentColor" stroke-width="3" stroke-dasharray="26 22" opacity="0.35" />
</svg>
