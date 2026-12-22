@extends('layouts.portal-akun')

@section('title', 'Jadwal & tugas')

@section('isi')
    <section class="nq-portal-kartu nq-p-lebar" aria-labelledby="judul-jadwal">
        <h1 id="judul-jadwal" class="nq-p-judul">Jadwal pelajaran</h1>
        @if ($duaRombel)
            <nav class="nq-segmen" aria-label="Saring jadwal menurut jalur" style="margin-top:.75rem">
                @foreach (\App\Queries\Akademik\JadwalGabungan::FILTER as $kunci => $label)
                    <a href="{{ route('portal.jadwal', $kunci === 'gabungan' ? [] : ['jalur' => $kunci]) }}" @if ($jalur === $kunci) aria-current="true" @endif>{{ $label }}</a>
                @endforeach
            </nav>
        @endif
        @if ($jadwal === [])
            <x-nq.empty-state ikon="kalender">Jadwal kelas belum disusun.</x-nq.empty-state>
        @else
            <x-nq.linimasa-jadwal :jadwal="$jadwal" />
        @endif
    </section>

    @if ($ujian['tulis'] !== [] || $ujian['lisan'] !== [])
        <section class="nq-portal-kartu" id="ujian" aria-labelledby="judul-ujian">
            <h2 id="judul-ujian" class="nq-p-judul">Jadwal ujian</h2>
            <ul class="nq-p-daftar">
                @foreach ($ujian['tulis'] as $u)
                    <li class="nq-p-daftar-dua">
                        <div><strong>{{ $u['mapel'] }}</strong><span class="nq-p-redup">Tulis{{ $u['ruang'] ? ' · '.$u['ruang'] : '' }}{{ $u['kursi'] ? ' · kursi '.$u['kursi'] : '' }}</span></div>
                        <span class="nq-angka">{{ $u['tanggal']->translatedFormat('D j M') }} {{ $u['mulai']->format('H.i') }}</span>
                    </li>
                @endforeach
                @foreach ($ujian['lisan'] as $u)
                    <li class="nq-p-daftar-dua">
                        <div><strong>{{ $u['mapel'] }}</strong><span class="nq-p-redup">Lisan · pos {{ $u['pos'] }}{{ $u['ruang'] ? ' · '.$u['ruang'] : '' }} · urutan ke-{{ $u['nomor'] }}</span></div>
                        <span class="nq-angka">{{ $u['tanggal']->translatedFormat('D j M') }}@if ($u['jam']) ± {{ $u['jam']->format('H.i') }}@endif</span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    <section class="nq-portal-kartu" id="tugas" aria-labelledby="judul-tugas">
        <h2 id="judul-tugas" class="nq-p-judul">Tugas</h2>
        <ul class="nq-p-daftar">
            @forelse ($tugas as $t)
                @php($tenggat = \Illuminate\Support\Carbon::parse($t->tenggat))
                <li class="nq-p-daftar-dua">
                    <div><strong>{{ $t->judul }}</strong><span class="nq-p-redup">{{ $t->mapel }}</span></div>
                    <x-nq.status :jenis="$tenggat->isPast() ? 'danger' : ($tenggat->diffInHours(now(), true) < 48 ? 'warn' : 'info')">{{ $tenggat->translatedFormat('j M H:i') }}</x-nq.status>
                </li>
            @empty
                <li><x-nq.empty-state ikon="centang">Tidak ada tugas yang menunggu.</x-nq.empty-state></li>
            @endforelse
        </ul>
    </section>
@endsection
