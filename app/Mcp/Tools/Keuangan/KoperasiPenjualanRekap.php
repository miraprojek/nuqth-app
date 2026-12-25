<?php

namespace App\Mcp\Tools\Keuangan;

use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use App\Queries\Koperasi\LaporanKoperasi;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Laravel\Mcp\Request;

final class KoperasiPenjualanRekap extends AgentTool
{
    private const TABEL = ['per_outlet' => 'Penjualan per outlet', 'terlaris' => 'Barang dan layanan terlaris'];

    protected string $name = 'koperasi_penjualan_rekap';

    protected string $scope = 'koperasi:read';

    protected ?string $fitur = 'koperasi';

    /** @var list<string> */
    protected array $izin = ['keuangan.laporan'];

    protected string $description = 'Rekap penjualan koperasi (rupiah bulat) per outlet dan barang terlaris. Bawaan: bulan berjalan; rentang maksimal satu tahun.';

    protected function parameter(JsonSchema $schema): array
    {
        return ['dari' => $schema->string()->format('date'), 'sampai' => $schema->string()->format('date'), 'unit_id' => $schema->integer()];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        $dari = (string) ($request->get('dari') ?? today()->startOfMonth()->toDateString());
        $sampai = (string) ($request->get('sampai') ?? today()->toDateString());
        Validator::make(compact('dari', 'sampai'), ['dari' => ['date_format:Y-m-d'], 'sampai' => ['date_format:Y-m-d', 'after_or_equal:dari', 'before_or_equal:'.CarbonImmutable::parse($dari)->addYear()->toDateString()]])->validate();
        $data = [];

        foreach (CakupanUnitKeuangan::unit($konteks, $request->get('unit_id')) as $unit) {
            $l = LaporanKoperasi::untuk($dari, $sampai, $unit);
            $isi = ['cakupan' => $l['cakupan']];

            foreach (self::TABEL as $kunci => $judul) {
                $t = collect($l['tabel'])->firstWhere('judul', $judul);
                $kolom = array_map(fn (array $k): string => Str::slug($k[0], '_'), $t['kolom'] ?? []);
                $isi[$kunci] = array_map(fn (array $b): array => array_combine($kolom, $b), $t['baris'] ?? []);
            }

            $data[] = $isi;
        }

        return HasilTool::ok(['dari' => $dari, 'sampai' => $sampai, 'rekap' => $data]);
    }
}
