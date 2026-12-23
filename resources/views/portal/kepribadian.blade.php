@extends('layouts.portal-akun')

@section('title', 'Laporan kepribadian')

{{-- Semua isi dari `data` beku, sama dengan PDF-nya (D-203). --}}
@section('isi')
    @php($p = fn (?float $n): string => $n === null ? '–' : \App\Support\Format\AngkaId::persen($n, 0))
    @forelse ($laporan as $l)
        @php($d = $l->data)
        <section class="nq-portal-kartu nq-p-lebar" aria-labelledby="kpr-{{ $l->id }}">
            <h1 id="kpr-{{ $l->id }}" class="nq-p-judul">Laporan kepribadian semester {{ $d['periode']['semester'] }} {{ $d['periode']['tahun'] }}</h1>
            <p class="nq-p-redup">{{ $d['kop']['unit'] }} · {{ $d['identitas']['kelas'] }} · terbit {{ $l->diterbitkan_at?->translatedFormat('j F Y') }}</p>
            <ul class="nq-p-daftar">
                <li class="nq-p-daftar-dua"><span>Kehadiran di kelas</span><strong class="nq-angka">{{ $p($d['kehadiran']['persen']) }}</strong></li>
                <li class="nq-p-daftar-dua"><span>Kehadiran di asrama</span><strong class="nq-angka">{{ $p($d['asrama']['persen']) }}</strong></li>
                <li class="nq-p-daftar-dua"><span>Hafalan</span><strong class="nq-angka">{{ $d['tahfidz']['juz_penuh'] }} juz</strong></li>
                <li class="nq-p-daftar-dua"><span>Setoran semester ini</span><strong class="nq-angka">{{ $d['tahfidz']['jumlah'] }} kali</strong></li>
                <li class="nq-p-daftar-dua"><span>Prestasi</span><strong class="nq-angka">{{ $d['prestasi']['total'] }}</strong></li>
                <li>
                    @if ($d['akhlak']['pelanggaran']['jumlah'] === 0)
                        <x-nq.status jenis="ok">Tidak ada catatan pelanggaran pada semester ini</x-nq.status>
                    @else
                        <div class="nq-p-daftar-dua"><span>Catatan pelanggaran</span><strong class="nq-angka">{{ $d['akhlak']['pelanggaran']['jumlah'] }} kali, {{ $d['akhlak']['pelanggaran']['poin'] }} poin</strong></div>
                    @endif
                </li>
                @foreach (['musyrif' => istilah('musyrif'), 'wali_kelas' => 'Wali kelas'] as $k => $label)
                    @if ($d['catatan'][$k])<li><strong>Catatan {{ mb_strtolower($label) }}</strong><span class="nq-p-ket">{{ $d['catatan'][$k] }}</span></li>@endif
                @endforeach
            </ul>
            <a class="nq-p-tombol" href="{{ route('portal.dokumen', ['laporan-kepribadian', $l->id]) }}" target="_blank" rel="noopener" data-nq-tur="portal-kepribadian">{!! \App\Filament\Support\IkonGaris::svg('unduh') !!} Unduh PDF</a>
        </section>
    @empty
        <section class="nq-portal-kartu nq-p-lebar"><h1 class="nq-p-judul">Laporan kepribadian</h1><x-nq.empty-state ikon="kosong">Belum ada laporan yang diterbitkan.</x-nq.empty-state></section>
    @endforelse
@endsection
