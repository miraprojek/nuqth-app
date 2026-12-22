<?php

namespace App\Actions\Ijazah\Concerns;

use App\Actions\Concerns\CakupanUnit;
use App\Agent\Actor;
use App\Enums\StatusPengajuanIjazah;
use App\Models\IjazahClearance;
use App\Models\IjazahPengajuan;
use App\Queries\Ijazah\PeriksaClearance;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Langkah bersama Action pengajuan ijazah: ambil & kunci pengajuan, hitung ulang clearance, pisahkan pengaju dari pemutus. */
trait MemeriksaPengajuan
{
    use CakupanUnit;

    /** @return list<mixed> */
    protected static function aturanPengajuan(): array
    {
        return ['required', 'integer', Rule::exists('ijazah_pengajuan', 'id')->whereNull('deleted_at')];
    }

    /** @param array<string, mixed> $input */
    protected function bolehPengajuan(Actor $actor, array $input): bool
    {
        return $this->bolehUnitTarget($actor, IjazahPengajuan::class, self::id($input, 'pengajuan_id'));
    }

    protected function pengajuanBerjalan(int $id): IjazahPengajuan
    {
        $p = IjazahPengajuan::query()->withoutGlobalScopes()->with(['santri.wali', 'unit'])->lockForUpdate()->findOrFail($id);

        if (! $p->status->berjalan()) {
            throw ValidationException::withMessages(['pengajuan_id' => "Pengajuan ini sudah {$p->status->getLabel()}; tidak bisa diproses lagi."]);
        }

        return $p;
    }

    /**
     * Hitung ulang semua syarat dari sumbernya dan simpan hasil terakhirnya. Dispensasi yang sudah ada tidak diubah.
     *
     * @return Collection<int, IjazahClearance>
     */
    protected function segarkan(IjazahPengajuan $p): Collection
    {
        $hasil = app(PeriksaClearance::class)->untuk($p->santri, $p->unit, $p->data_arab);

        foreach ($hasil as $kode => $h) {
            IjazahClearance::query()->updateOrCreate(['ijazah_pengajuan_id' => $p->id, 'syarat' => $kode], $h);
        }

        // Syarat yang dimatikan lembaga setelah pengajuan dibuat tidak lagi dihitung.
        return $p->clearance()->whereIn('syarat', array_keys($hasil))->get();
    }

    /** @param Collection<int, IjazahClearance> $clearance */
    protected static function tolakBilaTertahan(Collection $clearance): void
    {
        $tertahan = $clearance->reject(fn (IjazahClearance $c): bool => $c->lolos());

        if ($tertahan->isNotEmpty()) {
            throw ValidationException::withMessages(['pengajuan_id' => 'Syarat belum terpenuhi: '
                .$tertahan->map(fn (IjazahClearance $c): string => $c->syarat->getLabel().' ('.implode(' ', array_slice($c->rincian ?? [], 0, 3)).')')->implode('; ').'.']);
        }
    }

    protected static function bukanPengaju(Actor $actor, IjazahPengajuan $p, string $tindakan): void
    {
        if ($actor->userId !== null && $actor->userId === $p->diajukan_oleh) {
            throw ValidationException::withMessages(['pengajuan_id' => "Pengaju tidak boleh {$tindakan} pengajuannya sendiri."]);
        }
    }

    /** Keuangan dan akademik sama-sama selesai → Terverifikasi. */
    protected static function majukanStatus(IjazahPengajuan $p): void
    {
        $p->status = $p->keuangan_pada !== null && $p->akademik_pada !== null ? StatusPengajuanIjazah::Terverifikasi : StatusPengajuanIjazah::Diajukan;
    }
}
