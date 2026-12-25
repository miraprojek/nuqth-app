{{-- Emblem Rub el Hizb bertingkat dengan Nuqthoh di pusat: pengganti foto hero, atau hiasan samar di belakang bingkai. --}}
<svg class="{{ $kelas }}" viewBox="-200 -200 400 400" width="440" height="440" fill="none" stroke="currentColor" aria-hidden="true" focusable="false">
    <circle r="196" stroke-opacity="0.35" />
    <circle r="184" stroke-opacity="0.7" stroke-width="3" stroke-linecap="round" stroke-dasharray="0.1 12.04" />
    <g stroke-width="1.5"><rect x="-122" y="-122" width="244" height="244" style="fill: var(--nq-pb-ink); fill-opacity: 0.22" /><rect x="-122" y="-122" width="244" height="244" transform="rotate(45)" style="fill: var(--nq-pb-ink); fill-opacity: 0.22" /></g>
    <g stroke-opacity="0.5"><rect x="-108" y="-108" width="216" height="216" /><rect x="-108" y="-108" width="216" height="216" transform="rotate(45)" /></g>
    <path stroke-opacity="0.75" d="M0-108 76.4 76.4-108 0 76.4-76.4 0 108-76.4-76.4 108 0-76.4 76.4Z" />
    <circle r="41" style="fill: var(--nq-pb-ink); fill-opacity: 0.5" stroke-opacity="0.75" />
    <g stroke="none" fill="currentColor">
        <rect x="-11" y="-11" width="22" height="22" transform="rotate(45)" />
        @foreach (range(0, 315, 45) as $sudut)
            <rect x="-4" y="-4" width="8" height="8" transform="rotate({{ $sudut }}) translate(0 -152) rotate(45)" />
        @endforeach
    </g>
</svg>
