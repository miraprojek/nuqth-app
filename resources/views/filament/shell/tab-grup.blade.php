{{-- Tab pil grup topbar (UI v2, D-113). Tampil ≥ 1280 px; aktif = pil Obsidian bertinta putih (17,6:1).
     Status aktif dirender server; admin.js menyelaraskannya dari rel setelah wire:navigate.
     Tab pilar membuka panel menu (D-230), jadi tanpa wire:navigate; hanya Ringkasan yang langsung berpindah halaman. --}}
@if ($tab !== [])
    <nav class="nq-tab-grup" aria-label="Grup menu" data-nq-tur="shell-tab" x-data>
        @foreach ($tab as $t)
            <a
                href="{{ $t['url'] }}"
                data-grup="{{ $t['grup'] }}"
                title="{{ $t['label'] }}"
                @class(['nq-aktif' => $t['aktif']])
                @if ($t['aktif']) aria-current="page" @endif
                @if ($t['grup'] === 'Ringkasan')
                    wire:navigate
                @else
                    aria-controls="nq-menu-panel"
                    aria-expanded="false"
                    x-bind:aria-expanded="$store.nqMenu.terbuka && $store.nqMenu.pilar === '{{ $t['grup'] }}' ? 'true' : 'false'"
                    x-on:click="$store.nqMenu.dariTab($event, '{{ $t['grup'] }}')"
                @endif
            >
                {{ $t['pendek'] }}
            </a>
        @endforeach
    </nav>
@endif
