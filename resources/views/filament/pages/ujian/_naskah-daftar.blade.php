{{-- Daftar naskah per jadwal (Naskah event & Naskah saya). Variabel: $jadwal (koleksi UjianTulisJadwal ber-naskah), $tampilEvent (bool). --}}
<ul class="nq-uj-temuan nq-uj-naskah">
    @foreach ($jadwal as $j)
        @php
            $n = $j->naskah;
            $status = $n?->status ?? \App\Enums\StatusNaskah::Belum;
            $terlambat = $n?->tenggat && $n->tenggat->isPast() && $status->bisaDikirim();
            $versi = count($n?->berkas ?? []);
        @endphp
        <li wire:key="naskah-{{ $j->id }}">
            <span>
                <strong>{{ $j->mapel->nama }}</strong> <small>tingkat {{ $j->tingkat }} · {{ $j->tanggal->translatedFormat('D d M') }} sesi {{ $j->sesi_ke }}@if ($tampilEvent) · {{ $j->event->nama }}@endif</small>
            </span>
            <span class="nq-uj-lencana">
                <x-nq.status :jenis="$status->lencana()">{{ $status->getLabel() }}</x-nq.status>
                @if ($terlambat)<x-nq.status jenis="danger">Lewat tenggat</x-nq.status>@endif
                @if ($n?->tenggat)<small>Tenggat {{ $n->tenggat->translatedFormat('d M') }}</small>@endif
                @if ($n?->jumlah_cetak)<small class="nq-angka">{{ $n->jumlah_cetak }} eks.</small>@endif
            </span>
            <small>Penyusun: {{ $n?->pembuat?->nama() ?? '—' }} · Penelaah: {{ $n?->penelaah?->nama() ?? '—' }}</small>
            @if ($n && $status === \App\Enums\StatusNaskah::Revisi)
                <small>Catatan: {{ collect($n->riwayat)->where('status', 'revisi')->last()['catatan'] ?? '' }}</small>
            @endif
            <span class="nq-uj-kartu-aksi">
                @if ($versi > 0)
                    <a href="{{ $n->urlUnduh() }}" class="nq-uj-taut">Unduh v{{ $versi }}</a>
                @endif
                @if ($status->bisaDikirim() && \App\Support\Ujian\AksesNaskah::bolehSusun(\App\Filament\Support\Aksi::actor(), $j))
                    <button type="button" wire:click="mountAction('kirimNaskah', { jadwal: {{ $j->id }} })">Kirim berkas</button>
                @endif
                @if ($tampilEvent && $j->mulai->isPast() && \App\Filament\Support\Aksi::bisa('ujian.koreksi'))
                    <a href="{{ \App\Filament\Resources\UjianEvent\Pages\NilaiEvent::getUrl(['record' => $j->ujian_event_id, 'jadwal' => $j->id]) }}" wire:navigate>Nilai</a>
                @endif
                @if (! $tampilEvent && \App\Filament\Support\Aksi::bisa('ujian_event.kelola'))
                    <button type="button" wire:click="mountAction('aturNaskah', { jadwal: {{ $j->id }} })">Atur</button>
                @endif
                @if ($versi > 0 && in_array($status->value, ['dikirim', 'review', 'disetujui'], true) && \App\Filament\Support\Aksi::bisa('ujian_naskah.telaah'))
                    <button type="button" wire:click="mountAction('telaahNaskah', { jadwal: {{ $j->id }} })">Telaah</button>
                @endif
                @if ($status->siapCetak() && \App\Filament\Support\Aksi::bisa('ujian_naskah.gandakan'))
                    <button type="button" wire:click="mountAction('gandakanNaskah', { jadwal: {{ $j->id }} })">Catat penggandaan</button>
                @endif
            </span>
        </li>
    @endforeach
</ul>
