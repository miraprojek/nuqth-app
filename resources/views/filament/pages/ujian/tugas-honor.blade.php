@php $rp = fn (int $n): string => 'Rp '.number_format($n, 0, ',', '.'); @endphp
<x-filament-panels::page>
    <div class="nq-akd nq-uj">
        @if ($bolehHonor)
            <nav class="nq-uj-pil-hari" aria-label="Tampilan">
                @foreach (['tugas' => 'Tugas ujian', 'honor' => 'Estimasi honor & RAB'] as $k => $l)
                    <button type="button" wire:key="tab-{{ $k }}" wire:click="$set('tab', '{{ $k }}')" @class(['is-aktif' => $tab === $k]) aria-pressed="{{ $tab === $k ? 'true' : 'false' }}">{{ $l }}</button>
                @endforeach
            </nav>
        @endif

        @if ($tab === 'tugas')
            <section class="nq-akd-lembar" aria-label="Tugas ujian" data-nq-tur="ujian-tugas">
                <div class="nq-akd-bilah"><strong>Tugas ujian</strong>
                    @if ($kelola)<x-filament::button size="sm" wire:click="mountAction('tugas')">Tugas baru</x-filament::button>@endif
                </div>
                @if ($tugas->isEmpty())
                    <x-nq.empty-state ikon="kosong" judul="Belum ada tugas">Tambahkan tugas seperti piket konsumsi, keamanan, atau operator, lengkap dengan kebutuhan orang per hari.</x-nq.empty-state>
                @else
                    <div class="nq-akd-gulir" role="region" aria-label="Petugas per hari" tabindex="0">
                        <table class="nq-uj-tabel">
                            <thead><tr><th scope="col">Tugas</th>@foreach ($hari as $d => $label)<th scope="col">{{ $label }}</th>@endforeach</tr></thead>
                            <tbody>
                                @foreach ($tugas as $t)
                                    <tr wire:key="tg-{{ $t->id }}">
                                        <th scope="row">{{ $t->nama }}
                                            <small>{{ $t->jk ? ($t->jk->value === 'L' ? 'putra' : 'putri') : '' }}{{ $t->boleh_rangkap ? ' · boleh rangkap' : '' }}</small>
                                            @if ($kelola)<br><button type="button" class="nq-uj-taut" wire:click="mountAction('tugas', { id: {{ $t->id }} })">Ubah</button>
                                                <button type="button" class="nq-uj-taut" wire:click="mountAction('hapusTugas', { id: {{ $t->id }} })">Hapus</button>@endif
                                        </th>
                                        @foreach ($hari as $d => $label)
                                            @php $butuh = $t->kebutuhan[$d] ?? 0; $isi = $t->petugas->filter(fn ($p) => $p->tanggal->toDateString() === $d); @endphp
                                            <td>
                                                @if ($butuh > 0)
                                                    @if ($isi->count() < $butuh)<x-nq.status jenis="warn"><span class="nq-angka">{{ $isi->count() }}/{{ $butuh }}</span></x-nq.status>
                                                    @else<x-nq.status jenis="ok"><span class="nq-angka">{{ $isi->count() }}/{{ $butuh }}</span></x-nq.status>@endif
                                                    @foreach ($isi as $p)
                                                        <span class="nq-uj-orang">{{ $p->pegawai?->user->name ?? $p->santri?->nama ?? $p->nama_lain }}@if ($p->otomatis)<small> · otomatis</small>@endif
                                                            @if ($kelola)<button type="button" class="nq-uj-taut" aria-label="Hapus petugas" wire:click="mountAction('hapusPetugas', { id: {{ $p->id }} })">×</button>@endif</span>
                                                    @endforeach
                                                    @if ($kelola && $isi->count() < $butuh)<button type="button" class="nq-uj-taut" wire:click="mountAction('petugas', { tugas: {{ $t->id }}, tanggal: '{{ $d }}' })">Tambah</button>@endif
                                                @else<small>—</small>@endif
                                            </td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>
        @elseif ($honor)
            <p class="nq-uj-catatan"><x-nq.status jenis="info">Estimasi bruto</x-nq.status> Bukan dokumen pembayaran: pajak, kuitansi, dan jurnal diproses di modul Keuangan.</p>
            @if ($honor['tarif_kosong'] !== [])
                <p class="nq-uj-catatan"><x-nq.status jenis="warn">Tarif belum diisi: {{ implode(', ', $honor['tarif_kosong']) }}</x-nq.status></p>
            @endif
            <div class="nq-uj-bento" data-nq-tur="ujian-honor">
                <x-nq.ringkas-angka label="Total honor" :nilai="$rp($honor['total_honor'])" />
                <x-nq.ringkas-angka label="Total draf RAB" :nilai="$rp($honor['total_rab'])" />
                <x-nq.ringkas-angka label="Penerima" :nilai="count($honor['baris'])" />
            </div>
            <section class="nq-akd-lembar" aria-label="Draf RAB">
                <div class="nq-akd-bilah"><strong>Draf RAB</strong></div>
                <table class="nq-uj-tabel">
                    <thead><tr><th scope="col">Uraian</th><th scope="col" class="nq-angka">Volume</th><th scope="col" class="nq-angka">Harga</th><th scope="col" class="nq-angka">Jumlah</th></tr></thead>
                    <tbody>
                        @foreach ($honor['kategori'] as $k)
                            <tr><td>Honor {{ mb_strtolower($k['label']) }}</td><td class="nq-angka">{{ $k['volume'] }} {{ $k['satuan'] }}</td><td class="nq-angka">{{ $rp($k['tarif']) }}</td><td class="nq-angka">{{ $rp($k['jumlah']) }}</td></tr>
                        @endforeach
                        @foreach ($honor['rab_lain'] as $r)
                            <tr><td>{{ $r['uraian'] }}</td><td class="nq-angka">{{ $r['volume'] }} {{ $r['satuan'] }}</td><td class="nq-angka">{{ $rp($r['harga']) }}</td><td class="nq-angka">{{ $rp($r['jumlah']) }}</td></tr>
                        @endforeach
                    </tbody>
                    <tfoot><tr><th scope="row" colspan="3">Total</th><td class="nq-angka"><strong>{{ $rp($honor['total_rab']) }}</strong></td></tr></tfoot>
                </table>
            </section>
            <section class="nq-akd-lembar" aria-label="Rincian per orang">
                <div class="nq-akd-bilah"><strong>Rincian per orang</strong></div>
                <div class="nq-akd-gulir" role="region" aria-label="Rincian honor" tabindex="0">
                    <table class="nq-uj-tabel">
                        <thead><tr><th scope="col">Nama</th><th scope="col">Rincian</th><th scope="col" class="nq-angka">Jumlah</th></tr></thead>
                        <tbody>
                            @foreach ($honor['baris'] as $b)
                                <tr><td>{{ $b['nama'] }}</td>
                                    <td><small>{{ collect($b['rincian'])->map(fn ($n, $k) => $n.' '.\App\Queries\Ujian\EstimasiHonor::TARIF[$k][1].' '.mb_strtolower(\App\Queries\Ujian\EstimasiHonor::TARIF[$k][0]))->implode(' · ') }}</small></td>
                                    <td class="nq-angka">{{ $rp($b['jumlah']) }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endif
    </div>
</x-filament-panels::page>
