<?php

namespace App\Actions\Sarpras\Bel;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\BelJadwal;
use App\Models\BelLog;
use App\Models\BelProfil;
use App\Queries\KalenderAkademik;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Catat bel terjadwal yang jatuh tempo (dipanggil tiap menit oleh `bel:proses` dan oleh polling Layar Bel).
 * Idempoten per (jadwal, tanggal) lewat unique key; jadwal yang terlewat > 2 menit tidak dibunyikan susulan;
 * hari libur kalender akademik dilewati. Profil aktif yang masa berlakunya lewat diabaikan. R1 (sistem).
 * Input: waktu? (Y-m-d H:i:s, untuk uji)
 */
final class ProsesBelTerjadwal extends Action
{
    public function __construct(private readonly KalenderAkademik $kalender) {}

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Proses bel terjadwal';
    }

    public function feature(): string
    {
        return 'bel_digital';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return $actor->isSystem() || $actor->isPerangkat() || $actor->can('bel.kelola');
    }

    public function rules(array $input): array
    {
        return ['waktu' => ['nullable', 'date_format:Y-m-d H:i:s']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $saat = Carbon::parse($input['waktu'] ?? now()->format('Y-m-d H:i:s'));
        $hari = (int) $saat->isoWeekday();
        $dari = $saat->copy()->subMinutes(2)->format('H:i:s');
        $sampai = $saat->format('H:i:s');
        $dibunyikan = [];

        $profil = BelProfil::query()->where('aktif', true)
            ->where(fn ($q) => $q->whereNull('berlaku_mulai')->orWhereDate('berlaku_mulai', '<=', $saat))
            ->where(fn ($q) => $q->whereNull('berlaku_selesai')->orWhereDate('berlaku_selesai', '>=', $saat))->get();

        foreach ($profil as $p) {
            if ($this->kalender->isLibur($saat, $p->unit_id)) {
                continue;
            }

            $jadwal = BelJadwal::query()->with('suara')->where('bel_profil_id', $p->id)->where('hari', $hari)->where('aktif', true)
                ->where('jam', '>', $dari)->where('jam', '<=', $sampai)->orderBy('jam')->get();

            foreach ($jadwal as $j) {
                $baru = DB::table('bel_log')->insertOrIgnore([
                    'unit_id' => $p->unit_id, 'bel_jadwal_id' => $j->id, 'tanggal' => $saat->toDateString(),
                    'dibunyikan_pada' => $saat->copy()->setTimeFromTimeString((string) $j->jam), 'label' => $j->label, 'jenis' => 'jadwal',
                    'audio_url' => $j->teks_tts ? null : BunyikanBel::audioUrl($j->suara),
                    'teks_tts' => $j->teks_tts ?: ($j->suara?->jenis === 'tts' ? $j->suara->teks_tts : null),
                    'created_at' => now(), 'updated_at' => now(),
                ]);

                if ($baru > 0) {
                    $dibunyikan[] = $j->label;
                }
            }
        }

        return $dibunyikan === []
            ? ActionResult::ok(data: ['dibunyikan' => []], before: [], after: [], message: 'Tidak ada bel jatuh tempo.')
            : ActionResult::ok(data: ['dibunyikan' => $dibunyikan], subject: BelLog::query()->latest('id')->first(), before: [], after: ['dibunyikan' => $dibunyikan],
                message: 'Bel: '.implode(', ', $dibunyikan).'.');
    }
}
