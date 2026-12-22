@php($persen = fn (int $n): string => $r['total'] === 0 ? '0%' : round($n / $r['total'] * 100).'%')
<x-filament-panels::page>
    <div class="nq nq-dasbor nq-akd">
        <div class="nq-akd-lembar">
            <div class="nq-akd-filter">
                <label class="nq-akd-label"><span>Kelompokkan menurut</span><x-filament::input.wrapper><x-filament::input.select wire:model.live="kelompok"><option value="angkatan_ke">Angkatan ke-</option><option value="angkatan">Tahun lulus</option></x-filament::input.select></x-filament::input.wrapper></label>
                <label class="nq-akd-label"><span>{{ $kelompok === 'angkatan' ? 'Tahun lulus' : 'Angkatan ke-' }}</span><x-filament::input.wrapper><x-filament::input.select wire:model.live="nilai"><option value="">Semua</option>@foreach ($pilihan as $v)<option value="{{ $v }}">{{ $v }}</option>@endforeach</x-filament::input.select></x-filament::input.wrapper></label>
                <label class="nq-akd-label"><span>Unit</span><x-filament::input.wrapper><x-filament::input.select wire:model.live="unit"><option value="">Semua</option>@foreach ($units as $id => $nama)<option value="{{ $id }}">{{ $nama }}</option>@endforeach</x-filament::input.select></x-filament::input.wrapper></label>
                <label class="nq-akd-label"><span>Jalur</span><x-filament::input.wrapper><x-filament::input.select wire:model.live="jalur"><option value="">Semua</option><option value="pondok_tmi">Pondok</option><option value="formal">Formal</option></x-filament::input.select></x-filament::input.wrapper></label>
            </div>
        </div>

        <section class="nq-kpi">
            @foreach ([['Alumni tercatat', $r['total'], $r['historis'].' dari masa sebelum aplikasi'], ['Akun Portal aktif', $r['akun'], $persen($r['akun']).' dari alumni tersaring'], ['Mengisi tracer', $r['tracer'], $persen($r['tracer']).' dari alumni tersaring'], ['Kota domisili terbanyak', array_key_first($r['kota']) ?? '–', ($r['kota'] === [] ? 0 : reset($r['kota'])).' alumni']] as [$label, $angka, $ket])
                <div class="nq-kpi-kartu"><span class="nq-kpi-label">{{ $label }}</span><strong class="nq-kpi-angka">{{ is_int($angka) ? number_format($angka, 0, ',', '.') : $angka }}</strong><span class="nq-kpi-ket">{{ $ket }}</span></div>
            @endforeach
        </section>

        <div class="nq-an-grid">
            @foreach ([[$kelompok === 'angkatan' ? 'Alumni per tahun lulus' : 'Alumni per angkatan', $perAngkatan, 'Isi Angkatan ke- di data alumni agar grafik ini terbaca.'], ['Kegiatan sekarang', $kegiatan, 'Terisi dari tracer study alumni.'], ['Kota domisili', $r['kota'], 'Isi kota di data alumni.']] as [$judul, $data, $kosong])
                <section class="nq-akd-lembar">
                    <h2 style="font-weight:700; margin-bottom:.75rem">{{ $judul }}</h2>
                    @if ($data === [])
                        <x-nq.empty-state ikon="kosong" judul="Belum ada data">{{ $kosong }}</x-nq.empty-state>
                    @else
                        <ul class="nq-al-batang">
                            @foreach ($data as $label => $n)<li><span title="{{ $label }}">{{ $label }}</span><i style="width: {{ round($n / max($data) * 100) }}%"></i><b>{{ $n }}</b></li>@endforeach
                        </ul>
                    @endif
                </section>
            @endforeach
            <section class="nq-akd-lembar">
                <h2 style="font-weight:700; margin-bottom:.75rem">Terakhir ditambahkan</h2>
                <div class="nq-akd-gulir"><table class="nq-akd-tabel-biasa">
                    <thead><tr><th>Nama</th><th>Unit</th><th>Angkatan</th><th class="nq-akd-num">Lulus</th></tr></thead>
                    <tbody>@foreach ($baru as $a)<tr wire:key="al-{{ $a->id }}"><td>{{ $a->nama }}</td><td>{{ $a->unit?->kode ?? '–' }}</td><td>{{ $a->angkatan_ke ? 'Ke-'.$a->angkatan_ke : '–' }}</td><td class="nq-akd-num nq-angka">{{ $a->angkatan }}</td></tr>@endforeach</tbody>
                </table></div>
            </section>
        </div>
    </div>
</x-filament-panels::page>
