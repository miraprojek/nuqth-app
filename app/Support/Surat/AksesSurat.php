<?php

namespace App\Support\Surat;

use App\Agent\Actor;
use App\Enums\JenisSurat;
use App\Enums\StatusLayanan;
use App\Models\Disposisi;
use App\Models\Pegawai;
use App\Models\SuratKeluar;
use App\Models\SuratMasuk;
use App\Models\Unit;
use App\Support\AksesUnit;
use Illuminate\Database\Eloquent\Builder;

/**
 * Siapa boleh melihat, mengelola, dan memutuskan surat (D-226, D-229). Surat resmi pondok (unit kosong) tertutup bagi staf unit,
 * padahal global scope `SuratKeluar` meloloskannya, jadi jangan memakai global scope sebagai pengganti kelas ini.
 */
final class AksesSurat
{
    public static function kelola(Actor $actor, ?int $unitId): bool
    {
        return $actor->can('surat_resmi.kelola') && AksesUnit::boleh($actor, $unitId);
    }

    /** Kepala unit memutuskan surat unitnya tanpa izin tambahan. Tidak berlaku lewat token agent. */
    public static function kepala(Actor $actor, ?int $unitId): bool
    {
        return $unitId !== null && $actor->userId !== null && $actor->agentTokenId === null
            && Unit::query()->withoutGlobalScopes()->whereKey($unitId)->whereNull('deleted_at')->where('kepala_user_id', $actor->userId)->exists();
    }

    /** @param  'surat_resmi.sahkan'|'surat_resmi.cabut'  $izin */
    public static function putuskan(Actor $actor, ?int $unitId, string $izin = 'surat_resmi.sahkan'): bool
    {
        return $actor->userId !== null && (($actor->can($izin) && AksesUnit::boleh($actor, $unitId)) || self::kepala($actor, $unitId));
    }

    /** Petugas: draf, surat sah, dan arsip surat resmi di cakupannya. */
    public static function lihat(Actor $actor, SuratKeluar $s): bool
    {
        return $s->resmi() && (($actor->can('surat_resmi.view') && AksesUnit::boleh($actor, $s->unit_id)) || self::kepala($actor, $s->unit_id));
    }

    /** Pegawai membaca SPA sah miliknya sendiri. */
    public static function pemilik(Actor $actor, SuratKeluar $s): bool
    {
        return $s->jenis_surat === JenisSurat::Spa && $s->status === StatusLayanan::Disahkan && $s->pegawai_id !== null && $actor->userId !== null
            && Pegawai::query()->withoutGlobalScopes()->whereKey($s->pegawai_id)->where('user_id', $actor->userId)->exists();
    }

    /** @return Builder<SuratKeluar> surat resmi yang boleh dilihat petugas ini */
    public static function resmi(Actor $actor): Builder
    {
        $ids = $actor->can('surat_resmi.view') ? AksesUnit::ids($actor) : [];
        $kepala = $actor->userId === null || $actor->agentTokenId !== null ? [] : Unit::query()->withoutGlobalScopes()->whereNull('deleted_at')->where('kepala_user_id', $actor->userId)->pluck('id')->all();

        return SuratKeluar::query()->withoutGlobalScope('unit')->where('jenis_surat', '!=', JenisSurat::Umum->value)
            ->when($ids !== null, fn (Builder $q) => $q->whereIn('surat_keluar.unit_id', [...(array) $ids, ...$kepala]));
    }

    /**
     * Surat rahasia hanya untuk pencatat, pemegang hak disposisi, dan penerima disposisinya.
     *
     * @param  Builder<SuratMasuk>  $q
     * @return Builder<SuratMasuk>
     */
    public static function saringRahasia(Builder $q, Actor $actor): Builder
    {
        return $actor->isSystem() || $actor->can('surat.disposisi') ? $q : $q->where(fn (Builder $q) => $q->where('sifat', '!=', 'rahasia')->orWhere('surat_masuk.created_by', $actor->userId ?? 0)
            ->orWhereHas('disposisi', fn (Builder $q) => $q->where('kepada_user_id', $actor->userId ?? 0)));
    }

    /** Isi dan pindaian surat masuk: petugas di cakupan unitnya, atau penerima disposisi. */
    public static function bacaMasuk(Actor $actor, SuratMasuk $s): bool
    {
        if ($actor->userId === null) {
            return $actor->isSystem();
        }

        if (Disposisi::query()->where('surat_masuk_id', $s->id)->where('kepada_user_id', $actor->userId)->exists()) {
            return true;
        }

        $petugas = $actor->can('surat.view') || $actor->can('surat.masuk') || $actor->can('surat.disposisi');

        return $petugas && ($s->unit_id === null || AksesUnit::boleh($actor, $s->unit_id)) && self::saringRahasia(SuratMasuk::query()->withoutGlobalScope('unit')->whereKey($s->id), $actor)->exists();
    }
}
