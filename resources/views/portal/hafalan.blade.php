@extends('layouts.portal-akun')

@section('title', 'Hafalan')

@section('isi')
    @php
        use App\Support\Tahfidz\HitungTahfidz;
        $h = $hafalan;
        $statusJenis = ['ok' => 'ok', 'warn' => 'warn', 'danger' => 'danger'];
        $statusLabel = ['ok' => 'Sesuai target', 'warn' => 'Sedikit tertinggal', 'danger' => 'Tertinggal', 'netral' => 'Belum ada target'];
    @endphp
    @if ($konteks->isWali())
        <nav class="nq-p-tab" aria-label="Hafalan & nilai">
            <a href="{{ route('portal.hafalan') }}" class="nq-aktif" aria-current="page">Hafalan</a>
            <a href="{{ route('portal.nilai') }}">Nilai & rapor</a>
        </nav>
    @endif

    <section class="nq-portal-kartu nq-p-lebar" aria-labelledby="judul-hafalan">
        <div class="nq-p-kepala-bagian">
            <h1 id="judul-hafalan" class="nq-p-judul">Peta hafalan 30 juz</h1>
            <x-nq.status :jenis="$statusJenis[$h['status']] ?? 'netral'">{{ $statusLabel[$h['status']] ?? 'Belum ada target' }}</x-nq.status>
        </div>
        <x-nq.arab tag="p" class="nq-p-ayat">خَيْرُكُمْ مَنْ تَعَلَّمَ الْقُرْآنَ وَعَلَّمَهُ</x-nq.arab>
        <p class="nq-p-redup nq-angka">{{ $h['juz_penuh'] }} juz penuh · {{ number_format($h['ayat_hafal'], 0, ',', '.') }} ayat · {{ number_format($h['persen_total'], 1, ',', '.') }}% mushaf
            @if ($h['target']) · target {{ $h['target'] }} @endif</p>
        <ol class="nq-p-juz" aria-label="Capaian per juz">
            @for ($j = 1; $j <= 30; $j++)
                @php($persen = HitungTahfidz::persenJuz($j, (int) ($h['per_juz'][$j - 1] ?? 0)))
                <li @class(['nq-penuh' => $persen >= 100, 'nq-target' => in_array($j, $h['juz_target'], true)]) style="--isi: {{ $persen }}%">
                    <span class="nq-angka">{{ $j }}</span>
                    <span class="nq-p-sr">Juz {{ $j }}: {{ $persen }}%</span>
                </li>
            @endfor
        </ol>
        <p class="nq-p-legenda"><span class="nq-p-legenda-penuh"></span> Penuh <span class="nq-p-legenda-sebagian"></span> Sebagian <span class="nq-p-legenda-target"></span> Target</p>
    </section>

    <section class="nq-portal-kartu nq-p-lebar" aria-labelledby="judul-setoran">
        <h2 id="judul-setoran" class="nq-p-judul">Setoran terakhir</h2>
        <ul class="nq-p-daftar">
            @forelse ($h['setoran'] as $s)
                <li class="nq-p-daftar-dua">
                    <div>
                        <strong>{{ $s['rentang'] }}</strong>
                        <span class="nq-p-redup nq-angka">{{ \Illuminate\Support\Carbon::parse($s['tanggal'])->translatedFormat('j M Y') }} · {{ $s['jenis'] }} · {{ $s['jumlah_ayat'] }} ayat</span>
                    </div>
                    <div class="nq-p-kanan">
                        @if ($s['surah_arab'])
                            <x-nq.arab class="nq-p-surah">{{ $s['surah_arab'] }}</x-nq.arab>
                        @endif
                        <x-nq.status :jenis="$s['lulus'] ? 'ok' : 'warn'">{{ $s['predikat'] }}{{ $s['lulus'] ? '' : ', perlu diulang' }}</x-nq.status>
                    </div>
                    @if ($s['catatan'] || $s['audio'])
                        <div class="nq-p-setoran-bukti">
                            @if ($s['catatan'])<p class="nq-p-redup">Catatan {{ mb_strtolower(istilah('ustadz')) }}: {{ $s['catatan'] }}</p>@endif
                            @if ($s['audio'])<x-nq.pemutar-audio :url="$s['audio']['url']" :durasi="$s['audio']['durasi']" :label="'Rekaman setoran '.$s['rentang']" />@endif
                        </div>
                    @endif
                </li>
            @empty
                <li><x-nq.empty-state ikon="centang">Belum ada setoran hafalan.</x-nq.empty-state></li>
            @endforelse
        </ul>
    </section>
@endsection
