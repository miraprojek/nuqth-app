<?php

namespace App\Actions\Ujian;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\KejadianAmplop;
use App\Models\UjianAmplop;
use App\Models\UjianAmplopLog;
use App\Support\Ujian\AksesNaskah;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Rantai penjagaan amplop (Tahap 12C-2, D-154): diambil → dibuka → dikembalikan → diterima, berurutan dan hanya-tambah.
 * Saat dikembalikan/diterima, jumlah LJK wajib diisi dan selisihnya dengan peserta hadir dicatat. Kiriman ulang dengan
 * klien_uuid yang sama (antrean offline Mode Pengawas) tidak menggandakan catatan. R1.
 *
 * Input: kode | ujian_amplop_id, kejadian, jumlah_ljk?, catatan?, klien_uuid?, pada?.
 */
final class CatatAmplop extends Action
{
    use AksesEvent;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Catat amplop naskah';
    }

    public function permission(): ?string
    {
        return null;
    }

    public function prepare(array $input): array
    {
        if (empty($input['ujian_amplop_id']) && ! empty($input['kode'])) {
            $input['ujian_amplop_id'] = UjianAmplop::query()->where('kode', strtoupper(trim((string) $input['kode'])))->value('id');
        }

        return $input;
    }

    public function authorize(Actor $actor, array $input): bool
    {
        $amplop = UjianAmplop::query()->with('jadwal')->find($input['ujian_amplop_id'] ?? 0);

        return $amplop === null ? $actor->isSystem() || $actor->can('ujian_event.view')
            : AksesNaskah::bolehAmplop($actor, $amplop->ujian_ruang_sesi_id) && $this->bolehEvent($actor, self::event($amplop->jadwal->ujian_event_id));
    }

    public function rules(array $input): array
    {
        return [
            'ujian_amplop_id' => ['required', 'integer', 'exists:ujian_amplop,id'],
            'kejadian' => ['required', Rule::in(['diambil', 'dibuka', 'dikembalikan', 'diterima'])],
            'jumlah_ljk' => [Rule::requiredIf(in_array($input['kejadian'] ?? null, ['dikembalikan', 'diterima'], true)), 'nullable', 'integer', 'min:0', 'max:2000'],
            'catatan' => ['nullable', 'string', 'max:200'],
            'klien_uuid' => ['nullable', 'uuid'],
            'pada' => ['nullable', 'date'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        if (! empty($input['klien_uuid']) && ($ada = UjianAmplopLog::query()->where('klien_uuid', $input['klien_uuid'])->first()) !== null) {
            return ActionResult::ok(data: ['id' => $ada->id, 'ulang' => true], subject: $ada->amplop, before: [], after: [], message: 'Sudah tercatat.');
        }

        /** @var UjianAmplop $amplop */
        $amplop = UjianAmplop::query()->with(['jadwal.mapel', 'ruangSesi.ruang'])->lockForUpdate()->findOrFail($input['ujian_amplop_id']);
        $event = self::event($amplop->jadwal->ujian_event_id) ?? throw ValidationException::withMessages(['ujian_amplop_id' => 'Event tidak ditemukan.']);
        self::pastikanBelumSelesai($event, 'ujian_amplop_id');
        $kejadian = KejadianAmplop::from((string) $input['kejadian']);
        $posisiLama = $amplop->posisi;
        $berikut = $posisiLama->berikut();

        if ($berikut !== $kejadian) {
            throw ValidationException::withMessages(['kejadian' => "Amplop {$amplop->ruangSesi->ruang->nama} kini {$posisiLama->getLabel()}; langkah berikutnya ".($berikut?->getLabel() ?? 'tidak ada').'.']);
        }

        $pada = isset($input['pada']) ? Carbon::parse((string) $input['pada']) : now();

        // Waktu dari antrean offline dibatasi: tidak di masa depan, dan tidak sebelum kejadian sebelumnya.
        if ($pada->isFuture() || $pada->lt(Carbon::parse((string) $amplop->log()->max('pada')))) {
            $pada = now();
        }

        $selisih = null;

        if (isset($input['jumlah_ljk'])) {
            $hadir = DB::table('ujian_tulis_hasil as h')->join('ujian_event_peserta as p', 'p.id', '=', 'h.ujian_event_peserta_id')
                ->where('h.ujian_tulis_jadwal_id', $amplop->ujian_tulis_jadwal_id)->where('p.ruang_id', $amplop->ruangSesi->ruang_id)
                ->whereIn('h.kehadiran', ['hadir', 'terlambat'])->count();
            $selisih = (int) $input['jumlah_ljk'] - $hadir;
        }

        $log = UjianAmplopLog::query()->create([
            'ujian_amplop_id' => $amplop->id, 'kejadian' => $kejadian->value, 'pegawai_id' => AksesNaskah::pegawaiId($actor), 'jumlah_ljk' => $input['jumlah_ljk'] ?? null,
            'selisih' => $selisih, 'catatan' => $input['catatan'] ?? null, 'klien_uuid' => $input['klien_uuid'] ?? null, 'pada' => $pada, 'created_by' => $actor->userId,
        ]);
        $amplop->update(['posisi' => $kejadian]);

        return ActionResult::ok(
            data: ['id' => $log->id, 'posisi' => $kejadian->value, 'selisih' => $selisih],
            subject: $amplop,
            before: ['posisi' => $posisiLama->value],
            after: ['posisi' => $kejadian->value, 'jumlah_ljk' => $input['jumlah_ljk'] ?? null, 'selisih' => $selisih],
            warnings: $selisih !== null && $selisih !== 0 ? ["Selisih LJK {$selisih} terhadap peserta hadir. Periksa dan catat di berita acara."] : [],
            message: "Amplop {$amplop->jadwal->mapel->nama} – {$amplop->ruangSesi->ruang->nama}: {$kejadian->getLabel()}.",
        );
    }
}
