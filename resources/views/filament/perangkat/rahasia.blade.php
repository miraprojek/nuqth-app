{{-- Gaya inline: panel memakai CSS Filament bawaan (tanpa build tema), jadi kelas utilitas kustom tidak tersedia. --}}
<div style="display:flex; flex-direction:column; gap:1rem; min-width:0" x-data>
    @foreach (['token' => ['Token pembaca kartu (header Authorization: Bearer …)', 'Salin token'], 'url_aktivasi' => ['Tautan aktivasi kiosk (berlaku 24 jam, sekali pakai)', 'Salin tautan']] as $kunci => [$judul, $tombol])
        @isset($rahasia[$kunci])
            <div style="min-width:0">
                <div style="font-size:.875rem; font-weight:600">{{ $judul }}</div>
                <input type="text" readonly value="{{ $rahasia[$kunci] }}" x-on:focus="$el.select()"
                    style="display:block; width:100%; min-width:0; box-sizing:border-box; margin-top:.35rem; padding:.4rem .5rem; border:1px solid rgba(127,127,127,.4); border-radius:.5rem; font-family:ui-monospace,monospace; font-size:.75rem; background:transparent; color:inherit">
                <div style="margin-top:.5rem">
                    <x-filament::button size="sm" color="gray" x-on:click="navigator.clipboard.writeText(@js($rahasia[$kunci])); $tooltip('Tersalin')">{{ $tombol }}</x-filament::button>
                </div>
                <p style="margin-top:.5rem; font-size:.75rem; opacity:.7; overflow-wrap:anywhere">
                    @if ($kunci === 'token')
                        Kirim <code>POST {{ url('/api/perangkat/v1/tempel') }}</code> dengan isian <code>uid</code>.
                    @else
                        Buka tautan ini di browser tablet kiosk. Tablet akan diingat dan langsung menampilkan layar absen.
                    @endif
                </p>
            </div>
        @endisset
    @endforeach
</div>
