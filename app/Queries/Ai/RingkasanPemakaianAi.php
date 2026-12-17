<?php

namespace App\Queries\Ai;

use App\Integrations\Ai\KuotaAi;
use App\Integrations\Ai\PabrikPenyedia;
use App\Integrations\Ai\PemutusSirkuit;
use App\Models\AgentAksi;
use App\Models\AgentLogSesi;
use App\Models\AiPemakaian;
use Illuminate\Support\Facades\DB;

/**
 * Angka halaman Pemakaian & Pengaturan AI (Fase 12, D-128): panggilan agent & AI, token, biaya rupiah bulan ini,
 * sisa anggaran, rincian per fitur & per penyedia, status pemutus sirkuit. Kunci API tidak pernah dibaca — hanya "terpasang".
 */
final class RingkasanPemakaianAi
{
    public function __construct(private readonly KuotaAi $kuota, private readonly PemutusSirkuit $sirkuit) {}

    /**
     * @return array{
     *     agent_hari_ini: int, agent_menunggu: int, ai_hari_ini: int, token_bulan_ini: int, biaya_bulan_ini: int,
     *     anggaran: int, sisa_anggaran: int|null,
     *     per_fitur: list<array{fitur: string, panggilan: int, token: int, biaya: int, gagal: int}>,
     *     per_penyedia: list<array{kode: string, label: string, terpasang: bool, istirahat_sampai: int|null, panggilan: int, biaya: int}>,
     *     harian: list<array{tanggal: string, panggilan: int}>
     * }
     */
    public function hitung(): array
    {
        $awalBulan = now()->startOfMonth();
        $bulan = AiPemakaian::query()->where('created_at', '>=', $awalBulan);
        $anggaran = (int) pengaturan('ai.anggaran_bulanan', 0);
        $biaya = $this->kuota->biayaBulanIni();

        $perFitur = (clone $bulan)->select('fitur')
            ->selectRaw('COUNT(*) as panggilan, COALESCE(SUM(token_masuk + token_keluar), 0) as token, COALESCE(SUM(biaya), 0) as biaya')
            ->selectRaw("SUM(CASE WHEN status NOT IN ('ok', 'cadangan_lokal') THEN 1 ELSE 0 END) as gagal")
            ->groupBy('fitur')->orderByDesc('panggilan')->toBase()->get()
            ->map(fn ($r): array => ['fitur' => (string) $r->fitur, 'panggilan' => (int) $r->panggilan, 'token' => (int) $r->token, 'biaya' => (int) $r->biaya, 'gagal' => (int) $r->gagal])
            ->values()->all();

        $perPenyediaDb = (clone $bulan)->whereNotNull('penyedia')->select('penyedia')
            ->selectRaw('COUNT(*) as panggilan, COALESCE(SUM(biaya), 0) as biaya')->groupBy('penyedia')->get()->keyBy('penyedia');

        $perPenyedia = [];
        foreach ((array) config('nuqth_ai.penyedia', []) as $kode => $p) {
            $baris = $perPenyediaDb->get($kode);
            $perPenyedia[] = [
                'kode' => (string) $kode,
                'label' => (string) ($p['label'] ?? $kode),
                'terpasang' => PabrikPenyedia::terpasang((string) $kode),
                'istirahat_sampai' => $this->sirkuit->terbuka((string) $kode) ? $this->sirkuit->sampai((string) $kode) : null,
                'panggilan' => (int) ($baris->panggilan ?? 0),
                'biaya' => (int) ($baris->biaya ?? 0),
            ];
        }

        $harian = AgentLogSesi::query()->where('created_at', '>=', today()->subDays(13))
            ->selectRaw('DATE(created_at) as tanggal, COUNT(*) as panggilan')->groupBy(DB::raw('DATE(created_at)'))->pluck('panggilan', 'tanggal');

        return [
            'agent_hari_ini' => AgentLogSesi::query()->where('created_at', '>=', today())->count(),
            'agent_menunggu' => AgentAksi::query()->menunggu()->count(),
            'ai_hari_ini' => AiPemakaian::query()->where('created_at', '>=', today())->count(),
            'token_bulan_ini' => (int) (clone $bulan)->sum(DB::raw('token_masuk + token_keluar')),
            'biaya_bulan_ini' => $biaya,
            'anggaran' => $anggaran,
            'sisa_anggaran' => $anggaran > 0 ? max(0, $anggaran - $biaya) : null,
            'per_fitur' => $perFitur,
            'per_penyedia' => $perPenyedia,
            'harian' => collect(range(13, 0))->map(fn (int $i): array => [
                'tanggal' => today()->subDays($i)->toDateString(),
                'panggilan' => (int) ($harian[today()->subDays($i)->toDateString()] ?? 0),
            ])->all(),
        ];
    }
}
