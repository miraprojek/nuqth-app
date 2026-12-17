{{-- Tab pil grup topbar (UI v2, D-113). Tampil ≥ 1280 px; aktif = pil Obsidian bertinta putih (17,6:1).
     Status aktif dirender server; admin.js menyelaraskannya dari sidebar setelah wire:navigate. --}}
@if ($tab !== [])
    <nav class="nq-tab-grup" aria-label="Grup menu" data-nq-tur="shell-tab">
        @foreach ($tab as $t)
            <a href="{{ $t['url'] }}" wire:navigate data-grup="{{ $t['grup'] }}" title="{{ $t['label'] }}" @class(['nq-aktif' => $t['aktif']]) @if ($t['aktif']) aria-current="page" @endif>
                <span class="nq-tab-pendek">{{ $t['pendek'] }}</span><span class="nq-tab-panjang">{{ $t['label'] }}</span>
            </a>
        @endforeach
    </nav>
@endif
