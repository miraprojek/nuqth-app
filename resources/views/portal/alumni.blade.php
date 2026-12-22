@extends('layouts.portal-akun')

@section('title', 'Beranda alumni')

@section('isi')
    @if ($tawaranTur ?? null)
        <div class="nq-p-lebar"><x-nq.tawaran-tur :skenario="$tawaranTur" :judul="\App\Support\Tur\RegistriTur::semua()[$tawaranTur]['ringkas']" /></div>
    @endif
    <section class="nq-portal-kartu nq-p-lebar" aria-labelledby="judul-alumni" data-nq-tur="portal-ringkas">
        <h1 id="judul-alumni" class="nq-p-judul">Data alumni</h1>
        <dl class="nq-p-ringkas">
            <div><dt>Angkatan</dt><dd class="nq-angka">{{ $alumni?->angkatan_ke ? 'Ke-'.$alumni->angkatan_ke : '—' }}</dd><span class="nq-p-redup">{{ $alumni?->nama_angkatan ?? 'Nama angkatan belum diisi' }}</span></div>
            <div><dt>Tahun lulus</dt><dd class="nq-angka">{{ $alumni?->angkatan ?? '—' }}</dd><span class="nq-p-redup">{{ $alumni?->unit?->nama }}</span></div>
            <div><dt>Ijazah tersimpan</dt><dd class="nq-angka">{{ $ijazah->whereNotNull('dokumen_verifikasi_id')->count() }}</dd>
                @if ($ijazah->whereNull('dokumen_verifikasi_id')->isNotEmpty())<x-nq.status jenis="warn">{{ $ijazah->whereNull('dokumen_verifikasi_id')->count() }} menunggu verifikasi</x-nq.status>@endif</div>
            <div><dt>Riwayat kegiatan</dt><dd class="nq-angka">{{ $alumni?->riwayat_count ?? 0 }}</dd><a class="nq-p-tautan" href="{{ route('portal.tracer') }}">{{ ($alumni?->riwayat_count ?? 0) > 0 ? 'Perbarui' : 'Isi sekarang' }}</a></div>
        </dl>
    </section>
    <section class="nq-portal-kartu" aria-labelledby="judul-info">
        <h2 id="judul-info" class="nq-p-judul">Lowongan, beasiswa & kegiatan</h2>
        <ul class="nq-p-daftar">
            @forelse ($info as $i)
                <li><strong>{{ $i->judul }}</strong><span class="nq-p-redup">{{ \Illuminate\Support\Str::limit(strip_tags((string) $i->isi), 140) }}</span>
                    @if ($i->tautan && str_starts_with($i->tautan, 'http'))<a class="nq-p-tautan" href="{{ $i->tautan }}" target="_blank" rel="noopener noreferrer">Buka tautan</a>@endif</li>
            @empty
                <li><x-nq.empty-state ikon="kosong">Belum ada info baru.</x-nq.empty-state></li>
            @endforelse
        </ul>
    </section>
    <section class="nq-portal-kartu" aria-labelledby="judul-kabar">
        <h2 id="judul-kabar" class="nq-p-judul">Pengumuman</h2>
        <ul class="nq-p-daftar">
            @forelse ($pengumuman as $p)
                <li><strong>{{ $p->judul }}</strong></li>
            @empty
                <li class="nq-p-redup">Belum ada pengumuman.</li>
            @endforelse
        </ul>
        <a class="nq-p-tautan" href="{{ route('portal.pesan') }}">Pesan & bantuan</a>
    </section>
@endsection
