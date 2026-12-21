{{--
    Keamanan Akun (Tahap 12A, D-133): hubungkan Google & kelola perangkat sidik jari/wajah.
    Dipakai di Profil panel (Filament) dan Profil portal. Formulir biasa → KeamananAkun (Action + audit).
--}}
@php
    /** @var \App\Models\User $user */
    $googleAktif = \App\Http\Controllers\Auth\MasukGoogle::aktif();
    $perangkat = $user->passkeys()->latest('id')->get(['id', 'name', 'last_used_at', 'created_at']);
@endphp

<section class="nq-keamanan" aria-labelledby="judul-keamanan-akun">
    <h2 id="judul-keamanan-akun" class="nq-keamanan-judul">Keamanan Akun</h2>
    <p class="nq-keamanan-redup">Cara masuk tambahan. Bila verifikasi dua langkah aktif, kode aplikasi autentikator tetap diminta.</p>

    @if (session('pesan_keamanan'))
        <p class="nq-keamanan-pesan" role="status">{{ session('pesan_keamanan') }}</p>
    @endif
    @if (session('galat_keamanan'))
        <p class="nq-keamanan-pesan nq-keamanan-pesan--galat" role="alert">{{ session('galat_keamanan') }}</p>
    @endif

    <div class="nq-keamanan-blok">
        <div>
            <h3>Akun Google</h3>
            @if ($user->google_id)
                <p class="nq-keamanan-redup">Terhubung{{ $user->google_email ? ': '.$user->google_email : '' }}.</p>
            @elseif ($googleAktif)
                <p class="nq-keamanan-redup">Belum terhubung. Setelah dihubungkan, Anda bisa memakai tombol “Masuk dengan Google”.</p>
            @else
                <p class="nq-keamanan-redup">Masuk dengan Google belum diaktifkan oleh admin pondok.</p>
            @endif
        </div>
        @if ($user->google_id)
            <form method="POST" action="{{ route('akun.keamanan.google.lepas') }}">
                @csrf
                <button type="submit" class="nq-keamanan-tombol nq-keamanan-tombol--garis">Lepas tautan</button>
            </form>
        @elseif ($googleAktif)
            <a href="{{ route('akun.keamanan.google') }}" class="nq-keamanan-tombol">Hubungkan Akun Google</a>
        @endif
    </div>

    <div class="nq-keamanan-blok nq-keamanan-blok--tumpuk" x-data="{ nama: '', sibuk: false, galat: null }">
        <div>
            <h3>Perangkat sidik jari / wajah</h3>
            <p class="nq-keamanan-redup">Daftarkan HP atau laptop ini agar bisa masuk dengan sidik jari, wajah, atau PIN perangkat.</p>
        </div>

        @if ($perangkat->isNotEmpty())
            <ul class="nq-keamanan-daftar">
                @foreach ($perangkat as $p)
                    <li>
                        <span>
                            <strong>{{ $p->name }}</strong>
                            <small class="nq-keamanan-redup">{{ $p->last_used_at ? 'Terakhir dipakai '.$p->last_used_at->diffForHumans() : 'Didaftarkan '.$p->created_at?->diffForHumans() }}</small>
                        </span>
                        <form method="POST" action="{{ route('akun.keamanan.passkey.hapus', $p->id) }}" onsubmit="return confirm('Hapus perangkat ini? Perangkat tidak bisa lagi dipakai untuk masuk.')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="nq-keamanan-tombol nq-keamanan-tombol--garis">Hapus</button>
                        </form>
                    </li>
                @endforeach
            </ul>
        @endif

        <form class="nq-keamanan-daftarkan" x-on:submit.prevent="galat = null; sibuk = true; window.nqPasskey('daftar', { opsiUrl: @js(route('akun.keamanan.passkey.opsi')), simpanUrl: @js(route('akun.keamanan.passkey.simpan')), nama: nama || 'Perangkat' }).catch((e) => { galat = e.message; sibuk = false; })">
            <label for="nama-perangkat">Nama perangkat</label>
            <input id="nama-perangkat" type="text" x-model="nama" maxlength="60" placeholder="mis. HP Samsung pribadi">
            <button type="submit" class="nq-keamanan-tombol" x-bind:disabled="sibuk" x-text="sibuk ? 'Menunggu perangkat…' : 'Daftarkan perangkat ini'">Daftarkan perangkat ini</button>
            <p class="nq-keamanan-pesan nq-keamanan-pesan--galat" role="alert" x-show="galat" x-text="galat" x-cloak></p>
        </form>
    </div>
</section>
