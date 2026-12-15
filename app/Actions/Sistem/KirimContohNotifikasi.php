<?php

namespace App\Actions\Sistem;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\User;
use App\Support\Notifikasi\JenisBawaan;
use App\Support\Notifikasi\Notifikasi;
use App\Support\Notifikasi\Penerima;
use App\Support\Telepon;
use Illuminate\Validation\Rule;

/**
 * Kirim contoh satu jenis notifikasi dengan data contoh (SPEC §17 Fase 8: "semua 18 jenis bisa diuji di mode uji").
 * Tujuan: nomor uji (Mode Uji) atau nomor yang diisi + akun pengirim untuk in-app. R1.
 *
 * Input: kode, nomor?
 */
final class KirimContohNotifikasi extends Action
{
    public function __construct(private readonly Notifikasi $notifikasi) {}

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Kirim contoh notifikasi';
    }

    public function permission(): string
    {
        return 'notifikasi.kelola';
    }

    public function prepare(array $input): array
    {
        $input['nomor'] = Telepon::untukValidasi($input['nomor'] ?? pengaturan('notifikasi.wa_nomor_uji', ''));

        return $input;
    }

    public function rules(array $input): array
    {
        return [
            'kode' => ['required', Rule::in(JenisBawaan::kode())],
            'nomor' => ['nullable', 'string', 'regex:'.Telepon::POLA],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $kode = (string) $input['kode'];
        $user = $actor->userId !== null ? User::query()->find($actor->userId) : null;
        $penerima = new Penerima($user->name ?? 'Penguji', $input['nomor'] ?? null, null, $user?->id);
        $jumlah = $this->notifikasi->kirim($kode, [$penerima], JenisBawaan::DAFTAR[$kode]['contoh'], ['kanal' => ['wa', 'inapp'], 'paksa' => true]);

        return ActionResult::ok(data: ['antre' => $jumlah], before: [], after: ['contoh' => $kode, 'antre' => $jumlah],
            message: $jumlah > 0 ? "Contoh \"{$kode}\" masuk antrean ({$jumlah} pesan)." : 'Tidak ada pesan diantrekan (nomor uji/tujuan kosong).');
    }
}
