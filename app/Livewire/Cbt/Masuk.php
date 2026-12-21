<?php

namespace App\Livewire\Cbt;

use App\Actions\Akademik\Ujian\MasukCbt;
use App\Agent\ActionRunner;
use App\Queries\Cbt\UjianSantri;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Layar masuk CBT: nomor peserta/NIS + kode akses kartu. Token diminta saat mulai; kolom token hanya untuk ujian lama. */
#[Layout('layouts.cbt')]
#[Title('Masuk Ujian')]
final class Masuk extends Component
{
    public string $nis = '';

    public string $kode_akses = '';

    public string $token = '';

    public function mount(): void
    {
        if (SesiCbt::pesertaId() !== null) {
            $this->redirectRoute('cbt.ujian', navigate: false);
        }
    }

    public function masuk(): void
    {
        $kunci = 'cbt-masuk:'.request()->ip();

        if (RateLimiter::tooManyAttempts($kunci, 10)) {
            $this->addError('nis', 'Terlalu banyak percobaan. Tunggu '.RateLimiter::availableIn($kunci).' detik.');

            return;
        }

        RateLimiter::hit($kunci, 60);
        $ids = app(UjianSantri::class)->olehKode($this->nis, $this->kode_akses);

        if ($ids !== []) {
            RateLimiter::clear($kunci);
            session()->regenerate();
            SesiCbt::keluar();
            SesiCbt::izinkan($ids);
            $this->redirectRoute('cbt.ruang', count($ids) === 1 ? ['peserta' => $ids[0]] : [], navigate: false);

            return;
        }

        // Ujian CBT lama (token tetap) masih memakai jalur Fase 4.

        try {
            $hasil = app(ActionRunner::class)->run(app(MasukCbt::class), SesiCbt::tamu(), [
                'nis' => $this->nis,
                'kode_akses' => $this->kode_akses,
                'token' => $this->token,
                'sesi_id' => SesiCbt::sesiId(),
            ]);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $kolom => $pesan) {
                $this->addError(in_array($kolom, ['nis', 'kode_akses', 'token'], true) ? $kolom : 'nis', $pesan[0]);
            }

            return;
        }

        if (! $hasil->isOk()) {
            $this->addError('nis', (string) $hasil->message);

            return;
        }

        RateLimiter::clear($kunci);
        session()->regenerate();
        session([SesiCbt::PESERTA => $hasil->data['peserta_id']]);
        $this->redirectRoute('cbt.ujian', navigate: false);
    }

    public function render(): View
    {
        return view('livewire.cbt.masuk');
    }
}
