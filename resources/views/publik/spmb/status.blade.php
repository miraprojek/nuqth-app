@extends('layouts.publik')

@section('title', 'Cek Status Kelulusan')
@section('nav-aktif', 'spmb')

@section('content')
    <div class="nq-halaman nq-wadah nq-spmb" style="max-width: 860px">
        <header class="nq-halaman-kepala">
            <span class="nq-label-atas">SPMB Online</span>
            <h1 class="nq-judul-editorial">Cek status kelulusan</h1>
        </header>

        @if (session('pesan'))
            <p class="nq-pesan nq-pesan--ok" role="status">{{ session('pesan') }}</p>
        @endif

        @if ($p === null)
            <form method="post" action="{{ route('spmb.status.cek') }}" class="nq-kartu-form" novalidate>
                @csrf
                <div class="nq-medan-baris">
                    <div class="nq-medan">
                        <label for="nomor">Nomor pendaftaran</label>
                        <input id="nomor" name="nomor" value="{{ old('nomor') }}" required placeholder="SPMB-2027-00001" class="nq-nomor" autocomplete="off" @error('nomor') aria-invalid="true" @enderror>
                        @error('nomor') <p class="nq-galat">{{ $message }}</p> @enderror
                    </div>
                    <div class="nq-medan">
                        <label for="tanggal_lahir">Tanggal lahir calon {{ mb_strtolower(istilah('santri')) }}</label>
                        <input type="date" id="tanggal_lahir" name="tanggal_lahir" required @error('tanggal_lahir') aria-invalid="true" @enderror>
                        @error('tanggal_lahir') <p class="nq-galat">{{ $message }}</p> @enderror
                    </div>
                </div>
                <button type="submit" class="nq-pil nq-pil--obsidian">Lihat Status <x-nq.ikon nama="panah" /></button>
            </form>
        @else
            @php
                $tahap = $p->status->tahap();
                $lini = ['Pendaftaran diterima', 'Berkas terverifikasi', 'Pengumuman hasil', 'Daftar ulang'];
                $terkini = $p->dokumenTerkini();
            @endphp
            <section class="nq-kartu-form nq-status-kartu" aria-labelledby="judul-status">
                <div class="nq-status-kepala">
                    <div>
                        <p class="nq-nomor">{{ $p->nomor }}</p>
                        <h2 id="judul-status">{{ $p->nama }}</h2>
                        <p class="nq-bantuan">{{ $p->gelombang->nama }} · Jalur {{ $p->jalur->nama }}</p>
                    </div>
                    <x-nq.status :jenis="$p->status->lencana()">{{ $p->status->getLabel() }}</x-nq.status>
                </div>

                <ol class="nq-lini" aria-label="Tahapan">
                    @foreach ($lini as $i => $l)
                        <li @class(['is-selesai' => $i < $tahap || ($i === $tahap && $tahap === 3), 'is-kini' => $i === $tahap && $tahap < 3])
                            @if ($i === $tahap) aria-current="step" @endif>
                            <span class="nq-lini-titik" aria-hidden="true">{{ $i < $tahap ? '✓' : $i + 1 }}</span>
                            <span>{{ $l }}</span>
                        </li>
                    @endforeach
                </ol>

                @switch($p->status)
                    @case(\App\Enums\StatusPendaftar::Diterima)
                        <p class="nq-pesan nq-pesan--ok"><strong>Selamat, {{ $p->nama }} dinyatakan diterima.</strong> Silakan lakukan daftar ulang di sekretariat panitia
                            @if ($p->gelombang->biaya_daftar_ulang) dengan biaya daftar ulang <span class="nq-angka">Rp {{ number_format($p->gelombang->biaya_daftar_ulang, 0, ',', '.') }}</span>@endif.
                            Setelah daftar ulang, tautan akun Portal dikirim ke WhatsApp {{ mb_strtolower(istilah('wali')) }}.</p>
                        @break
                    @case(\App\Enums\StatusPendaftar::Cadangan)
                        <p class="nq-pesan nq-pesan--info">{{ $p->nama }} berada di daftar cadangan. Panitia akan menghubungi bila ada kursi kosong.</p>
                        @break
                    @case(\App\Enums\StatusPendaftar::Ditolak)
                        <p class="nq-pesan nq-pesan--info">Mohon maaf, {{ $p->nama }} belum dapat diterima pada gelombang ini. Terima kasih telah mendaftar.</p>
                        @break
                    @case(\App\Enums\StatusPendaftar::MenjadiSantri)
                        <p class="nq-pesan nq-pesan--ok">Daftar ulang selesai. {{ $p->nama }} kini terdaftar sebagai {{ mb_strtolower(istilah('santri')) }}. Masuk ke <a href="{{ route('portal') }}">Portal</a> untuk informasi selanjutnya.</p>
                        @break
                    @case(\App\Enums\StatusPendaftar::Perbaikan)
                        <p class="nq-pesan nq-pesan--galat"><strong>Perlu perbaikan.</strong> {{ $p->catatan_panitia }}</p>
                        @break
                    @case(\App\Enums\StatusPendaftar::Terverifikasi)
                        <p class="nq-pesan nq-pesan--info">Berkas lengkap dan sah. Ikuti tes seleksi sesuai jadwal panitia. @if ($p->gelombang->pengumuman_pada) Hasil diumumkan {{ $p->gelombang->pengumuman_pada->translatedFormat("j F Y") }}. @endif</p>
                        @break
                    @case(\App\Enums\StatusPendaftar::Batal)
                        <p class="nq-pesan nq-pesan--info">Pendaftaran ini dibatalkan. {{ $p->catatan_panitia }}</p>
                        @break
                    @default
                        <p class="nq-pesan nq-pesan--info">Berkas sedang diperiksa panitia.</p>
                @endswitch

                <h3 class="nq-subjudul">Berkas</h3>
                <ul class="nq-berkas-daftar">
                    @forelse ($terkini as $d)
                        <li>
                            <span>{{ $d->label() }}</span>
                            <x-nq.status :jenis="$d->status->lencana()">{{ $d->status->getLabel() }}</x-nq.status>
                            @if ($d->catatan)<small>{{ $d->catatan }}</small>@endif
                        </li>
                    @empty
                        <li><span>Belum ada berkas.</span></li>
                    @endforelse
                </ul>

                @if (in_array($p->status, [\App\Enums\StatusPendaftar::Baru, \App\Enums\StatusPendaftar::Perbaikan], true))
                    <form method="post" action="{{ route('spmb.status.berkas') }}" enctype="multipart/form-data" class="nq-unggah-ulang">
                        @csrf
                        <div class="nq-medan-baris">
                            <div class="nq-medan">
                                <label for="jenis">Jenis berkas</label>
                                <select id="jenis" name="jenis" required>
                                    @foreach ($dokumenLabel as $k => $l)
                                        <option value="{{ $k }}" @selected(($terkini[$k] ?? null)?->status === \App\Enums\StatusDokumenSpmb::Perbaiki)>{{ $l }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="nq-medan">
                                <label for="berkas">Berkas pengganti / tambahan</label>
                                <input type="file" id="berkas" name="berkas" required accept="application/pdf,image/jpeg,image/png,image/webp" @error('berkas') aria-invalid="true" @enderror>
                                @error('berkas') <p class="nq-galat">{{ $message }}</p> @enderror
                                @error('path') <p class="nq-galat">{{ $message }}</p> @enderror
                            </div>
                        </div>
                        <button type="submit" class="nq-pil nq-pil--obsidian"><x-nq.ikon nama="unggah" /> Unggah</button>
                    </form>
                @endif

                <div class="nq-langkah-aksi">
                    <a href="{{ $p->urlBukti() }}" class="nq-pil nq-pil--garis">Bukti pendaftaran</a>
                    <form method="post" action="{{ route('spmb.status.keluar') }}">@csrf<button type="submit" class="nq-pil nq-pil--garis">Cek nomor lain</button></form>
                </div>
            </section>
        @endif
    </div>
@endsection
