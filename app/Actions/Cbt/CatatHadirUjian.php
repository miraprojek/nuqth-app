<?php

namespace App\Actions\Cbt;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusKelayakan;
use App\Enums\StatusPeserta;
use App\Models\Ujian;
use App\Models\UjianPeserta;
use App\Support\Cbt\AksesPantau;
use App\Support\Ujian\QrPeserta;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Kehadiran ujian CBT: pindai QR kartu peserta atau tandai manual. Terpisah dari absensi harian (D-145). Memindai kartu
 * yang sama dua kali tidak mengubah apa pun. R1.
 */
final class CatatHadirUjian extends Action
{
    use KelolaJadwal, PantauPeserta;

    public const STATUS = ['hadir' => 'Hadir', 'izin' => 'Izin', 'sakit' => 'Sakit', 'alfa' => 'Alfa'];

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Catat kehadiran ujian';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        $ujian = $this->ujian($input['ujian_id'] ?? null);

        return ($ujian === null ? AksesPantau::berizin($actor) : AksesPantau::boleh($actor, $ujian)) && $this->bolehPantau($actor, $input);
    }

    public function rules(array $input): array
    {
        return [
            'ujian_id' => ['required', 'integer', self::jadwalAda()],
            'qr' => ['required_without:peserta_ids', 'nullable', 'string', 'max:300'],
            'peserta_ids' => ['required_without:qr', 'nullable', 'array', 'max:500'],
            'peserta_ids.*' => ['integer', 'distinct', Rule::exists('ujian_peserta', 'id')->where('ujian_id', self::id($input, 'ujian_id') ?? 0)],
            'status' => ['sometimes', Rule::in(array_keys(self::STATUS))],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        if (($input['qr'] ?? null) !== null) {
            return $this->pindai($actor, Ujian::query()->withoutGlobalScopes()->findOrFail((int) $input['ujian_id']), (string) $input['qr']);
        }

        $status = (string) ($input['status'] ?? 'hadir');
        $kueri = UjianPeserta::query()->whereIn('id', $input['peserta_ids']);

        if ($status !== 'hadir' && (clone $kueri)->where('status', '!=', StatusPeserta::Belum->value)->exists()) {
            throw ValidationException::withMessages(['peserta_ids' => 'Peserta yang sudah mengerjakan tidak bisa ditandai tidak hadir.']);
        }

        $jumlah = $kueri->count();
        $kueri->update(['hadir_status' => $status, 'hadir_metode' => 'manual', 'hadir_pada' => now(), 'hadir_oleh' => $actor->userId]);

        return ActionResult::ok(data: ['jumlah' => $jumlah], after: ['hadir_status' => $status, 'peserta_ids' => $input['peserta_ids']], message: "{$jumlah} peserta ditandai ".mb_strtolower(self::STATUS[$status]).'.');
    }

    private function pindai(Actor $actor, Ujian $ujian, string $qr): ActionResult
    {
        $kartu = QrPeserta::cari($qr) ?? throw ValidationException::withMessages(['qr' => 'QR bukan kartu peserta ujian yang berlaku.']);
        $p = UjianPeserta::query()->with('santri')->lockForUpdate()->where('ujian_id', $ujian->id)->where('santri_id', $kartu->santri_id)->first();

        if ($p === null || $kartu->ujian_event_id !== $ujian->ujian_event_id) {
            throw ValidationException::withMessages(['qr' => 'Kartu ini tidak terdaftar di jadwal ini.']);
        }

        $ruang = AksesPantau::ruang($actor, $ujian);
        $tolak = match (true) {
            $ruang !== null && ! in_array($p->ruang_id, $ruang, true) => "{$p->santri->nama} terdaftar di ruang lain.",
            $kartu->status_kelayakan === StatusKelayakan::Ditangguhkan => "{$p->santri->nama} perlu dikonfirmasi panitia.",
            default => null,
        };

        if ($tolak !== null) {
            throw ValidationException::withMessages(['qr' => $tolak]);
        }

        $data = ['nama' => $p->santri->nama, 'sesi_ke' => $p->sesi_ke, 'sudah' => $p->hadir_status === 'hadir'];

        if ($data['sudah']) {
            return ActionResult::ok(data: $data, message: "{$p->santri->nama} sudah tercatat hadir.");
        }

        $sebelum = ['hadir_status' => $p->hadir_status];
        $p->fill(['hadir_status' => 'hadir', 'hadir_metode' => 'qr', 'hadir_pada' => now(), 'hadir_oleh' => $actor->userId])->save();

        return ActionResult::ok(data: $data, subject: $p, before: $sebelum, after: ['hadir_status' => 'hadir', 'hadir_metode' => 'qr'], message: "{$p->santri->nama} hadir (sesi {$p->sesi_ke}).");
    }
}
