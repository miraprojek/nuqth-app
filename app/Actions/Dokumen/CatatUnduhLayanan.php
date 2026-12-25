<?php

namespace App\Actions\Dokumen;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\Evoting;
use App\Models\LaporanKerusakan;
use App\Models\SuratKeluar;
use App\Support\AksesUnit;
use Illuminate\Validation\Rule;

/**
 * Mencatat unduhan dokumen layanan Fase 8 (surat keluar, label QR ruang, kartu pemilih e-voting, buku digital,
 * foto laporan kerusakan) agar jejak aksesnya ada di audit (pola D-063). Dokumen dibuat di luar Action. R1.
 *
 * Input: jenis, id?
 */
final class CatatUnduhLayanan extends Action
{
    use CakupanUnit;

    public const SURAT_KELUAR = 'surat_keluar';

    public const LABEL_RUANG = 'label_ruang';

    public const KARTU_PEMILIH = 'kartu_pemilih';

    public const BUKU_DIGITAL = 'buku_digital';

    public const FOTO_KERUSAKAN = 'foto_kerusakan';

    private const IZIN = [
        self::SURAT_KELUAR => 'surat.view',
        self::LABEL_RUANG => 'sarpras.kelola',
        self::KARTU_PEMILIH => 'evoting.kelola',
        self::BUKU_DIGITAL => 'perpustakaan.view',
        self::FOTO_KERUSAKAN => 'sarpras.view',
    ];

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Unduh dokumen layanan';
    }

    public function rules(array $input): array
    {
        return [
            'jenis' => ['required', Rule::in(array_keys(self::IZIN))],
            'id' => ['nullable', 'integer'],
            'ids' => ['nullable', 'array'],
            'ids.*' => ['integer'],
        ];
    }

    public function authorize(Actor $actor, array $input): bool
    {
        if ($actor->isSystem()) {
            return true;
        }

        $jenis = (string) ($input['jenis'] ?? '');

        if (! isset(self::IZIN[$jenis]) || ! $actor->can(self::IZIN[$jenis])) {
            return false;
        }

        // Kartu pemilih memuat kode suara: pemilihan tingkat yayasan hanya untuk aktor lintas unit.
        if ($jenis === self::KARTU_PEMILIH) {
            return $this->bolehUnitTarget($actor, Evoting::class, self::id($input, 'id'));
        }

        $unitId = match ($jenis) {
            self::SURAT_KELUAR => SuratKeluar::query()->withoutGlobalScopes()->whereKey(self::id($input, 'id'))->value('unit_id'),
            self::FOTO_KERUSAKAN => LaporanKerusakan::query()->withoutGlobalScopes()->with(['ruang' => fn ($q) => $q->withoutGlobalScopes()])->find(self::id($input, 'id'))?->ruang?->unit_id,
            default => null,
        };

        return $unitId === null || AksesUnit::boleh($actor, (int) $unitId);
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        return ActionResult::ok(data: ['jenis' => $input['jenis']], before: [],
            after: array_filter(['jenis' => $input['jenis'], 'id' => $input['id'] ?? null, 'ids' => $input['ids'] ?? null]),
            message: 'Unduhan dicatat.');
    }
}
