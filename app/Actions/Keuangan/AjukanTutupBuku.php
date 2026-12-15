<?php

namespace App\Actions\Keuangan;

use App\Accounting\AntreanPersetujuan;
use App\Accounting\TutupBuku;
use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\JenisPersetujuan;
use App\Models\PeriodeAkuntansi;
use Illuminate\Validation\ValidationException;

/**
 * Ajukan tutup buku bulanan (Desember = sekaligus tahunan) (SPEC §6.11, §9 butir 4). Periode dikunci setelah
 * pengajuan disetujui user lain. Penghalang (jurnal tak seimbang, transaksi besar menunggu, periode sebelumnya
 * masih terbuka) menolak pengajuan. R3.
 *
 * Input: tahun, bulan, alasan?
 */
final class AjukanTutupBuku extends Action
{
    public function __construct(private readonly TutupBuku $tutupBuku) {}

    public function risk(): Risk
    {
        return Risk::R3;
    }

    public function title(): string
    {
        return 'Ajukan tutup buku';
    }

    public function permission(): string
    {
        return 'keuangan.tutup_buku';
    }

    public function rules(array $input): array
    {
        return [
            'tahun' => ['required', 'integer', 'between:2000,2100'],
            'bulan' => ['required', 'integer', 'between:1,12'],
            'alasan' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $tahun = (int) $input['tahun'];
        $bulan = (int) $input['bulan'];
        $cek = $this->tutupBuku->pemeriksaan($tahun, $bulan);

        if ($cek['penghalang'] !== []) {
            throw ValidationException::withMessages(['bulan' => $cek['penghalang']]);
        }

        $periode = PeriodeAkuntansi::query()->firstOrCreate(['tahun' => $tahun, 'bulan' => $bulan], ['status' => PeriodeAkuntansi::TERBUKA]);
        $label = ($bulan === 12 ? 'Tutup buku tahunan ' : 'Tutup buku ').$periode->label();

        $persetujuan = AntreanPersetujuan::ajukan(
            JenisPersetujuan::TutupBuku, 'periode_akuntansi', $periode->id, $label, 0,
            [...$cek['dampak'], ...array_map(fn (string $p): string => 'Catatan: '.$p, $cek['peringatan'])],
            $input['alasan'] ?? null,
        );

        return ActionResult::ok(
            data: ['persetujuan_id' => $persetujuan->id, 'peringatan' => $cek['peringatan']],
            subject: $persetujuan,
            before: [],
            after: ['jenis' => 'tutup_buku', 'periode' => sprintf('%04d-%02d', $tahun, $bulan)],
            warnings: $cek['peringatan'],
            message: "{$label} diajukan dan menunggu persetujuan.",
        );
    }
}
