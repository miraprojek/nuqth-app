<x-filament-panels::page>
    <div class="nq-akd nq-uj">
        <section class="nq-akd-lembar" aria-label="Naskah soal" data-nq-tur="ujian-naskah">
            @php $siap = $jadwal->filter(fn ($j) => $j->naskah?->status->siapCetak())->count(); @endphp
            <div class="nq-akd-bilah"><strong>Naskah soal</strong><span class="nq-ringkas-ket"><span class="nq-angka">{{ $siap }}/{{ $jadwal->count() }}</span> disetujui</span></div>
            <x-nq.progres :nilai="$jadwal->count() ? $siap / $jadwal->count() * 100 : 0" :jenis="$siap === $jadwal->count() ? 'ok' : 'warn'" label="Naskah disetujui" class="nq-uj-kesiapan-batang" />
            @if ($jadwal->isEmpty())
                <x-nq.empty-state ikon="kalender" judul="Belum ada jadwal tulis">Susun jadwal di halaman Jadwal tulis.</x-nq.empty-state>
            @else
                @include('filament.pages.ujian._naskah-daftar', ['jadwal' => $jadwal, 'tampilEvent' => false])
            @endif
        </section>

        <section class="nq-akd-lembar" aria-label="Amplop naskah" data-nq-tur="ujian-amplop">
            <div class="nq-akd-bilah"><strong>Amplop</strong><span class="nq-ringkas-ket"><span class="nq-angka">{{ $amplop->where('posisi', \App\Enums\KejadianAmplop::Diterima)->count() }}/{{ $amplop->count() }}</span> kembali diterima</span></div>
            @if ($amplop->isEmpty())
                <x-nq.empty-state ikon="kosong" judul="Belum ada amplop">Tempatkan peserta, lalu tekan Siapkan amplop.</x-nq.empty-state>
            @else
                <table class="nq-uj-tabel">
                    <thead><tr><th scope="col">Jadwal</th><th scope="col">Ruang</th><th scope="col" class="nq-angka">Naskah</th><th scope="col">Posisi</th><th scope="col">Selisih</th><th scope="col"><span class="sr-only">Aksi</span></th></tr></thead>
                    <tbody>
                        @foreach ($amplop as $a)
                            @php $selisih = $a->log->firstWhere('selisih', '!==', null)?->selisih; $berikut = $a->posisi->berikut(); @endphp
                            <tr wire:key="amplop-{{ $a->id }}">
                                <td>{{ $a->jadwal->mapel->nama }} <small>tk {{ $a->jadwal->tingkat }} · {{ $a->jadwal->mulai->translatedFormat('D d M H.i') }}</small></td>
                                <td>{{ $a->ruangSesi->ruang->nama }} <small class="nq-kode">{{ $a->kode }}</small></td>
                                <td class="nq-angka">{{ $a->jumlah_naskah }}</td>
                                <td><x-nq.status :jenis="$a->posisi->lencana()">{{ $a->posisi->getLabel() }}</x-nq.status></td>
                                <td>@if ($selisih !== null)<x-nq.status :jenis="$selisih === 0 ? 'ok' : 'danger'"><span class="nq-angka">{{ $selisih > 0 ? '+' : '' }}{{ $selisih }}</span></x-nq.status>@else — @endif</td>
                                <td>
                                    @if ($bolehAmplop && $berikut)
                                        <button type="button" class="nq-uj-taut" wire:click="mountAction('catatAmplop', { id: {{ $a->id }} })">{{ $berikut->getLabel() }}</button>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>
    </div>
</x-filament-panels::page>
