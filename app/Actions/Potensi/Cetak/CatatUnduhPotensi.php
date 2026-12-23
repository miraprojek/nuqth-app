<?php

namespace App\Actions\Potensi\Cetak;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\PotensiCetak;
use App\Models\PotensiGrouping;
use App\Models\PotensiHasil;
use App\Models\PotensiSesi;
use App\Models\User;
use App\Queries\Potensi\AngketSaya;
use App\Support\Portal\KonteksPortal;
use App\Support\Potensi\AksesPotensi;
use Illuminate\Validation\Rule;

/** Memeriksa hak dan mencatat setiap unduhan dokumen potensi, dari panel maupun Portal (Tahap 12E-1). R1. */
final class CatatUnduhPotensi extends Action
{
    /** Dokumen per rombel sesi. */
    public const KELAS = ['rekap', 'konsep', 'kartu', 'angket', 'rekap-xlsx', 'rekap-csv'];

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Unduh dokumen potensi';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        $jenis = $input['jenis'] ?? null;
        $id = self::id($input, 'id');

        if ($jenis === 'portal') {
            return self::pemilik($actor, $id);
        }

        if (! $actor->isSystem() && ! $actor->can('potensi.cetak')) {
            return false;
        }

        $induk = match ($jenis) {
            'grouping' => PotensiGrouping::query()->withoutGlobalScope('unit')->find($id),
            'massal' => PotensiCetak::query()->withoutGlobalScope('unit')->find($id),
            default => null,
        };

        return match (true) {
            $jenis === 'individu' => $id !== null && AksesPotensi::bolehHasil($actor, $id),
            in_array($jenis, self::KELAS, true) => AksesPotensi::bolehKelas($actor, self::id($input, 'sesi_id'), self::id($input, 'kelas_id')) && self::cocokJenis($actor, $jenis, self::id($input, 'sesi_id')),
            default => $induk !== null && AksesPotensi::bolehKelas($actor, $induk->sesi_id, $induk->kelas_id),
        };
    }

    /** Rekap PDF dan lampiran konsep hanya ada untuk KM; rekap skor penalaran hanya untuk BK, psikolog, dan pimpinan (§B8). */
    private static function cocokJenis(Actor $actor, string $jenis, ?int $sesiId): bool
    {
        $analisis = PotensiSesi::query()->withoutGlobalScope('unit')->find($sesiId)?->instrumen->jenis_analisis;

        return (! in_array($jenis, ['rekap', 'konsep'], true) || $analisis === 'KM') && (! str_starts_with($jenis, 'rekap') || $analisis !== 'PENALARAN' || AksesPotensi::bolehPenalaran($actor));
    }

    public function rules(array $input): array
    {
        $kelas = in_array($input['jenis'] ?? null, self::KELAS, true);

        return [
            'jenis' => ['required', Rule::in(['individu', 'portal', 'grouping', 'massal', ...self::KELAS])],
            'id' => [$kelas ? 'nullable' : 'required', 'integer'],
            'sesi_id' => [$kelas ? 'required' : 'nullable', 'integer'],
            'kelas_id' => [$kelas ? 'required' : 'nullable', 'integer'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $hasil = in_array($input['jenis'], ['individu', 'portal'], true) ? PotensiHasil::query()->withoutGlobalScope('unit')->find($input['id']) : null;

        return ActionResult::ok(subject: $hasil, before: [], after: array_filter([
            'jenis' => $input['jenis'], 'id' => $input['id'] ?? null, 'sesi_id' => $input['sesi_id'] ?? null, 'kelas_id' => $input['kelas_id'] ?? null,
        ]), message: 'Unduhan dicatat.');
    }

    /** Portal: laporan KM santri/anak akun ini, atau laporan EQ/SQ milik santri sendiri, dan hanya bila sesinya membuka hasil. */
    private static function pemilik(Actor $actor, ?int $hasilId): bool
    {
        $user = $actor->userId === null ? null : User::query()->find($actor->userId);
        $h = $hasilId === null ? null : PotensiHasil::query()->withoutGlobalScope('unit')->find($hasilId);

        return $user !== null && $h !== null && $actor->can('portal.potensi') && $h->dokumen_verifikasi_id !== null
            && ($k = new KonteksPortal($user))->milik($h->santri_id) && AngketSaya::hasil($h->santri_id, $k->isWali())->contains('id', $h->id);
    }
}
