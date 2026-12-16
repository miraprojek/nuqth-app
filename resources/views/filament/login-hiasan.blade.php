{{-- Latar halaman Login/2FA (Zona Showcase §15A.8, D-112): kanvas konstelasi zamrud + bintang-8 Kuningan
     (resources/js/showcase/latar.js). SVG statis di bawahnya = cadangan bila kanvas/JS tidak jalan. Dekoratif saja. --}}
<div class="nq-login-hiasan" aria-hidden="true" wire:ignore>
    <svg viewBox="0 0 200 200" style="width:min(34rem,70vw); right:-8rem; top:-8rem; opacity:.18" fill="none" stroke="currentColor" stroke-width="1.2">
        <g transform="translate(100 100)">
            <rect x="-52" y="-52" width="104" height="104" />
            <rect x="-52" y="-52" width="104" height="104" transform="rotate(45)" />
            <rect x="-36" y="-36" width="72" height="72" />
            <rect x="-36" y="-36" width="72" height="72" transform="rotate(45)" />
            <circle r="22" />
        </g>
    </svg>
    <svg viewBox="0 0 400 220" style="width:min(40rem,90vw); left:-4rem; bottom:-2rem; opacity:.5" fill="none">
        <g class="nq-sirkuit" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" opacity=".35">
            <path d="M0 180 H90 L120 150 H210 L240 120 H330" />
            <path d="M0 200 H140 L165 175 H260" />
            <path d="M40 140 H70 L95 115 H160" />
        </g>
        <g class="nq-simpul">
            <circle cx="330" cy="120" r="5" fill="var(--nuqth-gold)" />
            <circle cx="260" cy="175" r="4" fill="var(--nq-sc-primary)" />
            <circle cx="160" cy="115" r="4" fill="var(--nq-sc-primary)" />
        </g>
    </svg>
    <canvas data-nq-latar></canvas>
</div>
