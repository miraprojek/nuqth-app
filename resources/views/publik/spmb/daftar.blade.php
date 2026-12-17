@extends('layouts.publik')

@section('title', 'SPMB Online')
@section('nav-aktif', 'spmb')

@php
    $langkah = ['Pilihan', 'Data calon '.mb_strtolower(istilah('santri')), 'Data '.mb_strtolower(istilah('wali')), 'Berkas', 'Kirim'];
    $gelAwal = old('spmb_gelombang_id', $awal['gelombang'] ?? $gelombang->first()?->id);
@endphp

@section('content')
    <div class="nq-halaman nq-wadah nq-spmb">
        <header class="nq-halaman-kepala">
            <span class="nq-label-atas">SPMB Online</span>
            <h1 class="nq-judul-editorial">Pendaftaran {{ mb_strtolower(istilah('santri')) }} baru</h1>
            <p>Lima langkah singkat dari ponsel. Siapkan foto/scan berkas. Setelah terkirim Anda mendapat nomor pendaftaran untuk cek status.</p>
        </header>

        @if ($gelombang->isEmpty())
            <div class="nq-kartu-form nq-spmb-tutup">
                <p class="nq-pesan nq-pesan--info" role="status">Pendaftaran sedang tidak dibuka. Pantau pengumuman gelombang berikutnya di halaman ini atau hubungi panitia.</p>
                <a href="{{ route('spmb.status') }}" class="nq-pil nq-pil--garis">Cek Status Pendaftaran</a>
            </div>
        @else
            @if ($errors->any())
                <div class="nq-pesan nq-pesan--galat" role="alert">
                    <p><strong>Periksa kembali isian Anda.</strong> Berkas yang sudah dipilih perlu dipilih ulang.</p>
                    <ul>
                        @foreach ($errors->all() as $e)
                            <li>{{ $e }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <form method="post" action="{{ route('spmb.kirim') }}" enctype="multipart/form-data" class="nq-kartu-form nq-langkah-form" data-nq-langkah-form novalidate>
                @csrf
                <ol class="nq-langkah-penanda" aria-label="Langkah pendaftaran" data-nq-penanda>
                    @foreach ($langkah as $i => $l)
                        <li data-nq-penanda-item><span class="nq-angka">{{ $i + 1 }}</span><span>{{ $l }}</span></li>
                    @endforeach
                </ol>

                {{-- 1. Pilihan --}}
                <fieldset class="nq-langkah" data-nq-langkah>
                    <legend>1. Pilihan pendaftaran</legend>
                    <div class="nq-medan">
                        <label for="spmb_gelombang_id">Gelombang &amp; jenjang</label>
                        <select id="spmb_gelombang_id" name="spmb_gelombang_id" required data-nq-pilih-gelombang>
                            @foreach ($gelombang as $g)
                                <option value="{{ $g->id }}" data-jalur="{{ $g->jalur->pluck('id')->implode(',') }}" @selected((string) $gelAwal === (string) $g->id)>
                                    {{ $g->unit->nama }} — {{ $g->nama }} (tutup {{ $g->tutup->translatedFormat('j M Y') }})
                                </option>
                            @endforeach
                        </select>
                        @error('spmb_gelombang_id') <p class="nq-galat">{{ $message }}</p> @enderror
                    </div>
                    <fieldset class="nq-medan">
                        <legend>Jalur pendaftaran</legend>
                        <div class="nq-pilihan-kartu">
                            @foreach ($jalur as $j)
                                <label class="nq-pilihan" data-nq-jalur="{{ $j->id }}">
                                    <input type="radio" name="spmb_jalur_id" value="{{ $j->id }}" required data-dokumen="{{ implode(',', $j->dokumen_wajib ?? []) }}"
                                        @checked((string) old('spmb_jalur_id', $awal['jalur'] ?? '') === (string) $j->id)>
                                    <span><strong>{{ $j->nama }}</strong>@if ($j->deskripsi)<small>{{ $j->deskripsi }}</small>@endif</span>
                                </label>
                            @endforeach
                        </div>
                        @error('spmb_jalur_id') <p class="nq-galat">{{ $message }}</p> @enderror
                    </fieldset>
                    <fieldset class="nq-medan">
                        <legend>Tipe asrama</legend>
                        <div class="nq-pilihan-kartu">
                            @foreach (\App\Models\SpmbPendaftar::TIPE_ASRAMA as $nilai => $label)
                                <label class="nq-pilihan">
                                    <input type="radio" name="tipe_asrama" value="{{ $nilai }}" required @checked(old('tipe_asrama', $awal['tipe_asrama'] ?? 'mukim') === $nilai)>
                                    <span><strong>{{ $label }}</strong></span>
                                </label>
                            @endforeach
                        </div>
                    </fieldset>
                </fieldset>

                {{-- 2. Data calon santri --}}
                <fieldset class="nq-langkah" data-nq-langkah>
                    <legend>2. Data calon {{ mb_strtolower(istilah('santri')) }}</legend>
                    <div class="nq-medan">
                        <label for="nama">Nama lengkap (sesuai akta)</label>
                        <input id="nama" name="nama" value="{{ old('nama') }}" required minlength="3" maxlength="150" autocomplete="off" @error('nama') aria-invalid="true" @enderror>
                        @error('nama') <p class="nq-galat">{{ $message }}</p> @enderror
                    </div>
                    <div class="nq-medan-baris">
                        <fieldset class="nq-medan">
                            <legend>Jenis kelamin</legend>
                            <div class="nq-pilihan-kartu nq-pilihan-kartu--dua">
                                <label class="nq-pilihan"><input type="radio" name="jk" value="L" required @checked(old('jk') === 'L')><span><strong>Laki-laki</strong></span></label>
                                <label class="nq-pilihan"><input type="radio" name="jk" value="P" required @checked(old('jk') === 'P')><span><strong>Perempuan</strong></span></label>
                            </div>
                            @error('jk') <p class="nq-galat">{{ $message }}</p> @enderror
                        </fieldset>
                        <div class="nq-medan">
                            <label for="tanggal_lahir">Tanggal lahir</label>
                            <input type="date" id="tanggal_lahir" name="tanggal_lahir" value="{{ old('tanggal_lahir') }}" required max="{{ today()->subDay()->toDateString() }}" @error('tanggal_lahir') aria-invalid="true" @enderror>
                            <small>Dipakai bersama nomor pendaftaran untuk cek status.</small>
                            @error('tanggal_lahir') <p class="nq-galat">{{ $message }}</p> @enderror
                        </div>
                    </div>
                    <div class="nq-medan-baris">
                        <div class="nq-medan">
                            <label for="tempat_lahir">Tempat lahir</label>
                            <input id="tempat_lahir" name="tempat_lahir" value="{{ old('tempat_lahir') }}" maxlength="100">
                        </div>
                        <div class="nq-medan">
                            <label for="asal_sekolah">Asal sekolah</label>
                            <input id="asal_sekolah" name="asal_sekolah" value="{{ old('asal_sekolah') }}" maxlength="150">
                        </div>
                    </div>
                    <div class="nq-medan-baris">
                        <div class="nq-medan">
                            <label for="nisn">NISN (opsional)</label>
                            <input id="nisn" name="nisn" value="{{ old('nisn') }}" inputmode="numeric" pattern="\d{10}" maxlength="10" class="nq-angka" @error('nisn') aria-invalid="true" @enderror>
                            @error('nisn') <p class="nq-galat">{{ $message }}</p> @enderror
                        </div>
                        <div class="nq-medan">
                            <label for="nik">NIK (opsional)</label>
                            <input id="nik" name="nik" value="{{ old('nik') }}" inputmode="numeric" pattern="\d{16}" maxlength="16" autocomplete="off" class="nq-angka" @error('nik') aria-invalid="true" @enderror>
                            <small>Disimpan terenkripsi, hanya 4 digit akhir yang ditampilkan.</small>
                            @error('nik') <p class="nq-galat">{{ $message }}</p> @enderror
                        </div>
                    </div>
                    <div class="nq-medan">
                        <label for="alamat">Alamat rumah</label>
                        <textarea id="alamat" name="alamat" maxlength="500" rows="3">{{ old('alamat') }}</textarea>
                    </div>
                </fieldset>

                {{-- 3. Data wali --}}
                <fieldset class="nq-langkah" data-nq-langkah>
                    <legend>3. Data {{ mb_strtolower(istilah('wali')) }}</legend>
                    <div class="nq-medan-baris">
                        <div class="nq-medan">
                            <label for="wali_nama">Nama {{ mb_strtolower(istilah('wali')) }}</label>
                            <input id="wali_nama" name="wali_nama" value="{{ old('wali_nama') }}" required minlength="3" maxlength="150" autocomplete="name" @error('wali_nama') aria-invalid="true" @enderror>
                            @error('wali_nama') <p class="nq-galat">{{ $message }}</p> @enderror
                        </div>
                        <div class="nq-medan">
                            <label for="wali_hubungan">Hubungan</label>
                            <select id="wali_hubungan" name="wali_hubungan" required>
                                @foreach ($hubungan as $h)
                                    <option value="{{ $h->value }}" @selected(old('wali_hubungan') === $h->value)>{{ $h->getLabel() }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="nq-medan-baris">
                        <div class="nq-medan">
                            <label for="wali_phone">Nomor WhatsApp</label>
                            <input type="tel" id="wali_phone" name="wali_phone" value="{{ old('wali_phone') }}" required inputmode="tel" autocomplete="tel" placeholder="08xxxxxxxxxx" class="nq-angka" @error('wali_phone') aria-invalid="true" @enderror>
                            <small>Hasil seleksi &amp; tautan akun portal dikirim ke nomor ini.</small>
                            @error('wali_phone') <p class="nq-galat">{{ $message }}</p> @enderror
                        </div>
                        <div class="nq-medan">
                            <label for="wali_email">Email (opsional)</label>
                            <input type="email" id="wali_email" name="wali_email" value="{{ old('wali_email') }}" autocomplete="email" @error('wali_email') aria-invalid="true" @enderror>
                            @error('wali_email') <p class="nq-galat">{{ $message }}</p> @enderror
                        </div>
                    </div>
                    <div class="nq-medan">
                        <label for="catatan_pendaftar">Catatan untuk panitia (opsional)</label>
                        <textarea id="catatan_pendaftar" name="catatan_pendaftar" maxlength="1000" rows="3">{{ old('catatan_pendaftar') }}</textarea>
                    </div>
                </fieldset>

                {{-- 4. Berkas --}}
                <fieldset class="nq-langkah" data-nq-langkah>
                    <legend>4. Berkas pendaftaran</legend>
                    <p class="nq-bantuan">PDF, JPG, PNG, atau WebP; maksimal 5 MB per berkas. Foto dari kamera ponsel diperbolehkan asal terbaca jelas.</p>
                    @error('berkas') <p class="nq-galat">{{ $message }}</p> @enderror
                    @foreach (\App\Models\SpmbJalur::DOKUMEN as $kunci => $label)
                        <div class="nq-medan nq-medan-berkas" data-nq-dokumen="{{ $kunci }}">
                            <label for="berkas-{{ $kunci }}">{{ $label }} <span class="nq-wajib" data-nq-wajib hidden>(wajib)</span></label>
                            <input type="file" id="berkas-{{ $kunci }}" name="berkas[{{ $kunci }}]" accept="application/pdf,image/jpeg,image/png,image/webp" @error('berkas.'.$kunci) aria-invalid="true" @enderror>
                            @error('berkas.'.$kunci) <p class="nq-galat">{{ $message }}</p> @enderror
                        </div>
                    @endforeach
                </fieldset>

                {{-- 5. Kirim --}}
                <fieldset class="nq-langkah" data-nq-langkah>
                    <legend>5. Tinjau &amp; kirim</legend>
                    <dl class="nq-ringkas" data-nq-ringkas></dl>
                    <label class="nq-setuju">
                        <input type="checkbox" name="setuju" value="1" required @checked(old('setuju'))>
                        <span>Data yang saya isi benar. Saya menyetujui pemrosesan data pribadi untuk seleksi sesuai <a href="{{ route('publik.privasi') }}" target="_blank">Kebijakan Privasi</a>.</span>
                    </label>
                    @error('setuju') <p class="nq-galat">{{ $message }}</p> @enderror
                    <x-nq.captcha formulir="spmb" />
                </fieldset>

                <div class="nq-langkah-aksi">
                    <button type="button" class="nq-pil nq-pil--garis" data-nq-langkah-kembali hidden>Kembali</button>
                    <button type="button" class="nq-pil nq-pil--obsidian" data-nq-langkah-lanjut hidden>Lanjut <x-nq.ikon nama="panah" /></button>
                    <button type="submit" class="nq-pil nq-pil--emas" data-nq-langkah-kirim>Kirim Pendaftaran <x-nq.ikon nama="kirim" /></button>
                </div>
            </form>
            <p class="nq-catatan-bawah">Sudah mendaftar? <a href="{{ route('spmb.status') }}">Cek status pendaftaran</a>.</p>
        @endif
    </div>
@endsection
