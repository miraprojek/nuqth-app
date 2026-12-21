@extends('layouts.portal-akun')

@section('title', 'Beranda')

@section('isi')
    @php($r = $ringkas)
    @if ($tawaranTur ?? null)
        <div class="nq-p-lebar"><x-nq.tawaran-tur :skenario="$tawaranTur" :judul="\App\Support\Tur\RegistriTur::semua()[$tawaranTur]['ringkas']" /></div>
    @endif
    @if ($ujian !== [])
        <section class="nq-portal-kartu nq-p-lebar" aria-labelledby="judul-ujian">
            <h2 id="judul-ujian" class="nq-p-judul">Ujian</h2>
            @foreach ($ujian as $u)
                <article class="nq-p-ujian">
                    <div>
                        <h3>{{ $u['judul'] }}</h3>
                        <p class="nq-p-redup">{{ $u['mapel'] }} · <span class="nq-angka">{{ $u['waktu'] }}</span></p>
                        <x-nq.status :jenis="$u['lencana']">{{ $u['keadaan'] }}</x-nq.status>
                    </div>
                    <a href="{{ route('cbt.ruang', ['peserta' => $u['id']]) }}" class="nq-p-tautan">{{ $u['aksi'] }}</a>
                </article>
            @endforeach
        </section>
    @endif
    <section class="nq-portal-kartu nq-p-lebar" aria-labelledby="judul-ringkas" data-nq-tur="portal-ringkas">
        <h1 id="judul-ringkas" class="nq-p-judul">Ringkasan {{ mb_strtolower(istilah('santri')) }}</h1>
        <dl class="nq-p-ringkas">
            <div>
                <dt>Kehadiran 30 hari</dt>
                <dd class="nq-angka">{{ $r['kehadiran_30'] === null ? '—' : number_format($r['kehadiran_30'], 1, ',', '.').'%' }}</dd>
                @if ($r['alpa_30'] > 0)
                    <x-nq.status jenis="danger">{{ $r['alpa_30'] }} kali alpa</x-nq.status>
                @elseif ($r['kehadiran_30'] !== null)
                    <x-nq.status jenis="ok">Tanpa alpa</x-nq.status>
                @endif
            </div>
            <div>
                <dt>Hafalan</dt>
                <dd class="nq-angka">{{ $r['juz_penuh'] }} juz</dd>
                <span class="nq-p-redup nq-angka">{{ number_format($r['persen_hafalan'], 1, ',', '.') }}% mushaf</span>
            </div>
            <div>
                <dt>Rata-rata nilai</dt>
                <dd class="nq-angka">{{ $r['nilai_rata'] === null ? '—' : number_format($r['nilai_rata'], 1, ',', '.') }}</dd>
                <span class="nq-p-redup">semester berjalan</span>
            </div>
            <div>
                <dt>Sisa tagihan</dt>
                <dd class="nq-angka">{{ \App\Accounting\Rupiah::format($r['sisa_tagihan']) }}</dd>
                @if ($r['tagihan_belum'] > 0)
                    <x-nq.status jenis="warn">{{ $r['tagihan_belum'] }} belum lunas</x-nq.status>
                @else
                    <x-nq.status jenis="ok">Lunas</x-nq.status>
                @endif
            </div>
        </dl>
        @if ($r['izin_aktif'])
            <p class="nq-p-catatan"><x-nq.status jenis="info">Sedang izin di luar pondok</x-nq.status></p>
        @endif
    </section>

    <section class="nq-portal-kartu" aria-labelledby="judul-akses">
        <h2 id="judul-akses" class="nq-p-judul">Akses cepat</h2>
        <ul class="nq-p-akses">
            @foreach ($akses as $a)
                <li>
                    <a href="{{ $a['url'] }}">
                        <span class="nq-p-akses-ikon" aria-hidden="true">{!! \App\Filament\Support\IkonGaris::svg($a['ikon']) !!}</span>
                        <span>{{ $a['label'] }}</span>
                    </a>
                </li>
            @endforeach
        </ul>
    </section>

    <section class="nq-portal-kartu" aria-labelledby="judul-pengumuman">
        <div class="nq-p-kepala-bagian">
            <h2 id="judul-pengumuman" class="nq-p-judul">Pengumuman</h2>
            <a href="{{ route('portal.pesan') }}" class="nq-p-tautan">Semua</a>
        </div>
        @forelse ($pengumuman as $p)
            <article class="nq-p-pengumuman">
                <h3>{{ $p->judul }}</h3>
                <time datetime="{{ $p->dikirim_pada?->toDateString() }}">{{ $p->dikirim_pada?->translatedFormat('j M Y') }}</time>
                <p>{{ \Illuminate\Support\Str::limit(strip_tags($p->isi), 140) }}</p>
            </article>
        @empty
            <x-nq.empty-state ikon="centang">Belum ada pengumuman baru.</x-nq.empty-state>
        @endforelse
    </section>
@endsection
