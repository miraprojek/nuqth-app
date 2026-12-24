<?php

namespace App\Mcp\Tools\Santri;

use App\Actions\Santri\BuatSantri;
use App\Agent\Risk;
use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;

/** SPEC §13.6 menulis R1 berstatus draf, tetapi santri tidak punya status draf: antrean R2 menjadi pengganti aktivasi manusia (D-236). */
final class SantriDrafTambah extends AgentTool
{
    private const KOLOM = ['unit_id', 'nis', 'nisn', 'nama', 'nama_panggilan', 'jk', 'tempat_lahir', 'tanggal_lahir', 'alamat', 'asal_sekolah', 'tanggal_masuk', 'kelas_id'];

    protected string $name = 'santri_draf_tambah';

    protected string $scope = 'santri:write';

    protected Risk $risk = Risk::R2;

    protected string $description = 'AJUKAN santri baru. Selalu R2 → Antrean Persetujuan; santri baru tercatat setelah disetujui manusia. NIK dan catatan kesehatan tidak diterima di sini, lengkapi di panel.';

    protected function parameter(JsonSchema $schema): array
    {
        return [
            'unit_id' => $schema->integer()->required(),
            'nis' => $schema->string()->max(30)->required(),
            'nama' => $schema->string()->max(150)->required(),
            'jk' => $schema->string()->enum(['L', 'P'])->required(),
            'nisn' => $schema->string()->description('10 angka.'),
            'nama_panggilan' => $schema->string()->max(50),
            'tempat_lahir' => $schema->string()->max(100),
            'tanggal_lahir' => $schema->string()->format('date'),
            'alamat' => $schema->string()->max(500),
            'asal_sekolah' => $schema->string()->max(150),
            'tanggal_masuk' => $schema->string()->format('date'),
            'kelas_id' => $schema->integer(),
        ];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        $konteks->ringkasan = "Tambah santri {$request->get('nama')} (NIS {$request->get('nis')})";

        return $this->jalankan($request, BuatSantri::class, $this->ambil($request, self::KOLOM), Risk::R2);
    }
}
