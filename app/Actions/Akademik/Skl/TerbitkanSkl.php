<?php

namespace App\Actions\Akademik\Skl;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusRapor;
use App\Enums\StatusSkl;
use App\Models\PengaturanRapor;
use App\Models\Rapor;
use App\Models\Santri;
use App\Models\Skl;
use App\Models\Unit;
use App\Support\Akademik\HitungNilai;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Menerbitkan E-Ijazah/SKL digital ber-QR (SPEC §6.3). Nilai = rata-rata per mapel dari seluruh rapor
 * final/terbit santri di unit itu; identitas & nilai dibekukan di skl.data. Kode verifikasi acak
 * untuk halaman publik /verifikasi/{kode}. Satu SKL berlaku per santri. R2.
 */
final class TerbitkanSkl extends Action
{
    use CakupanUnit;

    /** Tanpa huruf/angka yang mirip (0/O, 1/I/L) agar mudah diketik dari kertas. */
    private const ABJAD = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Terbitkan SKL';
    }

    public function permission(): string
    {
        return 'skl.terbitkan';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, Santri::class, self::id($input, 'santri_id'));
    }

    public function rules(array $input): array
    {
        return [
            'santri_id' => ['required', 'integer', Rule::exists('santri', 'id')->whereNull('deleted_at')],
            'tanggal_lulus' => ['required', 'date'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $santri = Santri::query()->withoutGlobalScopes()->findOrFail($input['santri_id']);

        if (Skl::query()->withoutGlobalScopes()->where('santri_id', $santri->id)->where('status', StatusSkl::Terbit->value)->exists()) {
            throw ValidationException::withMessages(['santri_id' => 'SKL '.istilah('santri').' ini sudah terbit. Cabut lebih dulu bila perlu diganti.']);
        }

        $rapor = Rapor::query()->withoutGlobalScopes()
            ->where('santri_id', $santri->id)
            ->where('unit_id', $santri->unit_id)
            ->whereIn('status', [StatusRapor::Final->value, StatusRapor::Terbit->value])
            ->orderBy('tahun_ajaran_id')->orderBy('semester')
            ->get();

        if ($rapor->isEmpty()) {
            throw ValidationException::withMessages(['santri_id' => 'Belum ada rapor final untuk dasar nilai SKL.']);
        }

        $kumpulan = [];

        foreach ($rapor as $r) {
            foreach ((array) ($r->data['mapel'] ?? []) as $m) {
                if (($m['nilai'] ?? null) !== null) {
                    $kumpulan[$m['nama']][] = (float) $m['nilai'];
                }
            }
        }

        $mapel = [];

        foreach ($kumpulan as $nama => $nilai) {
            $mapel[] = ['nama' => $nama, 'nilai' => HitungNilai::bulat(array_sum($nilai) / count($nilai))];
        }

        $rata = $mapel === [] ? null : HitungNilai::bulat(array_sum(array_column($mapel, 'nilai')) / count($mapel));
        $unit = Unit::query()->withoutGlobalScopes()->with('kepala')->findOrFail($santri->unit_id);
        $terakhir = $rapor->last();
        $taId = $terakhir->tahun_ajaran_id;
        $tahun = (string) now()->parse($input['tanggal_lulus'])->year;
        $awalan = "SKL/{$unit->kode}/{$tahun}/";
        $urut = Skl::query()->withoutGlobalScopes()->withTrashed()->where('nomor', 'like', $awalan.'%')->count() + 1;

        $skl = Skl::query()->create([
            'santri_id' => $santri->id,
            'unit_id' => $unit->id,
            'tahun_ajaran_id' => $taId,
            'nomor' => $awalan.str_pad((string) $urut, 4, '0', STR_PAD_LEFT),
            'kode_verifikasi' => $this->kodeUnik(),
            'tanggal_lulus' => $input['tanggal_lulus'],
            'rata_rata' => $rata,
            'status' => StatusSkl::Terbit,
            'data' => [
                'santri' => [
                    'nama' => $santri->nama,
                    'nis' => $santri->nis,
                    'nisn' => $santri->nisn,
                    'ttl' => trim(($santri->tempat_lahir ?? '').', '.($santri->tanggal_lahir?->translatedFormat('d F Y') ?? ''), ', '),
                ],
                'unit' => [
                    'kode' => $unit->kode,
                    'nama' => $unit->nama,
                    'npsn' => $unit->npsn,
                    'kepala' => $unit->kepala?->name,
                    'jabatan_kepala' => PengaturanRapor::untukUnit($unit->id)->jabatan_kepala ?: 'Kepala',
                ],
                'tahun_ajaran' => $terakhir->tahunAjaran->nama,
                'mapel' => $mapel,
            ],
        ]);

        return ActionResult::ok(
            data: ['skl_id' => $skl->id, 'nomor' => $skl->nomor, 'kode_verifikasi' => $skl->kode_verifikasi, 'url' => $skl->urlVerifikasi()],
            subject: $skl,
            before: [],
            after: ['santri_id' => $santri->id, 'nomor' => $skl->nomor, 'rata_rata' => $rata],
            message: "SKL {$santri->nama} terbit ({$skl->nomor}).",
        );
    }

    private function kodeUnik(): string
    {
        do {
            $kode = '';

            for ($i = 0; $i < 10; $i++) {
                $kode .= self::ABJAD[random_int(0, strlen(self::ABJAD) - 1)];
            }
        } while (Skl::query()->withoutGlobalScopes()->withTrashed()->where('kode_verifikasi', $kode)->exists());

        return $kode;
    }
}
