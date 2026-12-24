<?php

namespace App\Actions;

use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use Illuminate\Support\Str;

/**
 * Satu-satunya tempat aturan bisnis (SPEC §2 prinsip 1, §4.1).
 *
 * Jangan panggil handle() langsung: selalu lewat App\Agent\ActionRunner agar
 * izin, validasi, tingkat risiko, transaksi DB, dan audit log diterapkan.
 */
abstract class Action
{
    /** Tingkat risiko Action (SPEC §13.5). */
    abstract public function risk(): Risk;

    /**
     * Logika bisnis. Dipanggil ActionRunner di dalam transaksi DB dengan input yang sudah divalidasi.
     *
     * Efek samping di luar DB (notifikasi, file) wajib memakai DB::afterCommit agar tidak terjadi saat dry_run.
     *
     * @param  array<string, mixed>  $input
     */
    abstract public function handle(Actor $actor, array $input): ActionResult;

    /** Kunci unik untuk audit log, mis. "sistem.ubah_pengaturan". */
    public function key(): string
    {
        $relative = Str::after(static::class, __NAMESPACE__.'\\');

        return collect(explode('\\', $relative))
            ->map(fn (string $part): string => Str::snake($part))
            ->implode('.');
    }

    /** Judul ramah manusia untuk antrean persetujuan & audit. */
    public function title(): string
    {
        return Str::headline(class_basename(static::class));
    }

    /** Izin yang dibutuhkan (format `modul.aksi`, SPEC §5.2). Null = tidak butuh izin khusus. */
    public function permission(): ?string
    {
        return null;
    }

    /** Kunci modul di feature_flags. Bila modul mati, Action ditolak. */
    public function feature(): ?string
    {
        return null;
    }

    /**
     * Normalisasi input sebelum izin & validasi (mis. nomor HP ke E.164).
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function prepare(array $input): array
    {
        return $input;
    }

    /**
     * Aturan validasi Laravel. Hanya kunci yang tervalidasi yang diteruskan ke handle().
     *
     * @param  array<string, mixed>  $input  input mentah (mis. untuk aturan unique yang mengabaikan baris sendiri)
     * @return array<string, mixed>
     */
    public function rules(array $input): array
    {
        return [];
    }

    /**
     * Input yang dicatat di audit. Ganti bila isinya kadang rahasia, tergantung datanya; kunci yang selalu rahasia cukup di Masker.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function auditInput(array $input): array
    {
        return $input;
    }

    /**
     * Cek izin. Default: sistem selalu boleh; selain itu harus punya permission().
     *
     * @param  array<string, mixed>  $input
     */
    public function authorize(Actor $actor, array $input): bool
    {
        if ($actor->isSystem()) {
            return true;
        }

        $permission = $this->permission();

        return $permission === null || $actor->can($permission);
    }

    /**
     * Ambil id bulat dari input (null bila kosong/tidak valid — biar validasi yang menolak).
     *
     * @param  array<string, mixed>  $input
     */
    protected static function id(array $input, string $key): ?int
    {
        $value = $input[$key] ?? null;

        return is_numeric($value) ? (int) $value : null;
    }
}
