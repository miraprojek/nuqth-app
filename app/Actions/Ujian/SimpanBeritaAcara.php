<?php

namespace App\Actions\Ujian;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\UjianRuangSesi;
use App\Support\Ujian\AksesNaskah;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Draf berita acara ruang-sesi (Tahap 12C-2, D-155): catatan pelaksanaan dan tanda tangan pengawas dari kanvas.
 * Tanda tangan diterima hanya sebagai PNG sungguhan ≤ 200 KB (tanda tangan berkas & ukuran gambar diperiksa) dan
 * disimpan di disk privat. Hitungan hadir tidak diketik: diambil dari presensi saat dicetak. R1.
 *
 * Input: ujian_ruang_sesi_id, catatan?, mulai_aktual? (H:i), selesai_aktual? (H:i), ttd? (data URL PNG).
 */
final class SimpanBeritaAcara extends Action
{
    use AksesEvent;

    public const DISK = 'local';

    private const MAKS_TTD = 200 * 1024;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Simpan berita acara ujian';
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
            'catatan' => ['nullable', 'string', 'max:1000'],
            'mulai_aktual' => ['nullable', 'date_format:H:i'],
            'selesai_aktual' => ['nullable', 'date_format:H:i'],
            'ttd' => ['nullable', 'string', 'max:300000', 'starts_with:data:image/png;base64,'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        /** @var UjianRuangSesi $rs */
        $rs = UjianRuangSesi::query()->lockForUpdate()->findOrFail($input['ujian_ruang_sesi_id']);

        if ($rs->ba_final_pada !== null) {
            throw ValidationException::withMessages(['ujian_ruang_sesi_id' => 'Berita acara sudah final dan tidak bisa diubah.']);
        }

        $lama = $rs->berita_acara ?? [];
        $baru = array_merge($lama, array_intersect_key($input, array_flip(['catatan', 'mulai_aktual', 'selesai_aktual'])), [
            'pengawas_id' => AksesNaskah::pegawaiId($actor) ?? ($lama['pengawas_id'] ?? null),
        ]);
        $ttdLama = $rs->ttd_path;

        if (! empty($input['ttd'])) {
            $png = base64_decode(substr((string) $input['ttd'], strlen('data:image/png;base64,')), true);
            $ukuran = $png === false ? false : @getimagesizefromstring($png);

            if ($png === false || strlen($png) > self::MAKS_TTD || ! str_starts_with($png, "\x89PNG\r\n\x1a\n") || $ukuran === false || $ukuran[2] !== IMAGETYPE_PNG || $ukuran[0] > 1600 || $ukuran[1] > 800) {
                throw ValidationException::withMessages(['ttd' => 'Tanda tangan tidak sah. Ulangi goresan tanda tangan.']);
            }

            $path = "ujian-ttd/{$rs->ujian_event_id}/rs{$rs->id}-".substr(hash('sha256', $png), 0, 12).'.png';
            Storage::disk(self::DISK)->put($path, $png);
            $rs->ttd_path = $path;
        }

        $rs->berita_acara = $baru;
        $rs->save();

        if ($ttdLama !== null && $ttdLama !== $rs->ttd_path) {
            Storage::disk(self::DISK)->delete($ttdLama);
        }

        return ActionResult::ok(
            data: ['id' => $rs->id, 'ttd' => $rs->ttd_path !== null],
            subject: $rs,
            before: $lama,
            after: [...$baru, 'ttd' => $rs->ttd_path !== null],
            message: 'Berita acara disimpan.',
        );
    }
}
