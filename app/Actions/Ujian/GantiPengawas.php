<?php

namespace App\Actions\Ujian;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\Pegawai;
use App\Models\UjianSesiPengawas;
use App\Queries\Ujian\PetugasUjian;
use Illuminate\Validation\ValidationException;

/**
 * Ganti pengawas ruang yang berhalangan (Tahap 12C-2, D-152). Penugasan lama ditandai "diganti" (tidak dihapus) dan
 * pengganti mewarisi ruangnya; cadangan sesi itu langsung naik. R2: mengubah tugas resmi orang lain, beralasan.
 *
 * Input: ujian_sesi_pengawas_id, pegawai_id (pengganti), alasan.
 */
final class GantiPengawas extends Action
{
    use AksesEvent;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Ganti pengawas ujian';
    }

    public function permission(): string
    {
        return 'ujian_event.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        $tugas = UjianSesiPengawas::query()->find($input['ujian_sesi_pengawas_id'] ?? 0);

        return parent::authorize($actor, $input) && $this->bolehEvent($actor, $tugas === null ? null : self::event($tugas->ujian_event_id));
    }

    public function rules(array $input): array
    {
        return [
            'ujian_sesi_pengawas_id' => ['required', 'integer', 'exists:ujian_sesi_pengawas,id'],
            'pegawai_id' => ['required', 'integer', 'exists:pegawai,id'],
            'alasan' => ['required', 'string', 'min:3', 'max:200'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $lama = UjianSesiPengawas::query()->with('ruangSesi.ruang')->findOrFail($input['ujian_sesi_pengawas_id']);
        $event = self::event($lama->ujian_event_id) ?? throw ValidationException::withMessages(['ujian_sesi_pengawas_id' => 'Event tidak ditemukan.']);
        self::pastikanBelumSelesai($event, 'ujian_sesi_pengawas_id');
        $rs = $lama->ruangSesi ?? throw ValidationException::withMessages(['ujian_sesi_pengawas_id' => 'Cadangan tidak perlu diganti; ubah lewat daftar cadangan.']);

        if ($lama->status !== 'bertugas') {
            throw ValidationException::withMessages(['ujian_sesi_pengawas_id' => 'Penugasan ini sudah diganti.']);
        }

        $pengganti = (int) $input['pegawai_id'];

        if ($pengganti === $lama->pegawai_id) {
            throw ValidationException::withMessages(['pegawai_id' => 'Pilih pegawai lain sebagai pengganti.']);
        }

        $nama = Pegawai::query()->withoutGlobalScopes()->find($pengganti)?->nama() ?? "Pegawai #{$pengganti}";
        $sesiIni = UjianSesiPengawas::query()->where('ujian_event_id', $event->id)->whereDate('tanggal', $lama->tanggal)->where('sesi_ke', $lama->sesi_ke)->where('pegawai_id', $pengganti)->first();

        if ($sesiIni !== null && ($sesiIni->ujian_ruang_sesi_id !== null || $sesiIni->status !== 'bertugas')) {
            throw ValidationException::withMessages(['pegawai_id' => "{$nama} sudah bertugas atau sudah diganti pada sesi ini."]);
        }

        if (($bentrok = PetugasUjian::bentrokPegawai($pengganti, $rs->mulai, $rs->selesai, $event->id)) !== null) {
            throw ValidationException::withMessages(['pegawai_id' => "{$nama} bentrok: {$bentrok}."]);
        }

        $lama->update(['status' => 'diganti', 'alasan' => $input['alasan']]);
        $baru = $sesiIni ?? new UjianSesiPengawas(['ujian_event_id' => $event->id, 'tanggal' => $lama->tanggal, 'sesi_ke' => $lama->sesi_ke, 'pegawai_id' => $pengganti]);
        $baru->fill(['ujian_ruang_sesi_id' => $rs->id, 'status' => 'bertugas', 'dikunci' => true, 'menggantikan_id' => $lama->id, 'alasan' => $input['alasan']])->save();

        return ActionResult::ok(
            data: ['id' => $baru->id, 'dari_cadangan' => $sesiIni !== null],
            subject: $rs,
            before: ['pegawai_id' => $lama->pegawai_id],
            after: ['pegawai_id' => $pengganti, 'alasan' => $input['alasan']],
            message: "{$nama} menggantikan pengawas di {$rs->ruang->nama}.",
        );
    }
}
