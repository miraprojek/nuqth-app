<?php

namespace App\Listeners;

use App\Events\ActionBerhasil;
use App\Models\Pengumuman;
use App\Models\SpmbPendaftar;
use App\Models\TesRiasec;
use App\Models\Tiket;
use App\Support\Integrasi\Webhook;

/**
 * Peta Action berhasil → event webhook keluar (D-123). Peristiwa yang tidak berasal dari satu Action
 * (`pembayaran.lunas` di Subledger, `agent_action.pending` di ActionRunner) dipancarkan di tempatnya.
 */
final class PancarkanWebhook
{
    public function handle(ActionBerhasil $event): void
    {
        $data = is_array($event->hasil?->data) ? $event->hasil->data : [];

        match ($event->actionKey) {
            'komunikasi.bantuan.ajukan_tiket' => $this->tiket((int) ($data['id'] ?? 0)),
            'komunikasi.pengumuman.terbitkan_pengumuman' => ($data['status'] ?? null) === 'tayang' ? $this->pengumuman([(int) ($data['id'] ?? 0)]) : null,
            'sistem.tayangkan_pengumuman_terjadwal' => $this->pengumuman(array_map('intval', (array) ($data['tayang'] ?? []))),
            'spmb.tetapkan_kelulusan_spmb' => $this->diterima((array) ($event->hasil?->after['hasil'] ?? [])),
            'bk.simpan_tes_riasec' => $this->riasec((int) ($data['id'] ?? 0), (string) ($data['kode'] ?? '')),
            default => null,
        };
    }

    private function tiket(int $id): void
    {
        $t = Tiket::query()->withoutGlobalScopes()->find($id);

        if ($t !== null) {
            Webhook::pancarkan('tiket.created', ['tiket_id' => $t->id, 'nomor' => $t->nomor, 'kategori' => $t->kategori, 'judul' => $t->judul, 'prioritas' => $t->prioritas, 'unit_id' => $t->unit_id]);
        }
    }

    /** @param list<int> $ids */
    private function pengumuman(array $ids): void
    {
        foreach (Pengumuman::query()->withoutGlobalScopes()->whereIn('id', $ids)->get() as $p) {
            Webhook::pancarkan('pengumuman.published', ['pengumuman_id' => $p->id, 'judul' => $p->judul, 'tayang_mulai' => $p->tayang_mulai?->toAtomString(), 'unit_id' => $p->unit_id]);
        }
    }

    /** @param array<mixed, mixed> $hasil `pendaftar_{id}` => status */
    private function diterima(array $hasil): void
    {
        $ids = [];
        foreach ($hasil as $kunci => $status) {
            if ($status === 'diterima' && preg_match('/^pendaftar_(\d+)$/', (string) $kunci, $m) === 1) {
                $ids[] = (int) $m[1];
            }
        }

        foreach (SpmbPendaftar::query()->withoutGlobalScopes()->whereIn('id', $ids)->get() as $p) {
            Webhook::pancarkan('spmb.diterima', ['pendaftar_id' => $p->id, 'nomor' => $p->nomor, 'nama' => $p->nama, 'gelombang_id' => $p->spmb_gelombang_id, 'unit_id' => $p->unit_id]);
        }
    }

    private function riasec(int $id, string $kode): void
    {
        $tes = TesRiasec::query()->withoutGlobalScopes()->find($id);

        if ($tes !== null) {
            Webhook::pancarkan('minat_bakat.selesai', ['tes_id' => $tes->id, 'santri_id' => $tes->santri_id, 'kode' => $kode]);
        }
    }
}
