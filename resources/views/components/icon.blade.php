@props(['name' => 'home'])

<svg {{ $attributes->merge(['class' => 'size-5']) }} viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    @switch($name)
        @case('users')
            <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2" />
            <circle cx="9" cy="7" r="4" />
            <path d="M22 21v-2a4 4 0 0 0-3-3.87" />
            <path d="M16 3.13a4 4 0 0 1 0 7.75" />
            @break

        @case('incidents')
            <path d="m10.29 3.86-8.2 14.14A2 2 0 0 0 3.82 21h16.36a2 2 0 0 0 1.73-3L13.71 3.86a2 2 0 0 0-3.42 0Z" />
            <path d="M12 9v4" />
            <path d="M12 17h.01" />
            @break

        @case('clock')
            <circle cx="12" cy="12" r="9" />
            <path d="M12 7v5l3 2" />
            @break

        @case('calendar')
            <rect x="3" y="4" width="18" height="18" rx="2" />
            <path d="M16 2v4" />
            <path d="M8 2v4" />
            <path d="M3 10h18" />
            @break

        @case('shield')
            <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10Z" />
            <path d="m9 12 2 2 4-4" />
            @break

        @case('arrow-left')
            <path d="M19 12H5" />
            <path d="m12 19-7-7 7-7" />
            @break

        @case('logout')
            <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4" />
            <path d="m16 17 5-5-5-5" />
            <path d="M21 12H9" />
            @break

        @case('mail')
            <rect x="3" y="5" width="18" height="14" rx="2" />
            <path d="m3 7 9 6 9-6" />
            @break

        @case('briefcase')
            <rect x="3" y="7" width="18" height="13" rx="2" />
            <path d="M9 7V5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v2" />
            <path d="M3 12h18" />
            @break

        @case('key')
            <circle cx="8" cy="15" r="4" />
            <path d="m11 12 9-9" />
            <path d="m17 6 3 3" />
            @break

        @case('check-circle')
            <circle cx="12" cy="12" r="9" />
            <path d="m9 12 2 2 4-4" />
            @break

        @case('lock')
            <rect x="4" y="10" width="16" height="11" rx="2" />
            <path d="M8 10V7a4 4 0 0 1 8 0v3" />
            @break

        @case('arrow-right')
            <path d="M5 12h14" />
            <path d="m12 5 7 7-7 7" />
            @break

        @case('log-in')
            <path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4" />
            <path d="m10 17 5-5-5-5" />
            <path d="M15 12H3" />
            @break

        @case('grid')
            <rect x="3" y="3" width="7.5" height="7.5" rx="2" />
            <rect x="13.5" y="3" width="7.5" height="7.5" rx="2" />
            <rect x="3" y="13.5" width="7.5" height="7.5" rx="2" />
            <rect x="13.5" y="13.5" width="7.5" height="7.5" rx="2" />
            @break

        @case('calendar-clock')
            <path d="M21 12V6a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h7" />
            <path d="M16 2v4" />
            <path d="M8 2v4" />
            <path d="M3 10h18" />
            <circle cx="17.5" cy="17.5" r="4" />
            <path d="M17.5 15.9v1.7l1.2.8" />
            @break

        @case('flag')
            <path d="M4 22V4" />
            <path d="M4 15s1.2-1 4-1 4.8 2 8 2 4-1 4-1V4s-1.2 1-4 1-4.8-2-8-2-4 1-4 1" />
            @break

        @case('user')
            <circle cx="12" cy="8" r="4" />
            <path d="M4.5 21a7.5 7.5 0 0 1 15 0" />
            @break

        @case('bell')
            <path d="M18 8a6 6 0 1 0-12 0c0 6.5-3 8-3 8h18s-3-1.5-3-8" />
            <path d="M13.7 21a2 2 0 0 1-3.4 0" />
            @break

        @case('menu')
            <path d="M4 7h16" />
            <path d="M4 12h16" />
            <path d="M4 17h10" />
            @break

        @case('x')
            <path d="m6 6 12 12" />
            <path d="m18 6-12 12" />
            @break

        @case('chevron-down')
            <path d="m6 9.5 6 6 6-6" />
            @break

        @case('chevron-right')
            <path d="m9.5 6 6 6-6 6" />
            @break

        @case('chevrons-left')
            <path d="m11 17-5-5 5-5" />
            <path d="m18 17-5-5 5-5" />
            @break

        @case('sun')
            <circle cx="12" cy="12" r="4.2" />
            <path d="M12 3v2.2" />
            <path d="M12 18.8V21" />
            <path d="M4.6 4.6 6.2 6.2" />
            <path d="M17.8 17.8l1.6 1.6" />
            <path d="M3 12h2.2" />
            <path d="M18.8 12H21" />
            <path d="M4.6 19.4 6.2 17.8" />
            <path d="M17.8 6.2l1.6-1.6" />
            @break

        @case('moon')
            <path d="M20.5 14.3A8.5 8.5 0 1 1 9.7 3.5a7 7 0 0 0 10.8 10.8Z" />
            @break

        @case('monitor')
            <rect x="2.5" y="4" width="19" height="12.5" rx="2" />
            <path d="M8.5 20.5h7" />
            <path d="M12 16.5v4" />
            @break

        @case('smartphone')
            <rect x="7" y="2.5" width="10" height="19" rx="2.5" />
            <path d="M11 18.5h2" />
            @break

        @case('check')
            <path d="m4.5 12.5 5 5 10-11" />
            @break

        @case('camera')
            <path d="M14.5 4h-5L7.5 7H4a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V9a2 2 0 0 0-2-2h-3.5Z" />
            <circle cx="12" cy="13.5" r="3.5" />
            @break

        @case('copy')
            <rect x="8" y="8" width="13" height="13" rx="2.5" />
            <path d="M16 8V6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h2" />
            @break

        @case('scan')
            <path d="M4 8.5V6a2 2 0 0 1 2-2h2.5" />
            <path d="M15.5 4H18a2 2 0 0 1 2 2v2.5" />
            <path d="M20 15.5V18a2 2 0 0 1-2 2h-2.5" />
            <path d="M8.5 20H6a2 2 0 0 1-2-2v-2.5" />
            <path d="M4 12h16" />
            @break

        @case('map')
            <path d="M12 21s7-5.4 7-11a7 7 0 1 0-14 0c0 5.6 7 11 7 11Z" />
            <circle cx="12" cy="10" r="2.6" />
            @break

        @case('printer')
            <path d="M6.5 9V3.5h11V9" />
            <rect x="3" y="9" width="18" height="8" rx="2" />
            <path d="M6.5 14h11v6.5h-11z" />
            @break

        @case('document')
            <path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8Z" />
            <path d="M14 3v5h5" />
            <path d="M9 13h6" />
            <path d="M9 17h4" />
            @break

        @case('pencil')
            <path d="M4 20h4l10.5-10.5a2.12 2.12 0 0 0-3-3L5 17Z" />
            <path d="m13.5 6.5 3 3" />
            @break

        @case('trash')
            <path d="M4 7h16" />
            <path d="M9 7V5.5A1.5 1.5 0 0 1 10.5 4h3A1.5 1.5 0 0 1 15 5.5V7" />
            <path d="M6 7l1 12a2 2 0 0 0 2 2h6a2 2 0 0 0 2-2l1-12" />
            <path d="M10 11v6" />
            <path d="M14 11v6" />
            @break

        @case('eye')
            <path d="M2.5 12S6 5.8 12 5.8 21.5 12 21.5 12 18 18.2 12 18.2 2.5 12 2.5 12Z" />
            <circle cx="12" cy="12" r="3.1" />
            @break

        @case('eye-off')
            <path d="M10.6 6.2A9.6 9.6 0 0 1 12 6.1C18 6.1 21.5 12 21.5 12a17 17 0 0 1-2.6 3.4" />
            <path d="M6.4 7.9A17.4 17.4 0 0 0 2.5 12S6 17.9 12 17.9a9.9 9.9 0 0 0 3.7-.7" />
            <path d="M9.9 9.9a3.1 3.1 0 0 0 4.3 4.3" />
            <path d="m3.1 3.1 17.8 17.8" />
            @break

        @case('settings')
            <path d="M4 6h8" />
            <path d="M18 6h2" />
            <circle cx="15" cy="6" r="3" />
            <path d="M4 12h2" />
            <path d="M12 12h8" />
            <circle cx="9" cy="12" r="3" />
            <path d="M4 18h8" />
            <path d="M18 18h2" />
            <circle cx="15" cy="18" r="3" />
            @break

        @default
            <path d="M3 10.5 12 3l9 7.5" />
            <path d="M5 9.5V21h14V9.5" />
            <path d="M10 21v-6h4v6" />
    @endswitch
</svg>
