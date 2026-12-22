@extends('layouts.portal-akun')

@section('title', 'Nilai & rapor')

@section('isi')
    @if ($konteks->isWali())
        <nav class="nq-p-tab" aria-label="Hafalan & nilai">
            <a href="{{ route('portal.hafalan') }}">Hafalan</a>
            <a href="{{ route('portal.nilai') }}" class="nq-aktif" aria-current="page">Nilai & rapor</a>
        </nav>
    @endif

    <section class="nq-portal-kartu nq-p-lebar" aria-labelledby="judul-nilai">
        <h1 id="judul-nilai" class="nq-p-judul">Nilai semester berjalan</h1>
        @if ($mapel === [])
            <x-nq.empty-state ikon="kosong">Nilai semester ini belum diinput.</x-nq.empty-state>
        @else
            <table class="nq-p-tabel">
                <thead><tr><th scope="col">Mata pelajaran</th><th scope="col" class="nq-kanan">Rata-rata</th><th scope="col" class="nq-kanan">KKM</th></tr></thead>
                <tbody>
                    @foreach ($mapel as $m)
                        <tr>
                            <th scope="row">
                                {{ $m['nama'] }}
                                @if ($m['nama_arab'])
                                    <x-nq.arab class="nq-p-mapel-arab">{{ $m['nama_arab'] }}</x-nq.arab>
                                @endif
                            </th>
                            <td class="nq-kanan nq-angka">
                                {{ $m['rata'] === null ? '—' : number_format($m['rata'], 1, ',', '.') }}
                                @if ($m['rata'] !== null && $m['kkm'] !== null && $m['rata'] < $m['kkm'])
                                    <x-nq.status jenis="warn">Di bawah KKM</x-nq.status>
                                @endif
                            </td>
                            <td class="nq-kanan nq-angka">{{ $m['kkm'] ?? '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>

    <section class="nq-portal-kartu" aria-labelledby="judul-rapor">
        <h2 id="judul-rapor" class="nq-p-judul">Rapor & dokumen ber-QR</h2>
        <p class="nq-p-redup"><a class="nq-p-tautan" href="{{ route('portal.berkas') }}">Brankas berkas digital</a> · <a class="nq-p-tautan" href="{{ route('portal.ijazah') }}">Ijazah</a></p>
        <ul class="nq-p-daftar">
            @forelse ($rapor as $r)
                <li class="nq-p-daftar-dua">
                    <div>
                        <strong>{{ $r->tahun_ajaran }} · Semester {{ $r->semester }}</strong>
                        <span class="nq-p-redup">{{ $r->nomor }}</span>
                    </div>
                    @php
                        $terbit = $r->status === 'terbit';
                        $pondok = $r->tipe_rombel === 'pondok_tmi';
                        $dok = array_filter(['rapor' => $terbit ? ($pondok ? 'Rapor ID·AR·EN' : 'Rapor') : null, 'asts' => $pondok && $r->asts_diterbitkan_pada ? 'ASTS' : null,
                            'khs' => $pondok && $terbit ? 'KHS' : null, 'profil' => $terbit ? 'Profil' : null]);
                    @endphp
                    <div class="nq-p-aksi-dok" data-nq-tur="portal-dokumen">
                        @foreach ($dok as $jenis => $label)
                            <a class="nq-p-tombol nq-p-tombol-kecil" href="{{ route('portal.dokumen', [$jenis, $r->id]) }}" target="_blank" rel="noopener">
                                {!! \App\Filament\Support\IkonGaris::svg('unduh') !!} {{ $label }}
                            </a>
                        @endforeach
                    </div>
                </li>
            @empty
                <li><x-nq.empty-state ikon="kosong">Belum ada rapor yang diterbitkan.</x-nq.empty-state></li>
            @endforelse
        </ul>
    </section>
@endsection
