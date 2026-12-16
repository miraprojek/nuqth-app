<x-filament-panels::page>
    {{-- Rapor Pondok (UI v2, SPEC v1.3 §15A.5): kartu putih skor besar + cincin, 8 bidang muncul saat terlihat, tren batang kapsul. --}}
    <div class="nq nq-dasbor" data-nq-showcase>
        <section class="nq-ubin nq-skor-hero" data-nq-muncul style="--i:0">
            @include('filament.mutu.skor-kesehatan', ['rapor' => $rapor, 'besar' => true, 'urlKesiapan' => \App\Filament\Pages\Mutu\KesiapanData::getUrl()])
        </section>

        <div class="nq-bidang-grid nq-bidang-grid-rinci" data-nq-tampak>
            @foreach ($rapor->indikator as $i)
                <div>@include('filament.mutu.kartu-bidang', ['i' => $i, 'rinci' => true, 'indikator' => $indikator[$i->key] ?? null])</div>
            @endforeach
        </div>

        <x-filament::section heading="Tren skor" description="Snapshot harian (dibuat otomatis pukul 05.00 dan setiap tombol Perbarui).">
            @if ($tren->count() < 2)
                <x-nq.empty-state judul="Tren belum tersedia" ikon="kalender">Tren tampil setelah ada minimal dua snapshot harian.</x-nq.empty-state>
            @else
                <ol class="nq-grafik" aria-label="Tren skor Rapor Pondok" data-nq-grafik>
                    @foreach ($tren as $t)
                        @php $k = $t->skor === null ? null : \App\Enums\KategoriMutu::dariSkor($t->skor); @endphp
                        <li class="nq-grafik-hari {{ $k ? 'nq-grafik-'.$k->lampu()->value : 'nq-grafik-kosong' }}">
                            <span class="nq-grafik-nilai nq-angka">{{ $t->skor === null ? '–' : $k->simbol().' '.$t->skor }}</span>
                            <span class="nq-grafik-batang" style="height: {{ round(($t->skor ?? 0) * 0.08, 2) }}rem"></span>
                            <span class="nq-grafik-tanggal">{{ $t->tanggal->translatedFormat('j/n') }}</span>
                        </li>
                    @endforeach
                </ol>
            @endif
        </x-filament::section>
    </div>
</x-filament-panels::page>
