<x-filament-panels::page>
    <div class="nq-akd nq-uj">
        @if ($layar)
            <p class="nq-uj-catatan"><x-nq.status jenis="info">Layar ruang tunggu aktif</x-nq.status> <a href="{{ $layar }}" target="_blank" rel="noopener" class="nq-uj-taut">Buka layar</a></p>
        @endif

        @if ($hari->isEmpty())
            <x-nq.empty-state ikon="kalender" judul="Rotasi belum disusun">Susun rotasi di halaman Persiapan lisan lebih dulu.</x-nq.empty-state>
        @else
            <nav class="nq-uj-pil-hari" aria-label="Pilih hari">
                @foreach ($hari as $h)
                    <button type="button" wire:key="hr-{{ $h }}" wire:click="$set('tanggal', '{{ $h }}')" @class(['is-aktif' => $h === $tanggal]) aria-pressed="{{ $h === $tanggal ? 'true' : 'false' }}">{{ \Illuminate\Support\Carbon::parse($h)->translatedFormat('D d M') }}</button>
                @endforeach
            </nav>

            <section class="nq-akd-lembar" aria-label="Antrean majelis" data-nq-tur="lisan-antrean" wire:poll.15s>
                <div class="nq-akd-bilah"><strong>Majelis hari ini</strong><span class="nq-ringkas-ket">diperbarui tiap 15 detik</span></div>
                <div class="nq-akd-gulir" role="region" aria-label="Daftar majelis" tabindex="0">
                    <table class="nq-uj-tabel">
                        <thead><tr><th scope="col">Sesi</th><th scope="col">Pos</th><th scope="col">Kelompok</th><th scope="col" class="nq-angka">Selesai</th><th scope="col" class="nq-angka">Rata-rata</th><th scope="col">Status</th><th scope="col"><span class="sr-only">Aksi</span></th></tr></thead>
                        <tbody>
                            @foreach ($daftar as $m)
                                <tr wire:key="mj-{{ $m->id }}" @class(['is-aktif' => $pilih?->id === $m->id])>
                                    <td class="nq-angka">{{ $m->sesi_ke }} · {{ $m->mulai->format('H.i') }}</td>
                                    <td><span class="nq-kode">{{ $m->pos->kode }}</span> {{ $m->pos->mapel->nama }}</td>
                                    <td>{{ $m->kelompok->nama }}</td>
                                    <td class="nq-angka">{{ $m->selesai_count }}/{{ $m->giliran_count }}</td>
                                    <td class="nq-angka">{{ $m->giliran_avg_nilai !== null ? number_format((float) $m->giliran_avg_nilai, 1, ',', '.') : '—' }}</td>
                                    <td>
                                        @if ($m->final_pada)<x-nq.status jenis="ok">Final</x-nq.status>
                                        @elseif ($m->jalan_count > 0)<x-nq.status jenis="info">Berjalan</x-nq.status>
                                        @elseif ($m->selesai_count === $m->giliran_count && $m->giliran_count > 0)<x-nq.status jenis="warn">Belum final</x-nq.status>
                                        @else<x-nq.status jenis="netral">Menunggu</x-nq.status>@endif
                                    </td>
                                    <td><button type="button" class="nq-uj-taut" wire:click="pilih({{ $m->id }})">Rekap</button></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endif

        @if ($pilih)
            <section class="nq-akd-lembar" aria-label="Rekap majelis" data-nq-tur="lisan-rekap">
                <div class="nq-akd-bilah"><strong>Rekap {{ $pilih->pos->kode }} · {{ $pilih->kelompok->nama }}</strong>
                    @if ($kelola)
                        @if ($pilih->final_pada)
                            <x-filament::button size="sm" color="warning" wire:click="mountAction('buka', { id: {{ $pilih->id }} })">Buka kembali</x-filament::button>
                        @else
                            <x-filament::button size="sm" color="gray" wire:click="mountAction('impor', { id: {{ $pilih->id }} })">Impor rekap kertas</x-filament::button>
                            <x-filament::button size="sm" wire:click="mountAction('finalkan', { id: {{ $pilih->id }} })">Finalkan</x-filament::button>
                        @endif
                    @endif
                </div>
                <div class="nq-akd-gulir" role="region" aria-label="Nilai peserta" tabindex="0">
                    <table class="nq-uj-tabel">
                        <thead><tr><th scope="col" class="nq-angka">No</th><th scope="col">Peserta</th><th scope="col">Kehadiran</th><th scope="col" class="nq-angka">Skala</th><th scope="col" class="nq-angka">Nilai</th><th scope="col">Predikat</th><th scope="col"><span class="sr-only">Aksi</span></th></tr></thead>
                        <tbody>
                            @foreach ($rekap as $g)
                                <tr wire:key="rk-{{ $g->id }}">
                                    <td class="nq-angka">{{ $g->nomor }}</td>
                                    <td>{{ $g->peserta->santri->nama }} <small>{{ $g->peserta->kelas->nama }}</small></td>
                                    <td>@if ($g->kehadiran)<x-nq.status :jenis="$g->kehadiran->lencana()">{{ $g->kehadiran->getLabel() }}</x-nq.status>@else<x-nq.status :jenis="$g->status->lencana()">{{ $g->status->getLabel() }}</x-nq.status>@endif</td>
                                    <td class="nq-angka">{{ $g->nilai_skala !== null ? number_format((float) $g->nilai_skala, 1, ',', '.') : '—' }}
                                        @if ($g->koreksi_ketua !== null)<small title="{{ $g->alasan_koreksi }}">→ {{ number_format((float) $g->koreksi_ketua, 1, ',', '.') }}</small>@endif</td>
                                    <td class="nq-angka">{{ $g->nilai !== null ? number_format((float) $g->nilai, 0) : '—' }}</td>
                                    <td>{{ $predikat($g) ?? '—' }}</td>
                                    <td>@if ($kelola && ! $pilih->final_pada)
                                        @if ($g->status->value === 'dilewati')<button type="button" class="nq-uj-taut" wire:click="ubah({{ $g->id }}, 'antre_ulang')">Antre ulang</button>@endif
                                        @if ($g->nilai !== null)<button type="button" class="nq-uj-taut" wire:click="mountAction('koreksi', { id: {{ $g->id }} })">Koreksi</button>@endif
                                    @endif</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endif
    </div>
</x-filament-panels::page>
