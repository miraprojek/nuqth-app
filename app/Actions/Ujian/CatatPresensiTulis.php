<?php

namespace App\Actions\Ujian;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\KehadiranUjian;
use App\Enums\StatusKelayakan;
use App\Models\UjianRuangSesi;
use App\Models\UjianTulisHasil;
use App\Queries\Ujian\RosterRuang;
use App\Support\Ujian\AksesNaskah;
use App\Support\Ujian\QrPeserta;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Presensi ujian tulis satu ruang-sesi, berkelompok (Tahap 12C-2, D-155): dari pindai QR kartu (HMAC diperiksa) atau
 * tandai manual, termasuk kiriman antrean offline Mode Pengawas. Tiap entri ber-`klien_uuid` sehingga kiriman ulang
 * tidak menggandakan; entri yang ditolak tidak menggagalkan entri lain. Pengawas hanya dalam jendela waktu sesi;
 * berita acara final mengunci presensi. R1.
 *
 * Input: ujian_ruang_sesi_id, entri[] {klien_uuid, qr? | peserta_id?, kehadiran?, pada?}.
 */
final class CatatPresensiTulis extends Action
{
    use AksesEvent;

    /** Pindai QR lewat dari menit ini setelah sesi mulai = terlambat. */
    public const TERLAMBAT_MENIT = 15;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Catat presensi ujian tulis';
    }

    public function permission(): ?string
    {
        return null;
    }

    public function authorize(Actor $actor, array $input): bool
    {
        $rs = UjianRuangSesi::query()->find((int) ($input['ujian_ruang_sesi_id'] ?? 0));

        return $rs === null ? $actor->isSystem() || $actor->can('ujian_event.view')
            : AksesNaskah::bolehAwasi($actor, $rs->id) && $this->bolehEvent($actor, self::event($rs->ujian_event_id));
    }

    public function rules(array $input): array
    {
        return [
            'ujian_ruang_sesi_id' => ['required', 'integer', 'exists:ujian_ruang_sesi,id'],
            'entri' => ['required', 'array', 'min:1', 'max:300'],
            'entri.*.klien_uuid' => ['required', 'uuid', 'distinct'],
            'entri.*.qr' => ['nullable', 'string', 'max:300'],
            'entri.*.peserta_id' => ['nullable', 'integer'],
            'entri.*.kehadiran' => ['nullable', Rule::enum(KehadiranUjian::class)],
            'entri.*.pada' => ['nullable', 'date'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        /** @var UjianRuangSesi $rs */
        $rs = UjianRuangSesi::query()->with('ruang')->lockForUpdate()->findOrFail($input['ujian_ruang_sesi_id']);

        if ($rs->ba_final_pada !== null) {
            throw ValidationException::withMessages(['ujian_ruang_sesi_id' => 'Berita acara ruang ini sudah final; presensi terkunci.']);
        }

        $kini = Carbon::now();
        $panitia = $actor->isSystem() || $actor->can('ujian_event.kelola');

        if (! $panitia && ($kini->lt($rs->mulai->copy()->subHour()) || $kini->gt($rs->selesai->copy()->addHours(3)))) {
            throw ValidationException::withMessages(['ujian_ruang_sesi_id' => 'Di luar jendela waktu sesi ini ('.$rs->mulai->format('d/m H.i').'–'.$rs->selesai->format('H.i').').']);
        }

        $roster = array_column(RosterRuang::peserta($rs), null, 'id');
        $sudah = UjianTulisHasil::query()->whereIn('klien_uuid', array_column($input['entri'], 'klien_uuid'))->pluck('klien_uuid')->all();
        $hasil = [];
        $tercatat = 0;

        foreach ($input['entri'] as $e) {
            $hasil[] = $r = $this->satu($e, $rs, $roster, $sudah, $kini);
            $tercatat += ($r['ok'] && ! ($r['ulang'] ?? false)) ? 1 : 0;
        }

        $ditolak = count(array_filter($hasil, fn (array $r): bool => ! $r['ok']));

        return ActionResult::ok(
            data: ['hasil' => $hasil, 'tercatat' => $tercatat, 'ditolak' => $ditolak],
            subject: $rs,
            before: [],
            after: ['tercatat' => $tercatat, 'ditolak' => $ditolak, 'entri' => count($hasil)],
            message: "{$tercatat} presensi tercatat".($ditolak > 0 ? ", {$ditolak} ditolak." : '.'),
        );
    }

    /**
     * @param  array<string, mixed>  $e
     * @param  array<int, array<string, mixed>>  $roster
     * @param  list<string>  $sudah
     * @return array{klien_uuid: string, ok: bool, pesan: string, peserta_id?: int, nama?: string, kehadiran?: string, ulang?: bool}
     */
    private function satu(array $e, UjianRuangSesi $rs, array $roster, array $sudah, Carbon $kini): array
    {
        $uuid = (string) $e['klien_uuid'];
        $tolak = fn (string $pesan): array => ['klien_uuid' => $uuid, 'ok' => false, 'pesan' => $pesan];

        if (in_array($uuid, $sudah, true)) {
            return ['klien_uuid' => $uuid, 'ok' => true, 'ulang' => true, 'pesan' => 'Sudah tercatat.'];
        }

        $id = ! empty($e['qr']) ? QrPeserta::cari((string) $e['qr'])?->id : (int) ($e['peserta_id'] ?? 0);

        if (! $id) {
            return $tolak(! empty($e['qr']) ? 'QR tidak sah atau kartu sudah diganti.' : 'Peserta tidak dikenal.');
        }

        $p = $roster[$id] ?? null;

        if ($p === null) {
            return $tolak('Peserta bukan di ruang '.$rs->ruang->nama.' pada sesi ini.');
        }

        $pada = Carbon::parse($e['pada'] ?? $kini)->max($rs->mulai->copy()->subHour())->min($kini);
        $kehadiran = isset($e['kehadiran']) ? KehadiranUjian::from($e['kehadiran'])
            : ($pada->gt($rs->mulai->copy()->addMinutes(self::TERLAMBAT_MENIT)) ? KehadiranUjian::Terlambat : KehadiranUjian::Hadir);

        if ($p['kelayakan'] === StatusKelayakan::Ditangguhkan->value && $kehadiran->ikutUjian()) {
            return $tolak($p['nama'].' ditangguhkan, tidak boleh mengikuti ujian.');
        }

        $baris = UjianTulisHasil::query()->firstOrNew(['ujian_tulis_jadwal_id' => $p['jadwal_id'], 'ujian_event_peserta_id' => $id]);

        if (! isset($e['kehadiran']) && $baris->kehadiran?->ikutUjian()) {
            return ['klien_uuid' => $uuid, 'ok' => true, 'ulang' => true, 'peserta_id' => $id, 'nama' => $p['nama'], 'kehadiran' => $baris->kehadiran->value, 'pesan' => $p['nama'].' sudah hadir.'];
        }

        $baris->fill([
            'kehadiran' => $kehadiran,
            'hadir_pada' => $kehadiran->ikutUjian() ? $pada : null,
            'cara_hadir' => ! empty($e['qr']) ? 'qr' : 'manual',
            'klien_uuid' => $uuid,
        ])->save();

        return ['klien_uuid' => $uuid, 'ok' => true, 'peserta_id' => $id, 'nama' => $p['nama'], 'kehadiran' => $kehadiran->value, 'pesan' => $p['nama'].': '.$kehadiran->getLabel()];
    }
}
