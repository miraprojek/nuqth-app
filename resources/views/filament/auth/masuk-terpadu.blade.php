{{--
    Halaman masuk terpadu (Tahap 12A, D-132; SPEC v1.3 §15A). HP: hero gelap + kartu putih menumpuk.
    Desktop ≥ 1024 px: dua kolom (panel hero kiri, kartu di kanvas kanan). Semua warna dari token.
--}}
@php
    $namaPondok = (string) pengaturan('pondok.nama', config('app.name'));
    $namaArab = (string) pengaturan('pondok.nama_arab', '');
    $logo = $this->urlLogo();
    $mfaSandi = filled($this->userUndertakingMultiFactorAuthentication);
    $mfaTertunda = ! $mfaSandi && $this->menungguDuaLangkah();
    $galat = session('galat_masuk');
@endphp

<div class="nq-masuk">
    {{-- Panel hero (atas di HP, kiri di desktop) --}}
    <section class="nq-masuk-hero" aria-label="{{ $namaPondok }}">
        <img class="nq-masuk-hero__foto" src="{{ $this->fotoHero() }}" alt="" aria-hidden="true" decoding="async" fetchpriority="high">
        <div class="nq-masuk-hero__lapis" aria-hidden="true"></div>
        <svg class="nq-masuk-hero__pola" aria-hidden="true" viewBox="0 0 120 120" preserveAspectRatio="xMidYMid slice">
            <defs>
                <pattern id="nq-bintang8" width="60" height="60" patternUnits="userSpaceOnUse">
                    <g transform="translate(30 30)" fill="none" stroke="currentColor" stroke-width=".8">
                        <rect x="-11" y="-11" width="22" height="22" />
                        <rect x="-11" y="-11" width="22" height="22" transform="rotate(45)" />
                    </g>
                </pattern>
            </defs>
            <rect width="120" height="120" fill="url(#nq-bintang8)" />
        </svg>

        <div class="nq-masuk-hero__isi">
            <div class="nq-masuk-logo">
                @if ($logo)
                    <img src="{{ $logo }}" alt="Logo {{ $namaPondok }}">
                @else
                    <span aria-hidden="true">{{ mb_substr($namaPondok, 0, 1) }}</span>
                @endif
            </div>
            <p class="nq-masuk-hero__nama">{{ $namaPondok }}</p>
            @if ($namaArab !== '')
                <x-nq.arab tag="p" class="nq-masuk-hero__arab">{{ $namaArab }}</x-nq.arab>
            @endif
            <p class="nq-masuk-hero__sub">Satu aplikasi untuk {{ Str::lower(istilah('ustadz')) }}, {{ Str::lower(istilah('santri')) }}, dan {{ Str::lower(istilah('wali')) }}</p>
        </div>
    </section>

    <div class="nq-masuk-sisi">
        <main class="nq-masuk-kartu" id="fi-main-content">
            <x-nq.arab tag="p" class="nq-masuk-basmalah">بِسْمِ اللّٰهِ الرَّحْمٰنِ الرَّحِيْمِ</x-nq.arab>

            @if ($mfaSandi || $mfaTertunda)
                <h1 class="nq-masuk-judul">Verifikasi dua langkah</h1>
                <p class="nq-masuk-sub">Masukkan kode 6 digit dari aplikasi autentikator Anda.</p>
            @elseif ($mode === 'kode')
                <h1 class="nq-masuk-judul">Masuk dengan kode email</h1>
                <p class="nq-masuk-sub">Kami kirim kode 6 digit ke email akun Anda.</p>
            @elseif ($mode === 'lupa')
                <h1 class="nq-masuk-judul">Lupa kata sandi</h1>
                <p class="nq-masuk-sub">Kami kirim tautan untuk mengatur kata sandi baru ke email akun Anda.</p>
            @else
                <h1 class="nq-masuk-judul">Assalamu’alaikum</h1>
                <p class="nq-masuk-sub">Silakan masuk untuk melanjutkan.</p>
            @endif

            @if ($galat)
                <p class="nq-masuk-pesan nq-masuk-pesan--galat" role="alert">{{ $galat }}</p>
            @endif
            @if ($pesan)
                <p class="nq-masuk-pesan" role="status">{{ $pesan }}</p>
            @endif

            @if ($mfaSandi)
                {{-- Tantangan TOTP bawaan Filament setelah sandi benar (tanpa jalan pintas). --}}
                <form wire:submit="authenticate" class="nq-masuk-form">
                    {{ $this->multiFactorChallengeForm }}
                    <button type="submit" class="nq-masuk-tombol" wire:loading.attr="disabled" wire:target="authenticate">Verifikasi</button>
                </form>
            @elseif ($mfaTertunda)
                <form wire:submit="verifikasiDuaLangkah" class="nq-masuk-form">
                    <div class="nq-masuk-medan">
                        <label for="kode-2fa">{{ $pakaiKodePemulihan ? 'Kode pemulihan' : 'Kode aplikasi autentikator' }}</label>
                        <input id="kode-2fa" type="text" wire:model="kodeDuaLangkah" autocomplete="one-time-code" required
                               @if (! $pakaiKodePemulihan) inputmode="numeric" maxlength="6" pattern="[0-9 ]*" @else maxlength="40" @endif
                               class="nq-angka" autofocus @error('kodeDuaLangkah') aria-invalid="true" aria-describedby="galat-2fa" @enderror>
                        @error('kodeDuaLangkah') <p class="nq-masuk-galat" id="galat-2fa">{{ $message }}</p> @enderror
                    </div>
                    <button type="submit" class="nq-masuk-tombol" wire:loading.attr="disabled" wire:target="verifikasiDuaLangkah">Verifikasi &amp; masuk</button>
                    <div class="nq-masuk-baris">
                        <button type="button" class="nq-masuk-tautan" wire:click="$toggle('pakaiKodePemulihan')">
                            {{ $pakaiKodePemulihan ? 'Pakai kode aplikasi' : 'Pakai kode pemulihan' }}
                        </button>
                        <button type="button" class="nq-masuk-tautan" wire:click="batalDuaLangkah">Batal</button>
                    </div>
                </form>
            @elseif ($mode === 'kode')
                @if (! $kodeTerkirim)
                    <form wire:submit="kirimKode" class="nq-masuk-form">
                        <div class="nq-masuk-medan">
                            <label for="identitas-kode">Email / NISN / NIP / No. HP</label>
                            <input id="identitas-kode" type="text" wire:model="identitasKode" autocomplete="username" required maxlength="150" autofocus
                                   @error('identitasKode') aria-invalid="true" aria-describedby="galat-identitas-kode" @enderror>
                            @error('identitasKode') <p class="nq-masuk-galat" id="galat-identitas-kode">{{ $message }}</p> @enderror
                        </div>
                        <button type="submit" class="nq-masuk-tombol" wire:loading.attr="disabled" wire:target="kirimKode">Kirim kode</button>
                    </form>
                @else
                    <form wire:submit="verifikasiKode" class="nq-masuk-form">
                        <div class="nq-masuk-medan">
                            <label for="kode-email">Kode 6 digit</label>
                            <input id="kode-email" type="text" wire:model="otp" inputmode="numeric" autocomplete="one-time-code" maxlength="6" pattern="[0-9 ]*" required autofocus
                                   class="nq-angka" @error('otp') aria-invalid="true" aria-describedby="galat-otp" @enderror>
                            @error('otp') <p class="nq-masuk-galat" id="galat-otp">{{ $message }}</p> @enderror
                        </div>
                        <button type="submit" class="nq-masuk-tombol" wire:loading.attr="disabled" wire:target="verifikasiKode">Masuk</button>
                        <div class="nq-masuk-baris">
                            <button type="button" class="nq-masuk-tautan" wire:click="kirimKode">Kirim ulang kode</button>
                            <button type="button" class="nq-masuk-tautan" wire:click="$set('kodeTerkirim', false)">Ganti identitas</button>
                        </div>
                    </form>
                @endif
                <button type="button" class="nq-masuk-kembali" wire:click="pilihMode('sandi')">← Masuk dengan kata sandi</button>
            @elseif ($mode === 'lupa')
                <form wire:submit="mintaSetelUlang" class="nq-masuk-form">
                    <div class="nq-masuk-medan">
                        <label for="identitas-lupa">Email / NISN / NIP / No. HP</label>
                        <input id="identitas-lupa" type="text" wire:model="identitasLupa" autocomplete="username" required maxlength="150" autofocus
                               @error('identitasLupa') aria-invalid="true" aria-describedby="galat-identitas-lupa" @enderror>
                        @error('identitasLupa') <p class="nq-masuk-galat" id="galat-identitas-lupa">{{ $message }}</p> @enderror
                    </div>
                    <button type="submit" class="nq-masuk-tombol" wire:loading.attr="disabled" wire:target="mintaSetelUlang">Kirim tautan</button>
                </form>
                <button type="button" class="nq-masuk-kembali" wire:click="pilihMode('sandi')">← Kembali ke halaman masuk</button>
            @else
                <form wire:submit="authenticate" class="nq-masuk-form">
                    <div class="nq-masuk-medan">
                        <label for="identitas">Email / NISN / NIP / No. HP</label>
                        <input id="identitas" type="text" wire:model="data.email" autocomplete="username" required maxlength="150" autofocus
                               @error('data.email') aria-invalid="true" aria-describedby="galat-identitas" @enderror>
                        @error('data.email') <p class="nq-masuk-galat" id="galat-identitas">{{ $message }}</p> @enderror
                    </div>
                    <div class="nq-masuk-medan" x-data="{ lihat: false }">
                        <label for="sandi">Kata sandi</label>
                        <div class="nq-masuk-sandi">
                            <input id="sandi" x-bind:type="lihat ? 'text' : 'password'" type="password" wire:model="data.password" autocomplete="current-password" required
                                   @error('data.password') aria-invalid="true" aria-describedby="galat-sandi" @enderror>
                            <button type="button" class="nq-masuk-lihat" x-on:click="lihat = ! lihat" x-bind:aria-pressed="lihat.toString()"
                                    x-text="lihat ? 'Sembunyikan' : 'Lihat'" aria-controls="sandi">Lihat</button>
                        </div>
                        @error('data.password') <p class="nq-masuk-galat" id="galat-sandi">{{ $message }}</p> @enderror
                    </div>
                    <div class="nq-masuk-baris nq-masuk-baris--kanan">
                        <button type="button" class="nq-masuk-tautan" wire:click="pilihMode('lupa')">Lupa kata sandi?</button>
                    </div>
                    <button type="submit" class="nq-masuk-tombol" wire:loading.attr="disabled" wire:target="authenticate">
                        <span wire:loading.remove wire:target="authenticate">Masuk ke Dashboard</span>
                        <span wire:loading wire:target="authenticate">Memeriksa…</span>
                    </button>
                </form>

                <div class="nq-masuk-alternatif" x-data="{ sibuk: false, galat: null, info: null }">
                    <button type="button" class="nq-masuk-tombol-garis" data-nq-passkey x-bind:disabled="sibuk"
                            x-on:click="galat = null; sibuk = true; window.nqPasskey('masuk', { opsiUrl: @js(route('masuk.passkey.opsi')), masukUrl: @js(route('masuk.passkey')) }).catch((e) => { galat = e.message; sibuk = false; })">
                        <svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M12 11c0 3.5-1 6.5-2.5 8.5M7.5 17.5C8.4 15.9 9 14 9 11a3 3 0 0 1 6 0c0 1 0 2-.2 3M17.8 18.5c.5-1.9.7-4.3.7-7.5a6.5 6.5 0 0 0-11.6-4M5.2 9.5C5 10 5 10.5 5 11c0 1.5-.3 2.8-.8 3.9M15 17.5c-.3 1-.7 2-1.2 3"/></svg>
                        <span x-text="sibuk ? 'Menunggu perangkat…' : 'Masuk dengan sidik jari / wajah'">Masuk dengan sidik jari / wajah</span>
                    </button>
                    <p class="nq-masuk-galat" role="alert" x-show="galat" x-text="galat" x-cloak></p>

                    <div class="nq-masuk-atau" role="separator"><span>atau</span></div>

                    @if ($this->googleAktif())
                        <a href="{{ route('masuk.google') }}" class="nq-masuk-tombol-garis">
                            @include('filament.auth.ikon-google')
                            <span>Masuk dengan Google</span>
                        </a>
                    @else
                        <button type="button" class="nq-masuk-tombol-garis" x-on:click="info = 'Masuk dengan Google belum diaktifkan oleh admin pondok. Silakan masuk dengan kata sandi atau kode email.'">
                            @include('filament.auth.ikon-google')
                            <span>Masuk dengan Google</span>
                        </button>
                    @endif
                    <p class="nq-masuk-pesan" role="status" x-show="info" x-text="info" x-cloak></p>

                    <button type="button" class="nq-masuk-tombol-garis" wire:click="pilihMode('kode')">
                        <svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="14" rx="2.5"/><path d="m4 7 8 6 8-6"/></svg>
                        <span>Masuk dengan kode email</span>
                    </button>

                    <p class="nq-masuk-petunjuk">Google dan sidik jari/wajah bisa dipakai setelah diaktifkan di <strong>Profil → Keamanan Akun</strong>.</p>
                </div>
            @endif

            <div class="nq-masuk-kaki-kartu">
                <p>Calon {{ Str::lower(istilah('santri')) }} baru? <a href="{{ route('spmb.daftar') }}">Daftar di sini</a></p>
                <a href="{{ route('beranda') }}" class="nq-masuk-kembali">← Kembali ke Beranda</a>
            </div>
        </main>

        <footer class="nq-masuk-kaki">
            <p><a href="{{ route('publik.privasi') }}">Kebijakan Privasi</a> · <a href="{{ route('publik.hapus-data') }}">Penghapusan Data</a></p>
            <p>© <span class="nq-angka">{{ now()->year }}</span> {{ $namaPondok }}</p>
        </footer>
    </div>
</div>
