{{-- Denah tempat duduk (D-232): satu ruang satu halaman. Tinggi sel dan ukuran huruf dihitung dari jumlah baris × kolom (batas data 30 × 20). --}}
@include('dokumen.ujian._awal')
@forelse ($ruang as $r)
@php
    $lebar = ($lanskap ? 271 : 184) / $r->kolom;
    $tinggi = min(24, ($lanskap ? 118 : 205) / $r->baris);
    $isi = $peserta[$r->ruang_id] ?? collect();
    // Huruf monospace selebar 0,6 em: nomor terpanjang harus muat di dalam sel.
    $ptNo = round(max(3.2, min(8, ($lebar - 2) * 2.835 / (0.62 * max(8, $isi->max(fn ($p) => mb_strlen($p->no_peserta)) ?? 8)), $tinggi * 1.1)), 1);
    $pakaiNama = $tinggi >= 13 && $lebar >= 20;
    $huruf = max(8, (int) floor(($lebar - 2) * 2.835 / (6 * 0.62)));
@endphp
<div class="halaman">
    @include('dokumen.ujian._kepala', ['tambahan' => $r->ruang->nama])
    <p class="kecil ket tengah">{{ $r->baris }} baris × {{ $r->kolom }} kolom · {{ $isi->count() }} dari {{ $r->kapasitas() }} kursi terisi @if ($r->jk_khusus) · khusus {{ $r->jk_khusus->value === 'L' ? 'putra' : 'putri' }}@endif</p>
    <table style="width: 100%; border-collapse: collapse; margin-bottom: 3mm"><tr><td></td><td style="width: 70mm; background: #0B5D4B; color: #FFFFFF; text-align: center; font-weight: bold; font-size: 7.6pt; line-height: 1; padding: 1.8mm 0">DEPAN · MEJA PENGAWAS</td><td></td></tr></table>
    <table class="denah" style="width: 100%; table-layout: fixed; border-collapse: collapse">
        @for ($b = 0; $b < $r->baris; $b++)
            <tr>
                @for ($k = 1; $k <= $r->kolom; $k++)
                    @php $n = $b * $r->kolom + $k; $p = $isi[$n] ?? null; @endphp
                    <td style="height: {{ round($tinggi - .3, 2) }}mm; padding: 0; border: .6pt solid #CBD5D1; text-align: center; vertical-align: middle; line-height: 1.05; white-space: nowrap; background: {{ $p ? '#EBF3F0' : '#FFFFFF' }}">
                        @if ($pakaiNama)
                            <div style="font-size: 9pt; font-weight: bold; color: {{ $p ? '#0B5D4B' : '#5A6863' }}">{{ $n }}</div>
                            <div class="kode" style="font-size: {{ $ptNo }}pt; font-weight: bold">{{ $p?->no_peserta }}</div>
                            <div style="font-size: 6pt">{{ $p ? \Illuminate\Support\Str::limit($p->santri->nama, $huruf - 1, '…') : 'kosong' }}</div>
                            @if ($p && $tinggi >= 17)<div style="font-size: 5.6pt; color: #5A6863">{{ $p->kelas->nama }}</div>@endif
                        @elseif ($tinggi >= 8)
                            <div style="font-size: 6.4pt; font-weight: bold; color: #0B5D4B">{{ $n }}</div><div class="kode" style="font-size: {{ $ptNo }}pt">{{ $p->no_peserta ?? '–' }}</div>
                        @else
                            <span class="kode" style="font-size: {{ min($ptNo, 4.6) }}pt; line-height: 1">{{ $p->no_peserta ?? $n }}</span>
                        @endif
                    </td>
                @endfor
            </tr>
        @endfor
    </table>
</div>
@empty
@include('dokumen.ujian._kosong', ['pesan' => 'Belum ada ruang yang diatur untuk event ini.'])
@endforelse
@include('dokumen.ujian._akhir')
