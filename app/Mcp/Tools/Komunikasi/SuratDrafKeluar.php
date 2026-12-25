<?php

namespace App\Mcp\Tools\Komunikasi;

use App\Actions\Surat\BuatSuratKeluar;
use App\Agent\Risk;
use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;

final class SuratDrafKeluar extends AgentTool
{
    protected string $name = 'surat_draf_keluar';

    protected string $scope = 'surat:draft';

    protected Risk $risk = Risk::R1;

    protected string $description = 'Buat DRAF surat keluar umum, dari templat atau isi bebas. Nomor surat diberikan saat diterbitkan manusia. Surat tugas dan surat keterangan resmi: surat_resmi_draf.';

    protected function parameter(JsonSchema $schema): array
    {
        return [
            'tujuan' => $schema->string()->max(191)->required(),
            'tanggal' => $schema->string()->format('date')->description('Bawaan: hari ini.'),
            'unit_id' => $schema->integer()->description('Wajib bila token dibatasi unit; kosong = Pondok.'),
            'surat_template_id' => $schema->integer(),
            'santri_id' => $schema->integer(),
            'kode' => $schema->string()->max(20)->description('Kode klasifikasi, wajib tanpa templat.'),
            'perihal' => $schema->string()->max(255)->description('Wajib tanpa templat.'),
            'isi' => $schema->string()->max(20000)->description('Wajib tanpa templat.'),
        ];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        return $this->diUnit($request) ?? $this->jalankan($request, BuatSuratKeluar::class,
            ['tanggal' => today()->toDateString(), ...$this->ambil($request, ['tujuan', 'tanggal', 'unit_id', 'surat_template_id', 'santri_id', 'kode', 'perihal', 'isi'])]);
    }
}
