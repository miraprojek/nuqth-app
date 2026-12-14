<?php

namespace App\Actions\Santri\Bsan;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\JenisPerundungan;
use App\Enums\ModeLaporan;
use App\Enums\StatusLaporanPerundungan;
use App\Models\LaporanPerundungan;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Pelaporan perundungan (Program Pondok Aman & Nyaman, D-070) dari halaman publik maupun panel.
 * Mode anonim: identitas pelapor tidak disimpan sama sekali. Mode rahasia: identitas terenkripsi, hanya
 * terlihat oleh penanganan. Isi laporan dienkripsi dan tidak masuk audit (kunci disembunyikan Masker).
 * Pelapor menerima kode lacak untuk melihat status & tanggapan. Tanpa izin khusus. R1.
 *
 * Input: unit_id?, mode, pelapor_nama?, pelapor_kontak?, jenis, lokasi?, tanggal_kejadian?, korban, terlapor?, isi_laporan.
 */
final class KirimLaporanPerundungan extends Action
{
    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Kirim laporan perundungan';
    }

    public function rules(array $input): array
    {
        return [
            'unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'mode' => ['required', Rule::enum(ModeLaporan::class)],
            'pelapor_nama' => ['nullable', Rule::requiredIf(($input['mode'] ?? null) !== ModeLaporan::Anonim->value), 'string', 'max:100'],
            'pelapor_kontak' => ['nullable', 'string', 'max:100'],
            'jenis' => ['required', Rule::enum(JenisPerundungan::class)],
            'lokasi' => ['nullable', 'string', 'max:150'],
            'tanggal_kejadian' => ['nullable', 'date', 'before_or_equal:today'],
            'korban' => ['required', 'string', 'min:2', 'max:500'],
            'terlapor' => ['nullable', 'string', 'max:500'],
            'isi_laporan' => ['required', 'string', 'min:10', 'max:5000'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $anonim = $input['mode'] === ModeLaporan::Anonim->value;

        do {
            $kode = 'AMN-'.Str::upper(Str::random(8));
        } while (LaporanPerundungan::query()->withoutGlobalScopes(['unit', 'kelas'])->withTrashed()->where('kode_lacak', $kode)->exists());

        $laporan = LaporanPerundungan::query()->create([
            'unit_id' => $input['unit_id'] ?? null,
            'kode_lacak' => $kode,
            'mode' => $input['mode'],
            'pelapor_nama' => $anonim ? null : ($input['pelapor_nama'] ?? null),
            'pelapor_kontak' => $anonim ? null : (($input['pelapor_kontak'] ?? null) ?: null),
            'jenis' => $input['jenis'],
            'lokasi' => ($input['lokasi'] ?? null) ?: null,
            'tanggal_kejadian' => $input['tanggal_kejadian'] ?? null,
            'korban' => (string) $input['korban'],
            'terlapor' => ($input['terlapor'] ?? null) ?: null,
            'uraian' => (string) $input['isi_laporan'],
            'status' => StatusLaporanPerundungan::Baru,
        ]);

        return ActionResult::ok(
            data: ['kode_lacak' => $kode],
            subject: $laporan,
            before: [],
            after: ['mode' => $laporan->mode->value, 'jenis' => $laporan->jenis->value, 'unit_id' => $laporan->unit_id],
            message: "Laporan diterima. Simpan kode lacak {$kode} untuk melihat tanggapan.",
        );
    }
}
