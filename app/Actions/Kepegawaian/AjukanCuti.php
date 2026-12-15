<?php

namespace App\Actions\Kepegawaian;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusDokumen;
use App\Models\CutiJenis;
use App\Models\CutiPengajuan;
use App\Models\Pegawai;
use App\Support\AksesUnit;
use Carbon\CarbonPeriod;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Ajukan cuti (D-084). Pegawai mengajukan untuk dirinya; pemegang `cuti.kelola` boleh atas nama pegawai lain.
 * Hari dihitung hari kerja (pengaturan hari sekolah); saldo = kuota tahunan − cuti disetujui/diajukan di tahun itu. R1.
 *
 * Input: pegawai_id?, cuti_jenis_id, mulai, selesai, alasan
 */
final class AjukanCuti extends Action
{
    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Ajukan cuti';
    }

    public function permission(): string
    {
        return 'cuti.ajukan';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        if (! parent::authorize($actor, $input)) {
            return false;
        }

        $id = self::id($input, 'pegawai_id');

        if ($id === null || $id === self::pegawaiMilik($actor)?->id) {
            return true;
        }

        $pegawai = Pegawai::query()->withoutGlobalScopes()->find($id);

        return $actor->can('cuti.kelola') && ($pegawai === null || AksesUnit::boleh($actor, $pegawai->unit_id));
    }

    public function rules(array $input): array
    {
        return [
            'pegawai_id' => ['nullable', 'integer', 'exists:pegawai,id'],
            'cuti_jenis_id' => ['required', 'integer', 'exists:cuti_jenis,id'],
            'mulai' => ['required', 'date_format:Y-m-d'],
            'selesai' => ['required', 'date_format:Y-m-d', 'after_or_equal:mulai'],
            'alasan' => ['required', 'string', 'min:5', 'max:500'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $pegawai = isset($input['pegawai_id']) ? Pegawai::query()->withoutGlobalScopes()->findOrFail((int) $input['pegawai_id']) : self::pegawaiMilik($actor);

        if ($pegawai === null) {
            return ActionResult::rejected('Akun Anda belum terhubung dengan data pegawai.');
        }

        $jenis = CutiJenis::query()->where('is_aktif', true)->findOrFail((int) $input['cuti_jenis_id']);
        $hari = count(self::hariKerja((string) $input['mulai'], (string) $input['selesai']));

        if ($hari === 0) {
            throw ValidationException::withMessages(['mulai' => 'Rentang tanggal tidak memuat hari kerja.']);
        }

        if (Carbon::parse((string) $input['mulai'])->year !== Carbon::parse((string) $input['selesai'])->year) {
            throw ValidationException::withMessages(['selesai' => 'Pisahkan pengajuan cuti yang melewati pergantian tahun.']);
        }

        $bentrok = CutiPengajuan::query()->where('pegawai_id', $pegawai->id)
            ->whereIn('status', [StatusDokumen::Diajukan->value, StatusDokumen::Disetujui->value])
            ->whereDate('mulai', '<=', $input['selesai'])->whereDate('selesai', '>=', $input['mulai'])->exists();

        if ($bentrok) {
            throw ValidationException::withMessages(['mulai' => 'Sudah ada pengajuan cuti pada rentang tanggal ini.']);
        }

        if ($jenis->potong_saldo && $jenis->kuota_tahunan > 0) {
            $sisa = self::sisa($pegawai->id, $jenis, Carbon::parse((string) $input['mulai'])->year);

            if ($hari > $sisa) {
                throw ValidationException::withMessages(['selesai' => "Saldo {$jenis->nama} tersisa {$sisa} hari, diajukan {$hari} hari."]);
            }
        }

        $c = CutiPengajuan::query()->create([
            'pegawai_id' => $pegawai->id, 'cuti_jenis_id' => $jenis->id, 'mulai' => $input['mulai'], 'selesai' => $input['selesai'], 'hari' => $hari,
            'alasan' => trim((string) $input['alasan']), 'status' => StatusDokumen::Diajukan, 'diajukan_oleh' => $actor->userId,
        ]);

        return ActionResult::ok(data: ['id' => $c->id, 'hari' => $hari], subject: $c, before: [],
            after: ['pegawai_id' => $pegawai->id, 'jenis' => $jenis->kode, 'mulai' => $input['mulai'], 'selesai' => $input['selesai'], 'hari' => $hari],
            message: "Cuti {$jenis->nama} {$hari} hari diajukan.");
    }

    public static function pegawaiMilik(Actor $actor): ?Pegawai
    {
        return $actor->userId === null ? null : Pegawai::query()->withoutGlobalScopes()->where('user_id', $actor->userId)->first();
    }

    /** Sisa saldo cuti (hari) untuk jenis & tahun. */
    public static function sisa(int $pegawaiId, CutiJenis $jenis, int $tahun): int
    {
        $terpakai = (int) CutiPengajuan::query()->where('pegawai_id', $pegawaiId)->where('cuti_jenis_id', $jenis->id)
            ->whereIn('status', [StatusDokumen::Diajukan->value, StatusDokumen::Disetujui->value])->whereYear('mulai', $tahun)->sum('hari');

        return max(0, $jenis->kuota_tahunan - $terpakai);
    }

    /**
     * Tanggal hari kerja dalam rentang (pengaturan `absensi.hari_sekolah`, ISO 1 = Senin).
     *
     * @return list<string>
     */
    public static function hariKerja(string $mulai, string $selesai): array
    {
        $hariKerja = array_map('intval', (array) pengaturan('absensi.hari_sekolah', [6, 7, 1, 2, 3, 4]));
        $hasil = [];

        foreach (CarbonPeriod::create($mulai, $selesai) as $tgl) {
            if (in_array($tgl->dayOfWeekIso, $hariKerja, true)) {
                $hasil[] = $tgl->toDateString();
            }
        }

        return $hasil;
    }
}
