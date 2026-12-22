@extends('layouts.portal-akun')

@section('title', 'Ijazah')

@section('isi')
    @php($S = \App\Enums\StatusPengajuanIjazah::class)
    <section class="nq-portal-kartu" aria-labelledby="judul-ijazah">
        <h1 id="judul-ijazah" class="nq-p-judul">Ijazah</h1>
        <ul class="nq-p-daftar">
            @forelse ($ijazah as $i)
                <li class="nq-p-daftar-dua">
                    <div><strong>{{ $i->jenis->getLabel() }} {{ $i->unit->kode }}</strong><span class="nq-p-redup nq-p-ket">{{ $i->serial_no }}</span>
                        @if ($i->dokumen_verifikasi_id === null)<x-nq.status jenis="warn">Menunggu verifikasi TU</x-nq.status>
                        @elseif ($i->verifikasi->status === \App\Enums\StatusDokumenVerifikasi::Dicabut)<x-nq.status jenis="danger">Dicabut</x-nq.status>
                        @else<x-nq.status jenis="ok">Terverifikasi</x-nq.status>@endif</div>
                    @if ($i->dokumen_verifikasi_id !== null && $i->verifikasi->status !== \App\Enums\StatusDokumenVerifikasi::Dicabut)
                        <a class="nq-p-tombol nq-p-tombol-kecil" target="_blank" rel="noopener" href="{{ route('portal.dokumen', [$i->jenis === \App\Enums\JenisIjazah::Pondok ? 'ijazah' : 'ijazah-umum', $i->id]) }}">{!! \App\Filament\Support\IkonGaris::svg('unduh') !!} Unduh</a>
                    @endif
                </li>
            @empty
                <li><x-nq.empty-state ikon="kosong">Belum ada ijazah di arsip digital.</x-nq.empty-state></li>
            @endforelse
        </ul>
    </section>

    <section class="nq-portal-kartu" aria-labelledby="judul-ajuan">
        <h2 id="judul-ajuan" class="nq-p-judul">Pengajuan ijazah pondok</h2>
        @if ($pengajuan)
            <p><x-nq.status :jenis="match ($pengajuan->status) { $S::Terbit => 'ok', $S::Ditolak => 'danger', $S::Terverifikasi => 'info', default => 'warn' }">{{ $pengajuan->status->getLabel() }}</x-nq.status>
                <span class="nq-p-redup">Diajukan {{ $pengajuan->diajukan_pada->translatedFormat('j F Y') }}</span></p>
            @if ($pengajuan->status === $S::Ditolak)<p class="nq-p-catatan">Alasan: {{ $pengajuan->alasan_tolak }}</p>@endif
            @if ($syarat !== [])
                <ul class="nq-p-daftar">
                    @foreach ($syarat as $c)
                        <li><strong>{{ $c['label'] }}</strong> <x-nq.status :jenis="$c['lolos'] ? 'ok' : 'warn'">{{ $c['lolos'] ? 'Selesai' : 'Belum' }}</x-nq.status>
                            @foreach ($c['rincian'] as $r)<span class="nq-p-redup nq-p-ket">{{ $r }}</span>@endforeach</li>
                    @endforeach
                </ul>
            @endif
        @endif
        @if ($bolehAjukan)
            @can('portal.ijazah_ajukan')
                <form method="POST" action="{{ route('portal.ijazah.ajukan') }}" class="nq-p-form">
                    @csrf
                    <label>Catatan (opsional)<textarea name="catatan" rows="2" maxlength="500">{{ old('catatan') }}</textarea></label>
                    @error('santri_id') <span class="nq-p-galat">{{ $message }}</span> @enderror
                    <button type="submit" class="nq-p-tombol">Ajukan ijazah</button>
                </form>
            @endcan
        @elseif (! $pengajuan)
            <p class="nq-p-redup">{{ $santri === null ? 'Data belajar Anda berasal dari masa sebelum aplikasi ini, jadi pengajuan daring belum tersedia. Hubungi tata usaha untuk salinan atau legalisasi ijazah.' : 'Pengajuan dibuka setelah dinyatakan lulus pada jalur Pondok.' }}</p>
        @endif
    </section>
@endsection
