<?php

namespace App\Actions\Ujian;

use App\Actions\Action;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\Kelas;
use App\Models\Mapel;
use App\Models\UjianTulisJadwal;
use App\Support\Akademik\KonteksRombel;
use App\Support\Ujian\TataTulis;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Buat, pindahkan, atau kunci satu jadwal ujian tulis (Tahap 12C-2). Rombel peserta diambil otomatis dari rombel event
 * yang memang mengajarkan mapel itu pada tingkat tersebut, sehingga mapel pondok tidak pernah masuk rombel formal. R1.
 *
 * Input: ujian_tulis_jadwal_id? | (ujian_event_id, mapel_id, tingkat), tanggal, sesi_ke, mulai?, selesai?, dikunci?.
 */
final class SimpanJadwalTulis extends Action
{
    use AksesEvent, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Simpan jadwal ujian tulis';
    }

    public function permission(): string
    {
        return 'ujian_event.kelola';
    }

    public function prepare(array $input): array
    {
        $jadwal = isset($input['ujian_tulis_jadwal_id']) ? UjianTulisJadwal::query()->find($input['ujian_tulis_jadwal_id']) : null;

        return $jadwal === null ? $input : ['ujian_event_id' => $jadwal->ujian_event_id, 'mapel_id' => $jadwal->mapel_id, 'tingkat' => $jadwal->tingkat, ...$input];
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehEvent($actor, self::event($input['ujian_event_id'] ?? null));
    }

    public function rules(array $input): array
    {
        return [
            'ujian_tulis_jadwal_id' => ['nullable', 'integer', 'exists:ujian_tulis_jadwal,id'],
            'ujian_event_id' => ['required', 'integer', self::eventAda()],
            'mapel_id' => ['required', 'integer', 'exists:mapel,id'],
            'tingkat' => ['required', 'integer', 'min:1', 'max:20'],
            'tanggal' => ['required', 'date'],
            'sesi_ke' => ['required', 'integer', 'min:1', 'max:6'],
            'mulai' => ['nullable', 'date_format:H:i'],
            'selesai' => ['nullable', 'date_format:H:i', 'required_with:mulai'],
            'dikunci' => ['sometimes', 'boolean'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $event = self::event($input['ujian_event_id']) ?? throw ValidationException::withMessages(['ujian_event_id' => 'Event tidak ditemukan.']);
        self::pastikanBisaDisusun($event);

        $tanggal = Carbon::parse((string) $input['tanggal'])->toDateString();

        if ($tanggal < $event->tanggal_mulai->toDateString() || $tanggal > $event->tanggal_selesai->toDateString()) {
            throw ValidationException::withMessages(['tanggal' => 'Tanggal di luar rentang event.']);
        }

        if ((int) $input['sesi_ke'] > count(TataTulis::atur($event)['slot']) && empty($input['mulai'])) {
            throw ValidationException::withMessages(['sesi_ke' => 'Sesi ini belum diatur jamnya. Isi jam mulai & selesai atau tambah sesi di pengaturan.']);
        }

        $kunci = "{$input['mapel_id']}-{$input['tingkat']}";
        $butir = TataTulis::butir($event)[$kunci] ?? null;
        $mapel = Mapel::query()->withoutGlobalScopes()->findOrFail((int) $input['mapel_id']);

        if ($butir === null) {
            throw ValidationException::withMessages(['mapel_id' => "{$mapel->nama} tidak diajarkan di rombel tingkat {$input['tingkat']} event ini, atau ditandai tidak diujikan tulis."]);
        }

        foreach (Kelas::query()->withoutGlobalScopes()->whereIn('id', array_keys($butir['rombel']))->get() as $kelas) {
            KonteksRombel::pastikanMurni($kelas, $mapel);
        }

        $jadwal = isset($input['ujian_tulis_jadwal_id']) ? UjianTulisJadwal::query()->findOrFail($input['ujian_tulis_jadwal_id']) : new UjianTulisJadwal(['ujian_event_id' => $event->id]);

        if (UjianTulisJadwal::query()->where('ujian_event_id', $event->id)->where('mapel_id', $mapel->id)->where('tingkat', $input['tingkat'])->whereKeyNot($jadwal->id ?? 0)->exists()) {
            throw ValidationException::withMessages(['mapel_id' => "{$mapel->nama} tingkat {$input['tingkat']} sudah terjadwal. Pindahkan jadwal yang ada."]);
        }

        [$mulai, $selesai] = empty($input['mulai'])
            ? TataTulis::waktu($event, $tanggal, (int) $input['sesi_ke'])
            : [Carbon::parse("{$tanggal} {$input['mulai']}"), Carbon::parse("{$tanggal} {$input['selesai']}")];

        if ($selesai->lte($mulai)) {
            throw ValidationException::withMessages(['selesai' => 'Jam selesai harus setelah jam mulai.']);
        }

        [$before, $after] = $this->ubahModel($jadwal, array_filter([
            'mapel_id' => $mapel->id, 'tingkat' => (int) $input['tingkat'], 'tanggal' => $tanggal, 'sesi_ke' => (int) $input['sesi_ke'],
            'mulai' => $mulai, 'selesai' => $selesai, 'dikunci' => isset($input['dikunci']) ? (bool) $input['dikunci'] : null,
        ], fn (mixed $v): bool => $v !== null));

        self::sinkronKelas($jadwal, $butir['rombel']);

        return ActionResult::ok(data: ['id' => $jadwal->id], subject: $jadwal, before: $before, after: $after,
            message: "{$mapel->nama} tingkat {$jadwal->tingkat}: {$mulai->translatedFormat('l, d M H.i')}–{$selesai->format('H.i')}.");
    }

    /** @param  array<int, int>  $rombel  kelas_id → mapel_kelas_id */
    public static function sinkronKelas(UjianTulisJadwal $jadwal, array $rombel): void
    {
        $jadwal->kelas()->delete();
        $jadwal->kelas()->createMany(array_map(fn (int $kelas, int $mk): array => ['kelas_id' => $kelas, 'mapel_kelas_id' => $mk], array_keys($rombel), $rombel));
    }
}
