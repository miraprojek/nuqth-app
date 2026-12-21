<?php

namespace App\Actions\Ujian;

use App\Actions\Action;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\JalurEvent;
use App\Enums\ModaUjian;
use App\Enums\StatusEvent;
use App\Models\Kelas;
use App\Models\UjianEvent;
use App\Support\Akademik\Periode;
use App\Support\AksesUnit;
use App\Support\Ujian\NomorPeserta;
use Closure;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Buat/ubah event ujian beserta rombel pesertanya (Tahap 12C-1, D-144). R1. Hanya saat Draf/Persiapan.
 * Rombel boleh lintas unit selama sesuai jalur, periode setara (nama tahun ajaran), dan di cakupan unit pengguna.
 *
 * Input: ujian_event_id?, unit_id, tahun_ajaran_id, semester, jenis_ujian, nama, moda_utama, jalur, pola_no_peserta?,
 * pisah_jk?, termasuk_minggu?, tanggal_mulai, tanggal_selesai, kelas_ids[], pengaturan?.
 */
final class SimpanEvent extends Action
{
    use AksesEvent, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Simpan event ujian';
    }

    public function permission(): string
    {
        return 'ujian_event.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input)
            && $this->bolehEvent($actor, self::event($input['ujian_event_id'] ?? null))
            && (self::id($input, 'unit_id') === null || AksesUnit::boleh($actor, self::id($input, 'unit_id')));
    }

    public function rules(array $input): array
    {
        return [
            'ujian_event_id' => ['nullable', 'integer', self::eventAda()],
            'unit_id' => ['required', 'integer', 'exists:units,id'],
            'tahun_ajaran_id' => ['required', 'integer', Rule::exists('tahun_ajaran', 'id')->where('unit_id', self::id($input, 'unit_id') ?? 0)->whereNull('deleted_at')],
            'semester' => ['required', 'integer', 'in:1,2'],
            'jenis_ujian' => ['required', 'string', Rule::exists('ujian_jenis', 'kode')->where('is_aktif', true)],
            'nama' => ['required', 'string', 'max:150'],
            'moda_utama' => ['required', Rule::enum(ModaUjian::class)],
            'jalur' => ['required', Rule::enum(JalurEvent::class)],
            'pola_no_peserta' => ['sometimes', 'string', 'max:60', function (string $atribut, mixed $nilai, Closure $gagal): void {
                if (! NomorPeserta::sah((string) $nilai)) {
                    $gagal('Pola nomor peserta wajib memuat {URUT} dan hanya boleh memakai {JENIS}, {TA}, {SMT}, {UNIT}, {TINGKAT}, huruf, angka, atau - / .');
                }
            }],
            'pisah_jk' => ['sometimes', 'boolean'],
            'termasuk_minggu' => ['sometimes', 'boolean'],
            'tanggal_mulai' => ['required', 'date'],
            'tanggal_selesai' => ['required', 'date', 'after_or_equal:tanggal_mulai'],
            'kelas_ids' => ['required', 'array', 'min:1', 'max:200'],
            'kelas_ids.*' => ['integer', 'distinct', Rule::exists('kelas', 'id')->whereNull('deleted_at')],
            'pengaturan' => ['sometimes', 'nullable', 'array'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $event = self::event($input['ujian_event_id'] ?? null) ?? new UjianEvent(['status' => StatusEvent::Draft, 'pola_no_peserta' => UjianEvent::POLA_BAWAAN]);
        $baru = ! $event->exists;

        if (! $baru) {
            self::pastikanBisaDisusun($event);
        }

        $kelasIds = $this->kelasSah($actor, $input);
        $lama = $baru ? [] : $event->kelas()->pluck('kelas.id')->map(fn (mixed $id): int => (int) $id)->sort()->values()->all();

        if (! $baru && $event->peserta()->exists()) {
            $this->pastikanIdentitasTetap($event, $input);

            if ($event->peserta()->whereIn('kelas_id', array_diff($lama, $kelasIds))->exists()) {
                throw ValidationException::withMessages(['kelas_ids' => 'Rombel yang sudah memiliki peserta terdaftar tidak dapat dikeluarkan dari event.']);
            }
        }

        unset($input['ujian_event_id'], $input['kelas_ids']);
        [$before, $after] = $this->ubahModel($event, $input);

        if ($lama !== $kelasIds) {
            $event->kelas()->sync($kelasIds);
            $before['kelas_ids'] = $lama;
            $after['kelas_ids'] = $kelasIds;
        }

        return ActionResult::ok(
            data: ['id' => $event->id],
            subject: $event,
            before: $baru ? [] : $before,
            after: $after,
            warnings: $after === [] ? ['Tidak ada perubahan.'] : [],
            message: "Event {$event->nama} tersimpan.",
        );
    }

    /** @param  array<string, mixed>  $input */
    private function pastikanIdentitasTetap(UjianEvent $event, array $input): void
    {
        $uji = (clone $event)->fill(array_intersect_key($input, array_flip(['unit_id', 'tahun_ajaran_id', 'semester', 'jenis_ujian', 'pola_no_peserta'])));

        if ($uji->isDirty()) {
            throw ValidationException::withMessages([(string) array_key_first($uji->getDirty()) => 'Peserta sudah bernomor, jadi unit, periode, jenis, dan pola nomor tidak dapat diubah.']);
        }
    }

    /**
     * @param  array<string, mixed>  $input
     * @return list<int>
     */
    private function kelasSah(Actor $actor, array $input): array
    {
        $ids = array_values(array_map(intval(...), $input['kelas_ids']));
        sort($ids);
        $tipe = JalurEvent::from((string) $input['jalur'])->tipe();
        $periode = Periode::setara((int) $input['tahun_ajaran_id']);

        foreach (Kelas::query()->withoutGlobalScopes()->whereIn('id', $ids)->get() as $kelas) {
            $pesan = match (true) {
                ! AksesUnit::boleh($actor, $kelas->unit_id) => "Rombel {$kelas->nama} di luar cakupan unit Anda.",
                $tipe !== null && $kelas->tipe_rombel !== $tipe => "Rombel {$kelas->nama} bukan jalur {$tipe->getLabel()}.",
                ! in_array($kelas->tahun_ajaran_id, $periode, true) => "Rombel {$kelas->nama} bukan pada tahun ajaran event ini.",
                default => null,
            };

            if ($pesan !== null) {
                throw ValidationException::withMessages(['kelas_ids' => $pesan]);
            }
        }

        return $ids;
    }
}
