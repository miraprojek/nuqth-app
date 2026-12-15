<?php

namespace App\Actions\Sistem;

use App\Accounting\Rupiah;
use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusTagihan;
use App\Models\Tagihan;
use App\Support\Notifikasi\Notifikasi;
use App\Support\Notifikasi\Penerima;
use Illuminate\Support\Carbon;

/**
 * Pengingat tagihan harian (SPEC §10): H-3, hari jatuh tempo, dan H+7 untuk tagihan yang masih bersisa.
 * Idempoten per tagihan & tahap (kunci outbox). R1, dijalankan sistem pukul 08.00. Input: tanggal? (uji)
 */
final class KirimPengingatTagihan extends Action
{
    public const TAHAP = ['H-3' => 3, 'jatuh tempo hari ini' => 0, 'H+7' => -7];

    public function __construct(private readonly Notifikasi $notifikasi) {}

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Kirim pengingat tagihan';
    }

    public function permission(): string
    {
        return 'notifikasi.kelola';
    }

    public function rules(array $input): array
    {
        return ['tanggal' => ['nullable', 'date_format:Y-m-d']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $hari = Carbon::parse($input['tanggal'] ?? today()->toDateString());
        $antre = 0;

        foreach (self::TAHAP as $label => $selisih) {
            Tagihan::query()->withoutGlobalScopes()->with(['santri', 'jenis'])
                ->whereIn('status', [StatusTagihan::Belum->value, StatusTagihan::Sebagian->value])
                ->whereDate('jatuh_tempo', $hari->copy()->addDays($selisih)->toDateString())
                ->chunkById(200, function ($tagihan) use ($label, &$antre): void {
                    foreach ($tagihan as $t) {
                        if ($t->sisa() <= 0) {
                            continue;
                        }

                        foreach (Penerima::waliSantri($t->santri) as $p) {
                            $antre += $this->notifikasi->kirim('tagihan_pengingat', [$p], [
                                'nama_wali' => $p->nama, 'nama_tagihan' => $t->judul(), 'nama_santri' => $t->santri->nama,
                                'sisa' => Rupiah::format($t->sisa()), 'jatuh_tempo' => $t->jatuh_tempo->format('d/m/Y'), 'keterangan' => $label,
                            ], ['kunci' => "tagihan:{$t->id}:{$label}", 'sumber' => $t]);
                        }
                    }
                });
        }

        return $antre === 0
            ? ActionResult::ok(data: ['antre' => 0], before: [], after: [], message: 'Tidak ada pengingat tagihan hari ini.')
            : ActionResult::ok(data: ['antre' => $antre], before: [], after: ['pengingat' => $antre, 'tanggal' => $hari->toDateString()], message: "{$antre} pengingat tagihan diantrekan.");
    }
}
