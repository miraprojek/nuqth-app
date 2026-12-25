<?php

namespace App\Mcp\Tools\Keuangan;

use App\Accounting\Rupiah;
use App\Actions\Keuangan\VerifikasiBuktiTransfer;
use App\Agent\Risk;
use App\Api\Format;
use App\Enums\StatusBuktiTransfer;
use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use App\Models\BuktiTransfer;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;

/** Tidak ada penanda "usulan cocok" di `bukti_transfer`, jadi hasil pencocokan yang tunggal langsung diajukan ke antrean R2 (D-236). */
final class BuktiTransferUsulCocok extends AgentTool
{
    /** Selisih hari yang masih dianggap sama antara mutasi bank dan tanggal di bukti. */
    private const HARI = 3;

    protected string $name = 'bukti_transfer_usul_cocok';

    protected string $scope = 'pembayaran:verify';

    protected Risk $risk = Risk::R2;

    /** @var list<string> */
    protected array $izin = ['pembayaran.verifikasi'];

    protected string $description = 'Cocokkan satu mutasi bank dengan bukti transfer yang menunggu (nominal sama, tanggal ±3 hari, kode unik santri). Tepat satu yang cocok → AJUKAN verifikasinya (R2). Tidak ada atau lebih dari satu → hanya menampilkan calon.';

    protected function parameter(JsonSchema $schema): array
    {
        return [
            'tanggal' => $schema->string()->format('date')->required(),
            'jumlah' => $schema->integer()->min(1)->description('Rupiah bulat persis seperti di mutasi, termasuk kode unik.')->required(),
        ];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        $request->validate(['tanggal' => ['required', 'date_format:Y-m-d'], 'jumlah' => ['required', 'integer', 'min:1']]);
        $tanggal = CarbonImmutable::parse((string) $request->get('tanggal'));
        $calon = BuktiTransfer::query()->with('santri')->where('status', StatusBuktiTransfer::Menunggu->value)->where('jumlah_transfer', (int) $request->get('jumlah'))
            ->whereBetween('tanggal_transfer', [$tanggal->subDays(self::HARI)->toDateString(), $tanggal->addDays(self::HARI)->toDateString()])->oldest('id')->limit(25)->get();
        $berkode = $calon->filter(fn (BuktiTransfer $b): bool => VerifikasiBuktiTransfer::kodeUnikDari($b->jumlah_transfer, (int) $b->santri->kode_unik_bayar) > 0);
        $cocok = $berkode->count() === 1 ? $berkode->first() : ($calon->count() === 1 ? $calon->first() : null);

        if ($cocok === null) {
            return HasilTool::ok(['diajukan' => false, 'calon' => $calon->map(fn (BuktiTransfer $b): array => ['bukti_transfer_id' => $b->id, 'santri' => Format::rujukan($b->santri), 'tanggal_transfer' => $b->tanggal_transfer->toDateString()])->values()->all()],
                nextSteps: $calon->isEmpty() ? ['Tidak ada bukti menunggu yang cocok; minta wali mengunggah bukti transfer.'] : ['Minta petugas memilih, lalu ajukan dengan bukti_transfer_verifikasi.']);
        }

        $konteks->ringkasan = 'Mutasi bank '.$tanggal->toDateString().' cocok dengan bukti transfer '.Rupiah::format($cocok->jumlah_transfer)." untuk {$cocok->santri->nama}";

        return $this->jalankan($request, VerifikasiBuktiTransfer::class, ['id' => $cocok->id], Risk::R2);
    }
}
