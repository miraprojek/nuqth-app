@php($f = fn (float|int|null $n, int $d = 0): string => $n === null ? '–' : \App\Support\Format\AngkaId::nilai($n, $d))
<x-filament-panels::page>
    <div class="nq nq-dasbor nq-akd">
    @if ($h === null)
        <x-filament::section>
            <div class="nq-akd-filter">
                <label class="nq-akd-label"><span>Cari nama atau NIS</span><x-filament::input.wrapper><x-filament::input type="search" wire:model.live.debounce.400ms="cari" /></x-filament::input.wrapper></label>
                <label class="nq-akd-label"><span>Sesi</span><x-filament::input.wrapper><x-filament::input.select wire:model.live="sesi"><option value="">Semua</option>@foreach ($pilihanSesi as $id => $nama)<option value="{{ $id }}">{{ $nama }}</option>@endforeach</x-filament::input.select></x-filament::input.wrapper></label>
            </div>
        </x-filament::section>
        <x-filament::section heading="Hasil">
            @if ($daftar->isEmpty())
                <x-nq.empty-state ikon="kosong" judul="Tidak ada hasil">Ubah saringan, atau tunggu angket selesai diisi.</x-nq.empty-state>
            @else
                <div class="nq-akd-gulir"><table class="nq-akd-tabel-biasa">
                    <thead><tr><th>Nama</th><th>Kelas</th><th>Sesi</th><th>Profil</th><th>Tanggal</th></tr></thead>
                    <tbody>@foreach ($daftar as $x)
                        <tr wire:key="h-{{ $x->id }}"><td><button type="button" class="nq-pot-tautan" wire:click="buka({{ $x->id }})">{{ $x->santri->nama }}</button><br><span class="nq-pot-redup nq-angka">{{ $x->santri->nis }}</span></td>
                            <td>{{ $x->kelas?->nama ?? '–' }}</td><td>{{ $x->sesi->nama }}<br><span class="nq-pot-redup">{{ $x->responden->getLabel() }}</span></td>
                            <td>{{ $x->label_profil ?? ($x->skor_total === null ? '–' : ($x->jenis_analisis === 'PENALARAN' ? 'Skor Penalaran (bukan IQ): '.$f($x->skor_total).' benar' : $x->jenis_analisis.' '.$f($x->skor_total).'%')) }} @if ($x->flag_kualitas !== [])<x-nq.status jenis="warn">Tinjau</x-nq.status>@endif</td><td>{{ $x->dihitung_at->translatedFormat('j M Y') }}</td></tr>
                    @endforeach</tbody>
                </table></div>
                {{ $daftar->links() }}
            @endif
        </x-filament::section>
    @else
        @php($nama = array_column($banding, 'nama', 'kode'))
        <x-filament::section>
            <div class="nq-pot-kepala">
                <div>
                    <button type="button" class="nq-pot-tautan" wire:click="buka(null)">← Semua hasil</button>
                    <h2 class="text-lg font-bold">{{ $h->santri->nama }}</h2>
                    <span class="nq-pot-redup">{{ $h->santri->nis }} · {{ $h->kelas?->nama ?? '–' }} · {{ $h->sesi->nama }} · {{ $h->dihitung_at->translatedFormat('j F Y') }}</span>
                </div>
                <div class="nq-pot-aksi">
                    @if ($h->label_profil)<x-nq.status jenis="zamrud">{{ $h->label_profil }}</x-nq.status>@endif
                    @if ($h->dokumen_verifikasi_id !== null && \App\Filament\Support\Aksi::bisa('potensi.cetak'))
                        <x-filament::button tag="a" icon="heroicon-o-arrow-down-tray" :href="route('filament.admin.potensi.individu', $h->id)" target="_blank" data-nq-tur="potensi-pdf">Laporan PDF</x-filament::button>
                    @endif
                </div>
            </div>
            @if ($h->flag_kualitas !== [])<p style="margin-top: .75rem"><x-nq.status jenis="warn">{{ $h->narasi['paragraf']['kualitas'] ?? 'Jawaban perlu ditinjau.' }}</x-nq.status></p>@endif
        </x-filament::section>
        <div class="nq-an-grid">
            <x-filament::section heading="Profil" class="nq-an-radar">{!! \App\Support\Grafik\GrafikSvg::radar(array_column($banding, 'nama'), [['nama' => 'Skor', 'nilai' => array_column($banding, 'persen')], ...(in_array(null, array_column($banding, 'rata'), true) ? [] : [['nama' => 'Rata-rata kelas', 'nilai' => array_column($banding, 'rata')]])]) !!}</x-filament::section>
            <x-filament::section :heading="$km ? 'Skor dan posisi di kelas' : ($h->jenis_analisis === 'PENALARAN' ? 'Skor Penalaran (bukan IQ)' : 'Skor per bidang')" :description="$h->jenis_analisis === 'PENALARAN' ? ($h->persentil === null ? 'Norma kelompok belum tersedia (minimal 30 peserta).' : 'Persentil '.$f($h->persentil).' pada kelompok norma pondok.') : null">
                <div class="nq-akd-gulir"><table class="nq-akd-tabel-biasa">
                    <thead><tr><th>{{ $km ? 'Kecerdasan' : 'Bidang' }}</th><th class="nq-akd-num">Skor</th><th class="nq-akd-num">Persen</th><th>Kategori</th>@if ($km)<th class="nq-akd-num">Selisih kelas</th><th class="nq-akd-num">Persentil</th>@endif</tr></thead>
                    <tbody>@foreach (collect($banding)->sortBy(fn ($b) => array_search($b['kode'], $h->urutan, true)) as $b)<tr><td>{{ $b['nama'] }} @if ($b['dominan'])<x-nq.status jenis="ok">Dominan</x-nq.status>@endif</td><td class="nq-akd-num">{{ $f($b['skor']) }}/{{ $f($b['maks']) }}</td><td class="nq-akd-num">{{ $f($b['persen']) }}</td><td>{{ $b['band'] }}</td>@if ($km)<td class="nq-akd-num">{{ $b['selisih'] === null ? '–' : ($b['selisih'] > 0 ? '+' : '').$f($b['selisih'], 1) }}</td><td class="nq-akd-num">{{ $f($b['persentil']) }}</td>@endif</tr>@endforeach</tbody>
                </table></div>
            </x-filament::section>
        </div>
        @if (($h->narasi['paragraf'] ?? []) !== [])
            <x-filament::section heading="Narasi"><div class="nq-pot-narasi">{{-- MySQL mengurutkan ulang kunci JSON, jadi urutan baca ditulis tetap (sama dengan PDF). --}}@foreach (['ringkasan', 'intensitas', 'kombinasi', 'posisi', 'kekuatan', 'pengembangan', 'gaya', 'ortu', 'guru', 'penutup'] as $k)@isset($h->narasi['paragraf'][$k])<p>{{ $h->narasi['paragraf'][$k] }}</p>@endisset @endforeach<p class="nq-pot-redup">{{ $h->narasi['disclaimer'] ?? $h->instrumen->disclaimer }}</p></div></x-filament::section>
        @endif
        <div class="nq-an-grid">
            <x-filament::section heading="Triangulasi" description="Bidang yang disepakati minimal dua sumber lebih dapat dipercaya.">
                @if (count($tri['sumber']) < 2)
                    <p class="nq-pot-redup">Belum ada angket dari pengamat lain pada tahun ajaran ini.</p>
                @else
                    <div class="nq-akd-gulir"><table class="nq-akd-tabel-biasa">
                        <thead><tr><th>Bidang</th>@foreach ($tri['sumber'] as $r => $x)<th class="nq-akd-num">{{ \App\Enums\RespondenPotensi::from($r)->getLabel() }}{{ $x['n'] > 1 ? ' ('.$x['n'].')' : '' }}</th>@endforeach<th>Sepakat</th></tr></thead>
                        <tbody>@foreach ($nama as $k => $l)<tr><td>{{ $l }}</td>@foreach ($tri['sumber'] as $x)<td class="nq-akd-num">{{ $f($x['persen'][$k] ?? null) }}{{ in_array($k, $x['dominan'], true) ? ' ★' : '' }}</td>@endforeach<td>@if (in_array($k, $tri['sepakat'], true))<x-nq.status jenis="ok">Sepakat</x-nq.status>@else – @endif</td></tr>@endforeach</tbody>
                    </table></div>
                    <p class="nq-pot-redup">★ = dominan menurut sumber itu.</p>
                @endif
            </x-filament::section>
            <x-filament::section heading="Riwayat">
                <div class="nq-akd-gulir"><table class="nq-akd-tabel-biasa">
                    <thead><tr><th>Periode</th><th>Kelas</th><th>Profil</th><th>Tiga teratas</th></tr></thead>
                    <tbody>@foreach ($riwayat as $r)<tr><td><button type="button" class="nq-pot-tautan" wire:click="buka({{ $r->id }})">{{ $r->sesi->tahunAjaran->nama }} {{ $r->sesi->semester->getLabel() }}</button></td><td>{{ $r->kelas?->nama ?? '–' }}</td><td>{{ $r->label_profil ?? '–' }}</td><td>{{ collect($r->urutan)->take(3)->map(fn ($k) => ($nama[$k] ?? $k).' '.$f($r->persen[$k]))->implode(', ') }}</td></tr>@endforeach</tbody>
                </table></div>
            </x-filament::section>
        </div>
    @endif
    </div>
</x-filament-panels::page>
