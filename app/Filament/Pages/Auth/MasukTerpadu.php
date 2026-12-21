<?php

namespace App\Filament\Pages\Auth;

use App\Actions\Action;
use App\Actions\Akun\KirimKodeMasuk;
use App\Actions\Akun\MintaSetelUlangSandi;
use App\Actions\Akun\VerifikasiKodeMasuk;
use App\Agent\ActionResult;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use App\Agent\Channel;
use App\Http\Controllers\Auth\MasukGoogle;
use App\Models\GaleriPondok;
use App\Models\User;
use App\Support\Auth\GerbangMasuk;
use App\Support\Auth\PenentuIdentitas;
use App\Support\Publik\AsetPublik;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Auth\Pages\Login;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

/**
 * Halaman masuk terpadu untuk SEMUA peran (Tahap 12A, D-132): satu kolom Email / NISN / NIP / No. HP.
 *
 * Alur sandi memakai `Login::authenticate()` Filament apa adanya (pembatas, Timebox, tantangan TOTP, cek ulang
 * setelah tantangan) — hanya titik kait identitas & hak akses yang diganti. Jalur kode email, Google, dan sidik
 * jari/wajah berakhir di GerbangMasuk; akun ber-TOTP diminta kode aplikasi di halaman ini sebelum benar-benar masuk.
 */
class MasukTerpadu extends Login
{
    protected string $view = 'filament.auth.masuk-terpadu';

    protected static string $layout = 'filament.auth.tata-masuk';

    /** sandi | kode | lupa */
    public string $mode = 'sandi';

    public string $identitasKode = '';

    public string $otp = '';

    public bool $kodeTerkirim = false;

    public string $identitasLupa = '';

    public string $kodeDuaLangkah = '';

    public bool $pakaiKodePemulihan = false;

    public ?string $pesan = null;

    public function mount(): void
    {
        $user = Filament::auth()->user();

        if ($user instanceof User && GerbangMasuk::boleh($user)) {
            redirect()->to(GerbangMasuk::tujuan($user));

            return;
        }

        $this->form->fill();
        $this->pesan = session('pesan');
    }

    // ---- Titik kait alur sandi Filament -------------------------------------------------------------------------

    protected function getEmailFormComponent(): Component
    {
        return TextInput::make('email')
            ->label('Email / NISN / NIP / No. HP')
            ->required()
            ->maxLength(150)
            ->autocomplete('username');
    }

    protected function getCredentialsFromFormData(#[SensitiveParameter] array $data): array
    {
        $user = PenentuIdentitas::cari((string) ($data['email'] ?? ''));

        return [
            // Identitas tak dikenal tetap melewati pemeriksaan sandi (Timebox) dengan email yang mustahil ada.
            'email' => $user->email ?? 'tidak-dikenal-'.Str::random(24).'@akun.invalid',
            'password' => $data['password'],
        ];
    }

    protected function isUserAllowedToAccessPanel(Authenticatable $user): bool
    {
        return $user instanceof User && GerbangMasuk::boleh($user);
    }

    protected function throwFailureValidationException(): never
    {
        throw ValidationException::withMessages(['data.email' => 'Identitas atau kata sandi tidak cocok.']);
    }

    public function getTitle(): string|Htmlable
    {
        return 'Masuk';
    }

    // ---- Kode masuk lewat email --------------------------------------------------------------------------------

    public function pilihMode(string $mode): void
    {
        $this->mode = in_array($mode, ['sandi', 'kode', 'lupa'], true) ? $mode : 'sandi';
        $this->pesan = null;
        $this->resetErrorBag();
    }

    public function kirimKode(): void
    {
        $hasil = $this->jalankan(app(KirimKodeMasuk::class), ['identitas' => $this->identitasKode], ['identitas' => 'identitasKode']);
        $this->kodeTerkirim = true;
        $this->otp = '';
        $this->pesan = $hasil->message;
    }

    public function verifikasiKode(): void
    {
        $hasil = $this->jalankan(app(VerifikasiKodeMasuk::class), ['identitas' => $this->identitasKode, 'otp' => $this->otp], ['identitas' => 'identitasKode', 'otp' => 'otp']);

        if (! $hasil->isOk()) {
            $this->addError('otp', (string) $hasil->message);

            return;
        }

        $user = User::query()->find($hasil->data['user_id'] ?? null);

        if (! $user instanceof User) {
            $this->addError('otp', VerifikasiKodeMasuk::PESAN_GAGAL);

            return;
        }

        $this->redirect(GerbangMasuk::lanjutkan($user, 'kode_email'));
    }

    // ---- Lupa kata sandi ---------------------------------------------------------------------------------------

    public function mintaSetelUlang(): void
    {
        $hasil = $this->jalankan(app(MintaSetelUlangSandi::class), ['identitas' => $this->identitasLupa], ['identitas' => 'identitasLupa']);
        $this->pesan = $hasil->message;
        $this->identitasLupa = '';
    }

    // ---- Langkah TOTP setelah kode email / Google / sidik jari ------------------------------------------------

    public function menungguDuaLangkah(): bool
    {
        return GerbangMasuk::tertunda() instanceof User;
    }

    public function verifikasiDuaLangkah(): void
    {
        $user = GerbangMasuk::tertunda();

        if (! $user instanceof User) {
            $this->addError('kodeDuaLangkah', 'Sesi verifikasi habis. Silakan masuk lagi.');

            return;
        }

        $kunci = 'masuk-2fa:'.$user->getKey();

        if (RateLimiter::tooManyAttempts($kunci, 5)) {
            $this->addError('kodeDuaLangkah', 'Terlalu banyak percobaan. Coba lagi dalam '.RateLimiter::availableIn($kunci).' detik.');

            return;
        }

        $kode = trim($this->kodeDuaLangkah);
        $penyedia = Filament::getMultiFactorAuthenticationProviders()['app'] ?? null;

        $cocok = $penyedia instanceof AppAuthentication && $kode !== '' && ($this->pakaiKodePemulihan
            ? $penyedia->verifyRecoveryCode($kode, $user)
            : $penyedia->verifyCode(preg_replace('/\D+/', '', $kode) ?? '', $penyedia->getSecret($user), shouldPreventCodeReuse: true));

        if (! $cocok) {
            RateLimiter::hit($kunci, 60);
            $this->addError('kodeDuaLangkah', $this->pakaiKodePemulihan ? 'Kode pemulihan tidak valid.' : 'Kode aplikasi autentikator tidak valid.');

            return;
        }

        RateLimiter::clear($kunci);
        $this->redirect(GerbangMasuk::selesaikan($user, GerbangMasuk::viaTertunda().'+totp'));
    }

    public function batalDuaLangkah(): void
    {
        GerbangMasuk::batalkanTunda();
        $this->kodeDuaLangkah = '';
        $this->resetErrorBag();
    }

    // ---- Data tampilan -----------------------------------------------------------------------------------------

    public function googleAktif(): bool
    {
        return MasukGoogle::aktif();
    }

    /** Foto hero pertama Galeri Pondok; cadangan aset demo. */
    public function fotoHero(): string
    {
        $foto = GaleriPondok::query()->tayang()->where('slot_publik', 'hero')->whereNotNull('foto_besar')
            ->orderBy('urutan')->orderBy('id')->value('foto_besar');

        return is_string($foto) && $foto !== '' ? AsetPublik::url($foto) : AsetPublik::demo('hero-1-besar.webp');
    }

    public function urlLogo(): ?string
    {
        $logo = pengaturan('pondok.logo');

        return is_string($logo) && $logo !== '' ? Storage::disk('public')->url($logo) : null;
    }

    /**
     * Jalankan Action tamu dan petakan galat validasi ke properti Livewire halaman ini.
     *
     * @param  array<string, mixed>  $input
     * @param  array<string, string>  $peta
     */
    private function jalankan(Action $action, array $input, array $peta): ActionResult
    {
        $actor = new Actor(userId: null, channel: Channel::Web, ip: request()->ip(), userAgent: request()->userAgent());

        try {
            return app(ActionRunner::class)->run($action, $actor, $input);
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(collect($e->errors())->mapWithKeys(fn (array $m, string $k): array => [$peta[$k] ?? $k => $m])->all());
        }
    }
}
