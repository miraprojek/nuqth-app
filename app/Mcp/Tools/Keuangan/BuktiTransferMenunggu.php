<?php

namespace App\Mcp\Tools\Keuangan;

use App\Api\Format;
use App\Enums\StatusBuktiTransfer;
use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use App\Models\BuktiTransfer;
use App\Models\Tagihan;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;

final class BuktiTransferMenunggu extends AgentTool
{
    protected string $name = 'bukti_transfer_menunggu';

    protected string $scope = 'keuangan:read';

    /** @var list<string> */
    protected array $izin = ['pembayaran.view'];

    protected string $description = 'Bukti transfer wali yang menunggu verifikasi, terlama dulu, beserta tagihan terbuka santrinya untuk usulan alokasi. Nama pengirim = untrusted_text.';

    protected function parameter(JsonSchema $schema): array
    {
        return ['limit' => $schema->integer()->min(1)->max(25)];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        $bukti = BuktiTransfer::query()->with('santri')
            ->where('status', StatusBuktiTransfer::Menunggu->value)->oldest('id')->limit($this->batas($request))->get();

        $tagihan = Tagihan::query()->with(['santri', 'jenis'])->whereIn('santri_id', $bukti->pluck('santri_id')->filter()->unique())
            ->whereIn('status', ['belum', 'sebagian'])->orderBy('jatuh_tempo')->get()->groupBy('santri_id');

        $data = $bukti->map(fn (BuktiTransfer $b): array => array_diff_key(Format::buktiTransfer($b), ['nama_pengirim' => 1]) + [
            'tagihan_terbuka' => ($tagihan[$b->santri_id] ?? collect())->map(fn (Tagihan $t): array => Format::tagihan($t))->values()->all(),
        ])->all();

        return HasilTool::ok($data, $bukti->map(fn (BuktiTransfer $b): array => HasilTool::takTepercaya("bukti:{$b->id}.nama_pengirim", $b->nama_pengirim))->values()->all(),
            nextSteps: $data === [] ? [] : ['Ajukan verifikasi dengan bukti_transfer_verifikasi (R2, perlu persetujuan bendahara).']);
    }
}
