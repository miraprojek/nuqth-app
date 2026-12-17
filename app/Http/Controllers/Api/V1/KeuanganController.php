<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Keuangan\CatatBuktiTransfer;
use App\Actions\Keuangan\TerbitkanTagihanMassal;
use App\Agent\ActionResult;
use App\Agent\ActionRunner;
use App\Agent\ResultStatus;
use App\Api\Format;
use App\Api\Masalah;
use App\Models\BuktiTransfer;
use App\Models\Pembayaran;
use App\Models\Tagihan;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Keuangan: tagihan, pembayaran, bukti transfer, pratinjau tagihan massal. Uang = rupiah bulat. */
final class KeuanganController extends ApiController
{
    public function tagihan(Request $request): JsonResponse
    {
        $this->wajibIzin($request, 'tagihan.view');
        $q = Tagihan::query()->with(['santri', 'jenis'])
            ->when($this->filterId($request, 'santri_id'), fn (Builder $q, int $id) => $q->where('santri_id', $id))
            ->when($this->filterTeks($request, 'status'), fn (Builder $q, string $s) => $q->where('status', $s))
            ->when($this->filterTeks($request, 'periode'), fn (Builder $q, string $p) => $q->where('periode', $p))
            ->when($this->filterTanggal($request, 'jatuh_tempo_sebelum'), fn (Builder $q, $t) => $q->whereDate('jatuh_tempo', '<=', $t))
            ->orderBy('id');

        return $this->koleksi($request, $q, fn (Tagihan $t): array => Format::tagihan($t));
    }

    public function pembayaran(Request $request): JsonResponse
    {
        $this->wajibIzin($request, 'pembayaran.view');
        $q = Pembayaran::query()->with('santri')
            ->when($this->filterId($request, 'santri_id'), fn (Builder $q, int $id) => $q->where('santri_id', $id))
            ->when($this->filterTanggal($request, 'mulai'), fn (Builder $q, $t) => $q->whereDate('tanggal', '>=', $t))
            ->when($this->filterTanggal($request, 'selesai'), fn (Builder $q, $t) => $q->whereDate('tanggal', '<=', $t))
            ->orderBy('id');

        return $this->koleksi($request, $q, fn (Pembayaran $p): array => Format::pembayaran($p));
    }

    public function buktiTransfer(Request $request): JsonResponse
    {
        $this->wajibIzin($request, 'pembayaran.view');
        $q = BuktiTransfer::query()->with('santri')
            ->when($this->filterTeks($request, 'status'), fn (Builder $q, string $s) => $q->where('status', $s))
            ->when($this->filterId($request, 'santri_id'), fn (Builder $q, int $id) => $q->where('santri_id', $id))
            ->orderBy('id');

        return $this->koleksi($request, $q, fn (BuktiTransfer $b): array => Format::buktiTransfer($b));
    }

    public function ajukanBuktiTransfer(Request $request): JsonResponse
    {
        // Lewat API selalu sumber `petugas` dan tanpa berkas: unggahan bukti hanya lewat panel/portal.
        $input = ['sumber' => 'petugas'] + $request->except(['berkas_path', 'sumber']);

        return $this->jalankan($request, app(CatatBuktiTransfer::class), $input,
            fn (ActionResult $h): array => Format::buktiTransfer(BuktiTransfer::query()->withoutGlobalScopes()->with('santri')->findOrFail((int) $h->data['id'])));
    }

    /** Selalu dry run (SPEC §13.5: menerbitkan tagihan = R2, hanya manusia di panel). */
    public function pratinjauTagihan(Request $request, ActionRunner $runner): JsonResponse
    {
        $hasil = $runner->run(app(TerbitkanTagihanMassal::class), $this->actor($request), $request->all(), dryRun: true);

        if ($hasil->status !== ResultStatus::Ok) {
            return Masalah::respons('ditolak', $hasil->message);
        }

        /** @var array{jumlah?: int, total?: int, dilewati?: int} $data */
        $data = is_array($hasil->data) ? $hasil->data : [];

        return $this->json(['data' => ['jumlah_tagihan' => (int) ($data['jumlah'] ?? 0), 'total' => (int) ($data['total'] ?? 0), 'dilewati' => (int) ($data['dilewati'] ?? 0)],
            'pesan' => $hasil->message, 'dry_run' => true]);
    }
}
