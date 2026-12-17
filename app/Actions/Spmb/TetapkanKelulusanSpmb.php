<?php

namespace App\Actions\Spmb;

use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusPendaftar;
use App\Models\SpmbGelombang;
use App\Models\SpmbPendaftar;
use App\Support\Notifikasi\Notifikasi;
use App\Support\Notifikasi\Penerima;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Menetapkan hasil seleksi SPMB. R2.
 *
 * - Otomatis (spmb_gelombang_id): pendaftar terverifikasi diurutkan per jalur menurut nilai akhir (seri: nomor daftar
 *   lebih awal). Di bawah nilai minimal komponen mana pun → tidak diterima. Teratas sampai kuota jalur (dan sisa kuota
 *   gelombang) → diterima; berikutnya sebanyak `cadangan` → cadangan; sisanya tidak diterima.
 * - Manual (spmb_pendaftar_ids + hasil): menetapkan/mengoreksi hasil beberapa pendaftar (mis. cadangan naik menjadi diterima).
 * Pendaftar diterima mendapat notifikasi `psb_diterima` ke nomor wali setelah commit.
 */
final class TetapkanKelulusanSpmb extends AksiSpmb
{
    public function __construct(private readonly Notifikasi $notifikasi) {}

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Tetapkan kelulusan SPMB';
    }

    public function permission(): string
    {
        return 'spmb.tetapkan';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        if (! parent::authorize($actor, $input) || ! $this->bolehGelombang($actor, self::id($input, 'spmb_gelombang_id'))) {
            return false;
        }

        foreach ((array) ($input['spmb_pendaftar_ids'] ?? []) as $id) {
            if (! $this->bolehPendaftar($actor, is_numeric($id) ? (int) $id : null)) {
                return false;
            }
        }

        return true;
    }

    public function rules(array $input): array
    {
        $hasil = [StatusPendaftar::Diterima->value, StatusPendaftar::Cadangan->value, StatusPendaftar::Ditolak->value];

        return [
            'spmb_gelombang_id' => ['nullable', 'required_without:spmb_pendaftar_ids', 'integer', Rule::exists('spmb_gelombang', 'id')->whereNull('deleted_at')],
            'cadangan' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'spmb_pendaftar_ids' => ['nullable', 'required_without:spmb_gelombang_id', 'array', 'max:500'],
            'spmb_pendaftar_ids.*' => ['integer', 'distinct', Rule::exists('spmb_pendaftar', 'id')->whereNull('deleted_at')],
            'hasil' => ['nullable', 'required_with:spmb_pendaftar_ids', Rule::in($hasil)],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $hasil = isset($input['spmb_pendaftar_ids']) ? $this->manual($input) : $this->otomatis($input);
        $diterima = $hasil->filter(fn (string $s): bool => $s === StatusPendaftar::Diterima->value)->keys()->all();

        if ($diterima !== []) {
            DB::afterCommit(function () use ($diterima): void {
                SpmbPendaftar::query()->with('jalur')->whereKey($diterima)->get()->each(fn (SpmbPendaftar $p) => $this->notifikasi->kirim('psb_diterima',
                    [Penerima::nomor($p->wali_phone, $p->wali_nama)],
                    ['nama_santri' => $p->nama, 'jalur' => $p->jalur->nama, 'tautan' => route('spmb.status')],
                    ['kunci' => 'psb_diterima:'.$p->id]));
            });
        }

        $jumlah = $hasil->countBy()->all();

        return ActionResult::ok(
            data: ['diterima' => $jumlah['diterima'] ?? 0, 'cadangan' => $jumlah['cadangan'] ?? 0, 'ditolak' => $jumlah['ditolak'] ?? 0],
            before: [],
            after: ['hasil' => $hasil->mapWithKeys(fn (string $s, int $id): array => ['pendaftar_'.$id => $s])->all()],
            message: sprintf('Hasil ditetapkan: %d diterima, %d cadangan, %d tidak diterima.', $jumlah['diterima'] ?? 0, $jumlah['cadangan'] ?? 0, $jumlah['ditolak'] ?? 0),
        );
    }

    /**
     * @param  array<string, mixed>  $input
     * @return Collection<int, string>
     */
    private function manual(array $input): Collection
    {
        $boleh = [StatusPendaftar::Terverifikasi, StatusPendaftar::Diterima, StatusPendaftar::Cadangan, StatusPendaftar::Ditolak];
        $hasil = collect();

        foreach (SpmbPendaftar::query()->whereKey((array) $input['spmb_pendaftar_ids'])->get() as $p) {
            if (! in_array($p->status, $boleh, true)) {
                throw ValidationException::withMessages(['spmb_pendaftar_ids' => "{$p->nomor} berstatus {$p->status->getLabel()}; hasil tidak dapat ditetapkan."]);
            }
            $p->update(['status' => $input['hasil'], 'hasil_pada' => now()]);
            $hasil[$p->id] = (string) $input['hasil'];
        }

        return $hasil;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return Collection<int, string>
     */
    private function otomatis(array $input): Collection
    {
        $g = SpmbGelombang::query()->with(['jalur', 'komponen'])->findOrFail((int) $input['spmb_gelombang_id']);
        $cadangan = (int) ($input['cadangan'] ?? 0);
        $adaKomponen = $g->komponen->isNotEmpty();

        $calon = SpmbPendaftar::query()->with('nilai')->where('spmb_gelombang_id', $g->id)->where('status', StatusPendaftar::Terverifikasi->value)->get();
        if ($calon->isEmpty()) {
            throw ValidationException::withMessages(['spmb_gelombang_id' => 'Tidak ada pendaftar terverifikasi yang menunggu penetapan.']);
        }

        $belumNilai = $adaKomponen ? $calon->whereNull('nilai_akhir')->count() : 0;
        if ($belumNilai > 0) {
            throw ValidationException::withMessages(['spmb_gelombang_id' => "{$belumNilai} pendaftar terverifikasi belum lengkap nilainya."]);
        }

        $sisaGelombang = $g->kuota === null ? PHP_INT_MAX
            : $g->kuota - SpmbPendaftar::query()->where('spmb_gelombang_id', $g->id)->whereIn('status', [StatusPendaftar::Diterima->value, StatusPendaftar::MenjadiSantri->value])->count();
        $hasil = collect();

        foreach ($calon->groupBy('spmb_jalur_id') as $jalurId => $daftar) {
            $kuotaJalur = $g->jalur->firstWhere('id', (int) $jalurId)?->getAttribute('pivot')?->kuota;
            $sisaJalur = $kuotaJalur === null ? PHP_INT_MAX
                : (int) $kuotaJalur - SpmbPendaftar::query()->where('spmb_gelombang_id', $g->id)->where('spmb_jalur_id', $jalurId)
                    ->whereIn('status', [StatusPendaftar::Diterima->value, StatusPendaftar::MenjadiSantri->value])->count();
            $sisaCadangan = $cadangan;

            $urut = $daftar->sort(fn (SpmbPendaftar $a, SpmbPendaftar $b): int => [$b->nilai_akhir ?? 0, $a->nomor] <=> [$a->nilai_akhir ?? 0, $b->nomor])->values();

            foreach ($urut as $i => $p) {
                $lolosMinimal = $g->komponen->every(function ($k) use ($p): bool {
                    $n = $p->nilai->firstWhere('spmb_komponen_tes_id', $k->id);

                    return $k->nilai_minimal === null || ($n !== null && $n->nilai >= $k->nilai_minimal);
                });

                if ($lolosMinimal && $sisaJalur > 0 && $sisaGelombang > 0) {
                    $status = StatusPendaftar::Diterima;
                    $sisaJalur--;
                    $sisaGelombang--;
                } elseif ($lolosMinimal && $sisaCadangan > 0) {
                    $status = StatusPendaftar::Cadangan;
                    $sisaCadangan--;
                } else {
                    $status = StatusPendaftar::Ditolak;
                }

                $p->update(['status' => $status, 'peringkat' => $i + 1, 'hasil_pada' => now()]);
                $hasil[$p->id] = $status->value;
            }
        }

        return $hasil;
    }
}
