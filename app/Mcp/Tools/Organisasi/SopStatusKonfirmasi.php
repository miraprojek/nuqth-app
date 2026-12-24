<?php

namespace App\Mcp\Tools\Organisasi;

use App\Enums\StatusSop;
use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use App\Models\Sop;
use App\Queries\Organisasi\SopPegawai;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Laravel\Mcp\Request;

final class SopStatusKonfirmasi extends AgentTool
{
    protected string $name = 'sop_status_konfirmasi';

    protected string $scope = 'organisasi:read';

    /** @var list<string> */
    protected array $izin = ['organisasi.pantau'];

    protected string $description = 'Konfirmasi baca SOP yang berlaku: jumlah sasaran, sudah, dan belum. Dengan sop_id: ditambah nama pegawai yang belum mengonfirmasi.';

    protected function parameter(JsonSchema $schema): array
    {
        return ['sop_id' => $schema->integer(), 'limit' => $schema->integer()->min(1)->max(25)];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        $satu = $request->get('sop_id');
        $sop = Sop::query()->where('status', StatusSop::Berlaku->value)->when($satu !== null, fn ($q) => $q->whereKey((int) $satu))->orderBy('kode')->limit($this->batas($request))->get();

        if ($satu !== null && $sop->isEmpty()) {
            throw (new ModelNotFoundException)->setModel(Sop::class);
        }

        return HasilTool::ok($sop->map(function (Sop $s) use ($satu): array {
            $rekap = SopPegawai::rekap($s);
            $belum = $rekap->whereNull('dikonfirmasi');

            return ['id' => $s->id, 'kode' => $s->kode, 'judul' => $s->judul, 'versi' => $s->versi_berlaku, 'sasaran' => $rekap->count(), 'sudah' => $rekap->count() - $belum->count(), 'belum' => $belum->count()]
                + ($satu === null ? [] : ['belum_konfirmasi' => $belum->take(50)->pluck('nama')->values()->all()]);
        })->all());
    }
}
