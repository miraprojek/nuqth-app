{{-- Rahasia sekali tampil (token API / rahasia webhook). Gaya inline: panel memakai CSS Filament bawaan. --}}
<div style="display:flex; flex-direction:column; gap:.75rem; min-width:0" x-data>
    <div style="font-size:.875rem; font-weight:600">{{ $judul }}</div>
    <input type="text" readonly value="{{ $nilai }}" x-on:focus="$el.select()" aria-label="{{ $judul }}"
        style="display:block; width:100%; min-width:0; box-sizing:border-box; padding:.4rem .5rem; border:1px solid rgba(127,127,127,.4); border-radius:.5rem; font-family:ui-monospace,monospace; font-size:.75rem; background:transparent; color:inherit">
    <div>
        <x-filament::button size="sm" color="gray" x-on:click="navigator.clipboard.writeText(@js($nilai)); $tooltip('Tersalin')">Salin</x-filament::button>
    </div>
    @if (! empty($catatan))
        <p style="font-size:.75rem; opacity:.75; overflow-wrap:anywhere">{!! $catatan !!}</p>
    @endif
</div>
