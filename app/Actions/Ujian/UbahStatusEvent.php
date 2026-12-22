<?php

namespace App\Actions\Ujian;

use App\Actions\Action;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\ModaUjian;
use App\Enums\PeranPenguji;
use App\Enums\StatusEvent;
use App\Models\UjianEvent;
use App\Models\UjianLisanMajelis;
use App\Models\UjianLisanPenguji;
use App\Models\UjianLisanPos;
use App\Queries\Ujian\RadarUjian;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Majukan/mundurkan siklus event satu langkah: Draf → Persiapan → Berlangsung → Koreksi → Selesai → Arsip (D-144). R1.
 * Penjaga 12C-2: jadwal tulis tanpa bentrok merah / rotasi & ketua lisan sebelum Berlangsung; nilai terkunci sebelum Selesai.
 *
 * Input: ujian_event_id, status.
 */
final class UbahStatusEvent extends Action
{
    use AksesEvent, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Ubah tahap event ujian';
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
        return ['ujian_event_id' => ['required', 'integer', self::eventAda()], 'status' => ['required', Rule::enum(StatusEvent::class)]];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $event = self::event($input['ujian_event_id']) ?? throw ValidationException::withMessages(['ujian_event_id' => 'Event tidak ditemukan.']);
        $tujuan = StatusEvent::from((string) $input['status']);

        if ($tujuan !== $event->status->berikut() && $tujuan !== $event->status->sebelumnya()) {
            throw ValidationException::withMessages(['status' => "Dari {$event->status->getLabel()} tidak bisa langsung ke {$tujuan->getLabel()}; tahap bergerak satu langkah."]);
        }

        if ($event->status === StatusEvent::Persiapan && $tujuan === StatusEvent::Berlangsung && ! $event->peserta()->exists()) {
            throw ValidationException::withMessages(['status' => 'Daftarkan peserta sebelum event dimulai.']);
        }

        if ($event->status === StatusEvent::Persiapan && $tujuan === StatusEvent::Berlangsung) {
            $this->pastikanSiapBerlangsung($event);
        }

        if ($event->status === StatusEvent::Koreksi && $tujuan === StatusEvent::Selesai) {
            $this->pastikanNilaiTerkunci($event);
        }

        [$before, $after] = $this->ubahModel($event, ['status' => $tujuan]);

        return ActionResult::ok(data: ['id' => $event->id, 'status' => $tujuan->value], subject: $event, before: $before, after: $after, message: "Event kini pada tahap {$tujuan->getLabel()}.");
    }

    /**
     * Tahap 12C-2: event tulis butuh jadwal tanpa bentrok merah; event lisan butuh rotasi dan ketua penguji.
     * Event CBT, dan event campuran yang belum memakai tulis/lisan, tetap seperti 12C-1.
     */
    private function pastikanSiapBerlangsung(UjianEvent $event): void
    {
        $adaTulis = $event->jadwalTulis()->exists();

        if ($event->moda_utama === ModaUjian::Tulis && ! $adaTulis) {
            throw ValidationException::withMessages(['status' => 'Susun jadwal ujian tulis sebelum event dimulai.']);
        }

        if ($adaTulis) {
            $merah = array_filter(RadarUjian::untuk($event), fn (array $t): bool => $t['tingkat'] === 'merah');

            if ($merah !== []) {
                throw ValidationException::withMessages(['status' => 'Selesaikan dulu '.count($merah).' bentrok merah di Radar. Contoh: '.reset($merah)['pesan']]);
            }
        }

        $pos = UjianLisanPos::query()->where('ujian_event_id', $event->id)->pluck('id');

        if ($event->moda_utama === ModaUjian::Lisan && $pos->isEmpty()) {
            throw ValidationException::withMessages(['status' => 'Atur pos ujian lisan sebelum event dimulai.']);
        }

        if ($pos->isNotEmpty()) {
            $majelis = UjianLisanMajelis::query()->whereIn('ujian_lisan_pos_id', $pos)->distinct()->get(['ujian_lisan_pos_id', 'tanggal']);

            if ($majelis->isEmpty()) {
                throw ValidationException::withMessages(['status' => 'Susun rotasi ujian lisan sebelum event dimulai.']);
            }

            foreach ($majelis as $m) {
                if (! UjianLisanPenguji::query()->where('ujian_lisan_pos_id', $m->ujian_lisan_pos_id)->whereDate('tanggal', $m->tanggal)->where('peran', PeranPenguji::Ketua->value)->exists()) {
                    throw ValidationException::withMessages(['status' => 'Setiap pos lisan butuh ketua penguji pada setiap harinya. Belum ada untuk pos '
                        .UjianLisanPos::query()->whereKey($m->ujian_lisan_pos_id)->value('kode').' tanggal '.$m->tanggal->translatedFormat('d M').'.']);
                }
            }
        }
    }

    private function pastikanNilaiTerkunci(UjianEvent $event): void
    {
        if ($event->jadwalTulis()->whereNull('nilai_dikunci_pada')->exists()) {
            throw ValidationException::withMessages(['status' => 'Masih ada nilai ujian tulis yang belum dikunci.']);
        }

        if (UjianLisanMajelis::query()->where('ujian_event_id', $event->id)->whereNull('final_pada')->exists()) {
            throw ValidationException::withMessages(['status' => 'Masih ada majelis ujian lisan yang belum difinalkan ketua.']);
        }
    }
}
