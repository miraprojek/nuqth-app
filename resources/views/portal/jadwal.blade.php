@extends('layouts.portal-akun')

@section('title', 'Jadwal & tugas')

@section('isi')
    @php($hariNama = [1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Ahad'])
    @php($hariIni = (int) now()->isoWeekday())
    <section class="nq-portal-kartu nq-p-lebar" aria-labelledby="judul-jadwal">
        <h1 id="judul-jadwal" class="nq-p-judul">Jadwal pelajaran</h1>
        @if ($jadwal === [])
            <x-nq.empty-state ikon="kalender">Jadwal kelas belum disusun.</x-nq.empty-state>
        @else
            @foreach ($jadwal as $hari => $baris)
                <details class="nq-p-hari" @if ((int) $hari === $hariIni) open @endif>
                    <summary>{{ $hariNama[(int) $hari] ?? 'Hari '.$hari }} @if ((int) $hari === $hariIni) <x-nq.status jenis="zamrud">Hari ini</x-nq.status> @endif</summary>
                    <ul class="nq-p-daftar">
                        @foreach ($baris as $b)
                            <li class="nq-p-daftar-dua">
                                <div>
                                    <strong>{{ $b['mapel'] }}</strong>
                                    @if ($b['pengajar']) <span class="nq-p-redup">{{ $b['pengajar'] }}</span> @endif
                                </div>
                                <span class="nq-angka">{{ substr((string) $b['mulai'], 0, 5) }}–{{ substr((string) $b['selesai'], 0, 5) }}</span>
                            </li>
                        @endforeach
                    </ul>
                </details>
            @endforeach
        @endif
    </section>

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
