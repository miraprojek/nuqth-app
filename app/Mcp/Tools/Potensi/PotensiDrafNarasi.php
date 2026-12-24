<?php

namespace App\Mcp\Tools\Potensi;

use App\Actions\Potensi\Profil\SusunProfilPotensi;
use App\Agent\Risk;
use App\Enums\StatusProfilPotensi;
use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use App\Mcp\Tools\Santri\SantriTerjangkau;
use App\Models\PotensiProfil;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;

/** Menolak profil yang sudah disetujui, karena menyusun ulang mencabut QR-nya. Adanya data IQ atau penalaran tidak disebut dalam hasil. */
final class PotensiDrafNarasi extends AgentTool
{
    protected string $name = 'potensi_draf_narasi';

    protected string $scope = 'potensi:draft';

    protected Risk $risk = Risk::R1;

    protected string $description = 'SENSITIF (diaudit). Susun narasi profil potensi satu santri dari hasil asesmennya; hasilnya selalu DRAF dan disetujui BK di panel. Profil yang sudah disetujui tidak bisa disusun ulang lewat agent.';

    protected function parameter(JsonSchema $schema): array
    {
        return ['santri_id' => $schema->integer()->required(), 'tahun_ajaran_id' => $schema->integer()->required(), 'semester' => $schema->integer()->min(1)->max(2)->required()];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        $s = SantriTerjangkau::temukan($konteks, (int) $request->get('santri_id'));
        $kunci = ['santri_id' => $s->id, 'tahun_ajaran_id' => (int) $request->get('tahun_ajaran_id'), 'semester' => (int) $request->get('semester')];

        if (PotensiProfil::query()->where($kunci)->where('status', StatusProfilPotensi::DisetujuiBk->value)->exists()) {
            return HasilTool::ditolak('risiko', 'Profil ini sudah disetujui BK. Penyusunan ulang hanya lewat panel.');
        }

        $h = $this->jalankan($request, SusunProfilPotensi::class, $kunci);

        if (! $h->berhasil()) {
            return $h;
        }

        return new HasilTool($h->status, ['profil_id' => $h->data['profil_id'], 'sumber' => array_values(array_diff($h->data['sumber'], ['IQ', 'PENALARAN']))], nextSteps: $h->nextSteps ?: ['Minta BK memeriksa dan menyetujui profil di panel.'],
            pesan: "Draf profil {$s->nama} tersusun.", dryRun: $h->dryRun, auditLogId: $h->auditLogId);
    }
}
