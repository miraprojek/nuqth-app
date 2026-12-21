<?php

namespace App\Actions\Ujian;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\Pegawai;
use App\Models\UjianRuangSesi;
use App\Models\UjianSesiPengawas;
use App\Models\UjianTulisJadwal;
use App\Queries\Ujian\PetugasUjian;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Tetapkan pengawas satu ruang-sesi, atau cadangan satu sesi, secara manual (Tahap 12C-2, D-152). Daftar menggantikan
 * penugasan yang belum hadir di tempat itu, lalu dikunci agar Susun otomatis tidak menggesernya. R1.
 *
 * Input: ujian_event_id, tanggal, sesi_ke, ujian_ruang_sesi_id? (kosong = cadangan), pegawai_ids[].
 */
final class SimpanPengawas extends Action
{
    use AksesEvent;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Simpan pengawas ujian';
    }

    public function permission(): string
    {
        return 'ujian_event.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehEvent($actor, self::event($input['ujian_event_id'] ?? null));
    }

    public function rules(array $input): array
    {
        return [
            'ujian_event_id' => ['required', 'integer', self::eventAda()],
            'tanggal' => ['required', 'date'],
            'sesi_ke' => ['required', 'integer', 'min:1', 'max:6'],
            'ujian_ruang_sesi_id' => ['nullable', 'integer'],
            'pegawai_ids' => ['present', 'array', 'max:10'],
            'pegawai_ids.*' => ['integer', 'distinct', 'exists:pegawai,id'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $event = self::event($input['ujian_event_id']) ?? throw ValidationException::withMessages(['ujian_event_id' => 'Event tidak ditemukan.']);
        self::pastikanBelumSelesai($event);
        $tanggal = Carbon::parse((string) $input['tanggal'])->toDateString();
        $sesi = (int) $input['sesi_ke'];
        $rs = null;

        if (! empty($input['ujian_ruang_sesi_id'])) {
            $rs = UjianRuangSesi::query()->where('ujian_event_id', $event->id)->whereDate('tanggal', $tanggal)->where('sesi_ke', $sesi)->find($input['ujian_ruang_sesi_id'])
                ?? throw ValidationException::withMessages(['ujian_ruang_sesi_id' => 'Ruang-sesi tidak cocok dengan event, tanggal, dan sesi.']);
        }

        $jadwal = UjianTulisJadwal::query()->where('ujian_event_id', $event->id)->whereDate('tanggal', $tanggal)->where('sesi_ke', $sesi);
        $mulai = $rs !== null ? $rs->mulai : Carbon::parse((string) $jadwal->min('mulai'));
        $selesai = $rs !== null ? $rs->selesai : Carbon::parse((string) $jadwal->max('selesai'));

        if ($rs === null && ! $jadwal->exists()) {
            throw ValidationException::withMessages(['sesi_ke' => 'Tidak ada jadwal ujian tulis pada sesi ini.']);
        }

        $tempat = fn () => UjianSesiPengawas::query()->where('ujian_event_id', $event->id)->whereDate('tanggal', $tanggal)->where('sesi_ke', $sesi)
            ->where('status', 'bertugas')->where('ujian_ruang_sesi_id', $rs?->id);
        $sebelum = $tempat()->pluck('pegawai_id')->all();
        $baru = array_map(intval(...), $input['pegawai_ids']);

        foreach ($baru as $id) {
            $nama = Pegawai::query()->withoutGlobalScopes()->find($id)?->nama() ?? "Pegawai #{$id}";
            $lain = UjianSesiPengawas::query()->where('ujian_event_id', $event->id)->whereDate('tanggal', $tanggal)->where('sesi_ke', $sesi)
                ->where('pegawai_id', $id)->where(fn ($q) => $rs === null ? $q->whereNotNull('ujian_ruang_sesi_id') : $q->where(fn ($w) => $w->whereNull('ujian_ruang_sesi_id')->orWhere('ujian_ruang_sesi_id', '!=', $rs->id)))
                ->with('ruangSesi.ruang')->first();

            if ($lain !== null) {
                throw ValidationException::withMessages(['pegawai_ids' => "{$nama} sudah bertugas di ".($lain->ruangSesi?->ruang->nama ?? 'cadangan').' pada sesi ini. Lepas dari sana dulu.']);
            }

            if (($bentrok = PetugasUjian::bentrokPegawai($id, $mulai, $selesai, $event->id)) !== null) {
                throw ValidationException::withMessages(['pegawai_ids' => "{$nama} bentrok: {$bentrok}."]);
            }
        }

        if ($tempat()->whereNotIn('pegawai_id', $baru)->whereNotNull('hadir_pada')->exists()) {
            throw ValidationException::withMessages(['pegawai_ids' => 'Pengawas yang sudah hadir tidak bisa dilepas; gunakan Ganti pengawas.']);
        }

        // Riwayat penggantian (menggantikan_id) tetap ditautkan; yang dilepas cukup dihapus karena belum bertugas.
        $tempat()->whereNotIn('pegawai_id', $baru)->delete();

        foreach ($baru as $id) {
            UjianSesiPengawas::query()->updateOrCreate(
                ['ujian_event_id' => $event->id, 'tanggal' => $tanggal, 'sesi_ke' => $sesi, 'pegawai_id' => $id],
                ['ujian_ruang_sesi_id' => $rs?->id, 'status' => 'bertugas', 'dikunci' => true],
            );
        }

        return ActionResult::ok(data: ['pegawai_ids' => $baru], subject: $rs ?? $event, before: ['pegawai_ids' => $sebelum], after: ['pegawai_ids' => $baru],
            message: ($rs === null ? 'Cadangan' : "Pengawas {$rs->ruang->nama}").' tersimpan.');
    }
}
