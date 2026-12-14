<?php

namespace App\Actions\Absensi;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\CaraPersetujuan;
use App\Enums\JenisOrang;
use App\Enums\JenisPersetujuanData;
use App\Enums\StatusPersetujuanData;
use App\Models\FaceEmbedding;
use App\Models\PersetujuanData;
use App\Models\Santri;
use App\Queries\PersetujuanBerlaku;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Catat persetujuan (atau pencabutan) wali atas pemrosesan GPS & wajah anak (SPEC §14 UU PDP). R2.
 * Riwayat: setiap perubahan = baris baru. Mencabut persetujuan wajah MENGHAPUS PERMANEN embedding anak (D-041).
 *
 * Input: santri_id, jenis (gps|wajah), status (diberikan|dicabut), cara, wali_id?, berlaku_pada?, catatan?.
 */
final class CatatPersetujuanData extends Action
{
    use CakupanUnit;

    public function __construct(private readonly PersetujuanBerlaku $berlaku) {}

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Catat persetujuan data '.mb_strtolower(istilah('wali'));
    }

    public function permission(): string
    {
        return 'persetujuan_data.catat';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, Santri::class, self::id($input, 'santri_id'));
    }

    public function rules(array $input): array
    {
        return [
            'santri_id' => ['required', 'integer', 'exists:santri,id'],
            'jenis' => ['required', Rule::enum(JenisPersetujuanData::class)],
            'status' => ['required', Rule::enum(StatusPersetujuanData::class)],
            'cara' => ['required', Rule::enum(CaraPersetujuan::class)],
            'wali_id' => ['nullable', 'integer', 'exists:wali,id'],
            'berlaku_pada' => ['nullable', 'date', 'before_or_equal:now'],
            'catatan' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $santri = Santri::query()->withoutGlobalScopes()->findOrFail((int) $input['santri_id']);
        $jenis = JenisPersetujuanData::from((string) $input['jenis']);
        $status = StatusPersetujuanData::from((string) $input['status']);
        $waliId = isset($input['wali_id']) ? (int) $input['wali_id'] : null;

        if ($waliId !== null && ! DB::table('santri_wali')->where('santri_id', $santri->id)->where('wali_id', $waliId)->exists()) {
            throw ValidationException::withMessages(['wali_id' => istilah('wali')." ini tidak terhubung dengan {$santri->nama}."]);
        }

        $lama = $this->berlaku->terbaru($santri->id, $jenis);

        if ($lama?->status === $status) {
            return ActionResult::ok(data: ['id' => $lama->id], before: [], after: [], warnings: ['Tidak ada perubahan: status persetujuan sudah '.$status->getLabel().'.'], message: 'Tidak ada perubahan.');
        }

        $baris = PersetujuanData::query()->create([
            'santri_id' => $santri->id,
            'wali_id' => $waliId,
            'jenis' => $jenis,
            'status' => $status,
            'cara' => CaraPersetujuan::from((string) $input['cara']),
            'berlaku_pada' => isset($input['berlaku_pada']) ? CarbonImmutable::parse((string) $input['berlaku_pada']) : now(),
            'catatan' => ($input['catatan'] ?? null) ?: null,
            'dicatat_oleh' => $actor->userId,
        ]);

        $dihapus = 0;

        if ($jenis === JenisPersetujuanData::Wajah && $status === StatusPersetujuanData::Dicabut) {
            $dihapus = FaceEmbedding::query()->where('person_type', JenisOrang::Santri->value)->where('person_id', $santri->id)->delete();
        }

        $pesan = "Persetujuan {$jenis->getLabel()} {$santri->nama}: {$status->getLabel()}.".($dihapus > 0 ? " {$dihapus} sampel wajah dihapus permanen." : '');

        return ActionResult::ok(
            data: ['id' => $baris->id, 'embedding_dihapus' => $dihapus],
            subject: $baris,
            before: ['status' => $lama?->status->value ?? 'belum_ada'],
            after: array_filter([
                'santri_id' => $santri->id,
                'jenis' => $jenis->value,
                'status' => $status->value,
                'cara' => $baris->cara->value,
                'wali_id' => $waliId,
                'sampel_wajah_dihapus' => $dihapus ?: null,
            ], fn (mixed $v): bool => $v !== null),
            message: $pesan,
        );
    }
}
