<?php

namespace App\Actions\Surat;

use App\Enums\JenisSurat;
use App\Enums\StatusDokumenVerifikasi;
use App\Enums\StatusLayanan;
use App\Models\DokumenVerifikasi;
use App\Models\SuratKeluar;
use App\Queries\Surat\DataSurat;
use App\Support\Verifikasi\VerifikasiDokumenService;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Pencarian, penguncian, dan aturan bersama surat resmi (D-226). */
trait MengelolaSuratResmi
{
    /** @return list<mixed> */
    private static function aturanId(): array
    {
        return ['required', 'integer', Rule::exists('surat_keluar', 'id')->whereNull('deleted_at')->whereNot('jenis_surat', JenisSurat::Umum->value)];
    }

    /** Untuk pemeriksaan izin; null = biar validasi yang menolak. */
    private static function surat(?int $id): ?SuratKeluar
    {
        return $id === null ? null : SuratKeluar::query()->withoutGlobalScope('unit')->where('jenis_surat', '!=', JenisSurat::Umum->value)->find($id);
    }

    private static function kunci(int $id): SuratKeluar
    {
        return SuratKeluar::query()->withoutGlobalScope('unit')->lockForUpdate()->findOrFail($id);
    }

    /** Sidik isi, kop, dan logo: yang disahkan harus persis yang diajukan. */
    private static function sidik(SuratKeluar $s): string
    {
        return app(VerifikasiDokumenService::class)->sidik(app(DataSurat::class)->susun($s));
    }

    /** Syarat antarsurat yang berlaku saat mengajukan dan diperiksa lagi saat mengesahkan. */
    private static function pastikanBisaDisahkan(SuratKeluar $s): void
    {
        $tolak = fn (string $pesan): ValidationException => ValidationException::withMessages(['surat_keluar_id' => $pesan]);

        if ($s->menggantikan_id !== null && $s->menggantikan?->status !== StatusLayanan::Disahkan) {
            throw $tolak('Surat yang akan digantikan sudah tidak berlaku. Batalkan draf ini lalu buat baru.');
        }

        if ($s->induk_id !== null && $s->induk?->status !== StatusLayanan::Disahkan) {
            throw $tolak('SK yang menjadi dasar surat ini belum sah atau sudah tidak berlaku.');
        }

        // Satu SK penuh per masa khidmat; tambahan pengurus lewat SK susulan, perbaikan lewat Ganti.
        if ($s->jenis_surat === JenisSurat::SkPengurus && $s->induk_id === null && SuratKeluar::query()->withoutGlobalScope('unit')->where('jenis_surat', JenisSurat::SkPengurus->value)
            ->where('masa_khidmat_id', $s->masa_khidmat_id)->whereNull('induk_id')->where('status', StatusLayanan::Disahkan->value)->whereKeyNot($s->menggantikan_id ?? 0)->exists()) {
            throw $tolak('Masa khidmat ini sudah punya SK yang sah. Buat SK susulan, atau ganti SK yang lama.');
        }

        $kurang = DataSurat::kekurangan(app(DataSurat::class)->susun($s));

        if ($kurang !== []) {
            throw $tolak(implode(' ', $kurang));
        }
    }

    /** @param  array<string, mixed>  $isi */
    private static function ubahVerifikasi(SuratKeluar $s, StatusDokumenVerifikasi $status, array $isi): void
    {
        DokumenVerifikasi::query()->withoutGlobalScopes()->whereKey($s->dokumen_verifikasi_id)->where('status', StatusDokumenVerifikasi::Sah->value)->update(['status' => $status->value, ...$isi]);
    }
}
