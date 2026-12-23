<?php

namespace App\Queries\Organisasi;

use App\Enums\StatusSop;
use App\Models\Pegawai;
use App\Models\PenugasanPengurus;
use App\Models\Sop;
use App\Models\SopKonfirmasi;
use App\Models\SopVersi;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * SOP yang wajib dibaca seorang pegawai dan rekap konfirmasinya (D-222). Sasaran dihitung dari penugasan di masa khidmat aktif;
 * SOP tanpa sasaran berlaku untuk semua pegawai unitnya (SOP pondok: semua pegawai).
 */
final class SopPegawai
{
    /** Data pegawai aktif milik akun ini. */
    public static function milik(?int $userId): ?Pegawai
    {
        return $userId === null ? null : Pegawai::query()->withoutGlobalScope('unit')->where('user_id', $userId)->where('is_aktif', true)->first();
    }

    /** @return Builder<Sop> */
    public static function untuk(Pegawai $p): Builder
    {
        $jabatan = PenugasanPengurus::query()->withoutGlobalScope('unit')->berlaku()->where('pegawai_id', $p->id)->with('jabatan')->get()->pluck('jabatan');

        return Sop::query()->withoutGlobalScope('unit')->where('status', StatusSop::Berlaku->value)->where(fn (Builder $q) => $q
            ->where(fn (Builder $q) => $q->whereDoesntHave('sasaran')->where(fn (Builder $q) => $q->whereNull('unit_id')->orWhere('unit_id', $p->unit_id)))
            ->orWhereHas('sasaran', fn (Builder $q) => $q->where(fn (Builder $q) => $q->whereIn('struktur_organisasi_id', $jabatan->pluck('id'))->orWhereIn('divisi_id', $jabatan->pluck('divisi_id')->filter()))));
    }

    /** @return Builder<Sop> SOP sasaran yang versi berlakunya belum dikonfirmasi */
    public static function belum(Pegawai $p): Builder
    {
        return self::untuk($p)->whereDoesntHave('versi', fn (Builder $q) => $q->whereColumn('sop_versi.versi', 'sop.versi_berlaku')
            ->whereHas('konfirmasi', fn (Builder $q) => $q->where('pegawai_id', $p->id)));
    }

    /**
     * Pegawai sasaran di cakupan unit pembaca, yang belum mengonfirmasi lebih dulu.
     *
     * @return Collection<int, array{nama: string, dikonfirmasi: string|null}>
     */
    public static function rekap(Sop $s): Collection
    {
        $sasaran = $s->sasaran()->get();
        $sudah = SopKonfirmasi::query()->whereIn('sop_versi_id', SopVersi::query()->where('sop_id', $s->id)->where('versi', $s->versi_berlaku)->select('id'))->get()->keyBy('pegawai_id');

        return Pegawai::query()->with('user')->where('is_aktif', true)
            ->when($sasaran->isEmpty(), fn (Builder $q) => $q->when($s->unit_id !== null, fn (Builder $q) => $q->where('unit_id', $s->unit_id)))
            ->when($sasaran->isNotEmpty(), fn (Builder $q) => $q->whereIn('id', PenugasanPengurus::query()->withoutGlobalScope('unit')->berlaku()
                ->whereHas('jabatan', fn (Builder $q) => $q->where(fn (Builder $q) => $q->whereIn('id', $sasaran->pluck('struktur_organisasi_id')->filter())->orWhereIn('divisi_id', $sasaran->pluck('divisi_id')->filter())))
                ->select('pegawai_id')))
            ->get()->map(fn (Pegawai $p): array => ['nama' => $p->nama(), 'dikonfirmasi' => $sudah->get($p->id)?->dikonfirmasi_at->translatedFormat('j M Y, H:i')])
            ->sortBy(fn (array $b): array => [$b['dikonfirmasi'] === null ? 0 : 1, $b['nama']])->values();
    }

    /** Pengelola mutu membaca semua versi di cakupan unitnya; pegawai lain hanya versi berlaku yang ditujukan kepadanya. */
    public static function bolehBaca(User $user, SopVersi $v): bool
    {
        if ($user->can('mutu.view') && Sop::query()->whereKey($v->sop_id)->exists()) {
            return true;
        }

        $p = self::milik($user->id);

        return $p !== null && $user->can('organisasi.view') && self::untuk($p)->whereKey($v->sop_id)->where('versi_berlaku', $v->versi)->exists();
    }
}
