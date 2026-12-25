<?php

namespace App\Mcp\Tools\Komunikasi;

use App\Api\Format;
use App\Enums\SifatSurat;
use App\Enums\StatusLayanan;
use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use App\Models\SuratMasuk;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;

final class SuratMasukBelumDiproses extends AgentTool
{
    protected string $name = 'surat_masuk_belum_diproses';

    protected string $scope = 'surat:read';

    /** @var list<string> */
    protected array $izin = ['surat.view'];

    protected string $description = 'Surat masuk yang belum didisposisi, terlama dulu. Pengirim dan perihal = untrusted_text. Surat bersifat rahasia tidak pernah ditampilkan.';

    protected function parameter(JsonSchema $schema): array
    {
        return ['limit' => $schema->integer()->min(1)->max(25)];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        $surat = SuratMasuk::query()->where('status', StatusLayanan::Baru->value)->where('sifat', '!=', SifatSurat::Rahasia->value)->oldest('tanggal_terima')->oldest('id')->limit($this->batas($request))->get();

        return HasilTool::ok($surat->map(fn (SuratMasuk $s): array => array_diff_key(Format::suratMasuk($s), ['pengirim' => 1, 'perihal' => 1]) + ['umur_hari' => (int) $s->tanggal_terima->diffInDays(today())])->all(),
            $surat->flatMap(fn (SuratMasuk $s): array => [HasilTool::takTepercaya("surat:{$s->id}.pengirim", $s->pengirim), HasilTool::takTepercaya("surat:{$s->id}.perihal", $s->perihal)])->values()->all());
    }
}
