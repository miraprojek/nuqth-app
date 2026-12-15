<?php

namespace App\Actions\Keuangan;

use App\Accounting\JurnalPoster;
use App\Accounting\Pembatalan;
use App\Accounting\PersetujuanLanjutan;
use App\Accounting\PostingRules\JurnalUmum;
use App\Accounting\TutupBuku;
use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\JenisPersetujuan;
use App\Enums\StatusPersetujuan;
use App\Enums\StatusTransaksi;
use App\Models\JurnalDraf;
use App\Models\KasTransaksi;
use App\Models\PeriodeAkuntansi;
use App\Models\Persetujuan;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Putuskan pengajuan keuangan (SPEC §9 butir 2–4): transaksi besar, pembatalan (void), tutup buku.
 * Pemisahan tugas: pemutus tidak boleh pengaju (berlaku juga untuk Super Admin). Disetujui → dieksekusi
 * dalam transaksi yang sama (jurnal/pembalik/penguncian periode). R3: tidak tersedia untuk AI agent.
 *
 * Input: id, keputusan (setujui|tolak), catatan?
 */
final class PutuskanPersetujuan extends Action
{
    public function __construct(
        private readonly JurnalPoster $poster,
        private readonly Pembatalan $pembatalan,
        private readonly TutupBuku $tutupBuku,
    ) {}

    public function risk(): Risk
    {
        return Risk::R3;
    }

    public function title(): string
    {
        return 'Putuskan persetujuan keuangan';
    }

    /** Izin pemutus per jenis pengajuan. */
    public static function izinUntuk(JenisPersetujuan $jenis): string
    {
        return match ($jenis) {
            JenisPersetujuan::TransaksiBesar => 'keuangan.persetujuan',
            JenisPersetujuan::Pembatalan => 'pembatalan.setujui',
            JenisPersetujuan::TutupBuku => 'keuangan.tutup_buku_setujui',
        };
    }

    public function authorize(Actor $actor, array $input): bool
    {
        if ($actor->isSystem()) {
            return true;
        }

        $persetujuan = Persetujuan::query()->find(self::id($input, 'id'));

        if ($persetujuan === null) {
            return $actor->can('keuangan.persetujuan') || $actor->can('pembatalan.setujui') || $actor->can('keuangan.tutup_buku_setujui');
        }

        return $actor->can(self::izinUntuk($persetujuan->jenis));
    }

    public function rules(array $input): array
    {
        return [
            'id' => ['required', 'integer', 'exists:persetujuan,id'],
            'keputusan' => ['required', Rule::in(['setujui', 'tolak'])],
            'catatan' => ['required_if:keputusan,tolak', 'nullable', 'string', 'max:500'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $p = Persetujuan::query()->lockForUpdate()->findOrFail((int) $input['id']);

        if ($p->status !== StatusPersetujuan::Menunggu) {
            throw ValidationException::withMessages(['id' => 'Pengajuan ini sudah diputuskan.']);
        }

        if ($actor->userId !== null && $p->diajukan_oleh === $actor->userId) {
            throw ValidationException::withMessages(['id' => 'Pengajuan Anda sendiri wajib diputuskan pejabat lain (pemisahan tugas).']);
        }

        $setujui = $input['keputusan'] === 'setujui';
        $hasil = [];

        if ($setujui) {
            $hasil = $this->laksanakan($p, $actor);
        } else {
            $this->tolakSubjek($p);
        }

        $before = ['status' => $p->status->value];
        $p->forceFill([
            'status' => $setujui ? StatusPersetujuan::Disetujui : StatusPersetujuan::Ditolak,
            'diputuskan_oleh' => $actor->userId,
            'diputuskan_pada' => now(),
            'catatan_keputusan' => $input['catatan'] ?? null,
        ])->save();

        return ActionResult::ok(
            data: ['id' => $p->id, 'status' => $p->status->value, 'jurnal' => $hasil],
            subject: $p,
            before: $before,
            after: ['status' => $p->status->value, 'jenis' => $p->jenis->value, 'jurnal' => $hasil],
            message: $setujui
                ? "{$p->jenis->getLabel()} disetujui dan dilaksanakan".($hasil !== [] ? ' ('.implode(', ', $hasil).').' : '.')
                : "{$p->jenis->getLabel()} ditolak.",
        );
    }

    /**
     * @return list<string> nomor jurnal yang dibuat
     *
     * @throws ValidationException
     */
    private function laksanakan(Persetujuan $p, Actor $actor): array
    {
        return match ($p->jenis) {
            JenisPersetujuan::Pembatalan => $this->pembatalan->laksanakan($p->subjek_type, $p->subjek_id, (string) ($p->alasan ?? 'Pembatalan disetujui')),
            JenisPersetujuan::TransaksiBesar => $this->postingTransaksiBesar($p),
            JenisPersetujuan::TutupBuku => $this->tutupPeriode($p, $actor),
        };
    }

    /**
     * @return list<string>
     */
    private function postingTransaksiBesar(Persetujuan $p): array
    {
        if (PersetujuanLanjutan::dikenal($p->subjek_type)) {
            return app(PersetujuanLanjutan::class)->posting($p);
        }

        if ($p->subjek_type === 'kas_transaksi') {
            $trx = KasTransaksi::query()->withoutGlobalScopes(['unit'])->lockForUpdate()->findOrFail($p->subjek_id);
            $this->pastikanMenunggu($trx->status);
            $jurnal = $this->poster->posting(CatatKasTransaksi::draf($trx));
            $trx->forceFill(['status' => StatusTransaksi::Posted, 'jurnal_id' => $jurnal->id])->save();

            return [$jurnal->nomor];
        }

        $draf = JurnalDraf::query()->withoutGlobalScopes(['unit'])->lockForUpdate()->findOrFail($p->subjek_id);
        $this->pastikanMenunggu($draf->status);
        /** @var list<array{akun_id: int, debit?: int|null, kredit?: int|null, dana?: string|null, keterangan?: string|null}> $baris */
        $baris = $draf->baris;
        $jurnal = $this->poster->posting(JurnalUmum::entri($draf->tanggal->toDateString(), $draf->unit_id, $draf->keterangan, $baris, 'jurnal_draf', $draf->id));
        $draf->forceFill(['status' => StatusTransaksi::Posted, 'jurnal_id' => $jurnal->id])->save();

        return [$jurnal->nomor];
    }

    /**
     * @return list<string>
     */
    private function tutupPeriode(Persetujuan $p, Actor $actor): array
    {
        $periode = PeriodeAkuntansi::query()->findOrFail($p->subjek_id);
        $this->tutupBuku->laksanakan($periode->tahun, $periode->bulan, $actor->userId);

        return [];
    }

    private function tolakSubjek(Persetujuan $p): void
    {
        if ($p->jenis !== JenisPersetujuan::TransaksiBesar) {
            return;
        }

        if (PersetujuanLanjutan::dikenal($p->subjek_type)) {
            app(PersetujuanLanjutan::class)->tolak($p);

            return;
        }

        $subjek = $p->subjek_type === 'kas_transaksi'
            ? KasTransaksi::query()->withoutGlobalScopes(['unit'])->find($p->subjek_id)
            : JurnalDraf::query()->withoutGlobalScopes(['unit'])->find($p->subjek_id);

        $subjek?->forceFill(['status' => StatusTransaksi::Ditolak])->save();
    }

    private function pastikanMenunggu(StatusTransaksi $status): void
    {
        if ($status !== StatusTransaksi::MenungguPersetujuan) {
            throw ValidationException::withMessages(['id' => 'Transaksi tidak lagi menunggu persetujuan.']);
        }
    }
}
