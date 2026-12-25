<?php

namespace App\Mcp\Tools\Komunikasi;

use App\Actions\Surat\SimpanSuratResmi;
use App\Agent\Risk;
use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;

final class SuratResmiDraf extends AgentTool
{
    protected string $name = 'surat_resmi_draf';

    protected string $scope = 'surat_resmi:draft';

    protected Risk $risk = Risk::R1;

    protected string $description = 'Buat DRAF surat resmi baru: Surat Tugas, Surat Keterangan, atau SK Pengurus. Hanya untuk unit dalam cakupan token. Pengajuan, pengesahan, dan penomoran hanya oleh manusia.';

    protected function parameter(JsonSchema $schema): array
    {
        return [
            'jenis_surat' => $schema->string()->enum(['tugas', 'keterangan', 'sk_pengurus'])->required(),
            'unit_id' => $schema->integer()->description('Unit penerbit (TMI, SMP, SMK). Wajib bila token dibatasi unit; kosong = Pondok.'),
            'tanggal' => $schema->string()->format('date')->description('Bawaan: hari ini.'),
            'perihal' => $schema->string()->max(255),
            'tujuan' => $schema->string()->max(191),
            'isi' => $schema->string()->max(10000),
            'surat_template_id' => $schema->integer(),
            'masa_khidmat_id' => $schema->integer()->description('Wajib untuk sk_pengurus.'),
            'pegawai_id' => $schema->integer()->description('Surat keterangan untuk pegawai.'),
            'santri_id' => $schema->integer()->description('Surat keterangan untuk santri.'),
            'rincian' => $schema->object([
                'pegawai_ids' => $schema->array()->items($schema->integer()), 'dasar' => $schema->string(), 'tempat' => $schema->string(),
                'mulai' => $schema->string()->format('date'), 'selesai' => $schema->string()->format('date'), 'keperluan' => $schema->string(),
            ])->description('tugas: pegawai_ids, dasar, tempat, mulai, selesai. keterangan: keperluan.'),
        ];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        return $this->diUnit($request) ?? $this->jalankan($request, SimpanSuratResmi::class, ['tanggal' => today()->toDateString(),
            ...$this->ambil($request, ['jenis_surat', 'unit_id', 'tanggal', 'perihal', 'tujuan', 'isi', 'surat_template_id', 'masa_khidmat_id', 'pegawai_id', 'santri_id', 'rincian'])]);
    }
}
