<?php

namespace App\Actions\Cbt;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusPeserta;
use App\Models\UjianKejadian;
use App\Models\UjianPeserta;
use App\Support\Cbt\PenilaiSesi;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Aksi pengawas saat ujian (docs/referensi/cbt-an-naba.md §7.6): KUNCI, BUKA (+menit), TAMBAH_WAKTU, HAPUS_PERINGATAN,
 * RESET_LOGIN, KUMPULKAN. Pengawas hanya untuk peserta di ruang tugasnya. Tiap aksi tercatat di kejadian peserta. R1.
 */
final class AksiMonitor extends Action
{
    use PantauPeserta;

    public const AKSI = [
        'kunci' => 'Kunci', 'buka' => 'Buka', 'tambah_waktu' => 'Tambah waktu', 'hapus_peringatan' => 'Hapus peringatan',
        'reset_login' => 'Reset login', 'kumpulkan' => 'Kumpulkan',
    ];

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Aksi pengawas CBT';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return $this->bolehPantau($actor, $input);
    }

    public function rules(array $input): array
    {
        return [
            ...self::aturanPeserta(),
            'aksi' => ['required', Rule::in(array_keys(self::AKSI))],
            'menit' => ['required_if:aksi,tambah_waktu', 'nullable', 'integer', 'min:1', 'max:120'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $aksi = (string) $input['aksi'];
        $menit = (int) ($input['menit'] ?? 0);
        $kena = [];

        foreach (UjianPeserta::query()->with('ujian')->whereIn('id', $input['peserta_ids'])->lockForUpdate()->orderBy('id')->get() as $p) {
            if (in_array($p->status, $aksi === 'kunci' ? [StatusPeserta::Mengerjakan] : ($aksi === 'buka' ? [StatusPeserta::Dikunci] : [StatusPeserta::Mengerjakan, StatusPeserta::Dikunci]), true)) {
                $this->terapkan($actor, $p, $aksi, $menit);
                $kena[] = $p->id;
            }
        }

        if ($kena === []) {
            throw ValidationException::withMessages(['peserta_ids' => $aksi === 'buka' ? 'Tidak ada peserta terkunci pada pilihan ini.' : 'Tidak ada peserta yang sedang mengerjakan pada pilihan ini.']);
        }

        $lewat = count($input['peserta_ids']) - count($kena);

        return ActionResult::ok(
            data: ['jumlah' => count($kena), 'dilewati' => $lewat],
            after: ['aksi' => $aksi, 'menit' => $menit ?: null, 'peserta_ids' => $kena],
            message: self::AKSI[$aksi].' diterapkan ke '.count($kena).' peserta'.($lewat > 0 ? ", {$lewat} dilewati karena statusnya tidak cocok." : '.'),
        );
    }

    private function terapkan(Actor $actor, UjianPeserta $p, string $aksi, int $menit): void
    {
        if ($aksi === 'kumpulkan') {
            PenilaiSesi::tutup($p, 'dikumpulkan_pengawas');

            return;
        }

        if ($aksi === 'buka' && $menit === 0 && $p->batas_pada?->isPast()) {
            throw ValidationException::withMessages(['menit' => "Waktu {$p->santri->nama} sudah habis. Isi tambahan menit untuk membukanya, atau kumpulkan jawabannya."]);
        }

        if ($menit > 0 && in_array($aksi, ['buka', 'tambah_waktu'], true)) {
            $p->batas_pada = now()->max($p->batas_pada)->copy()->addMinutes($menit);
        }

        $p->fill(match ($aksi) {
            'kunci' => ['status' => StatusPeserta::Dikunci],
            'buka' => ['status' => StatusPeserta::Mengerjakan],
            // Generasi naik: hitungan lama yang tersisa di browser diabaikan.
            'hapus_peringatan' => ['pelanggaran' => 0, 'pel_reset' => $p->pel_reset + 1],
            'reset_login' => ['resume_hash' => null],
            default => [],
        })->save();

        UjianKejadian::query()->create([
            'ujian_peserta_id' => $p->id, 'jenis' => $aksi === 'reset_login' ? 'reset' : $aksi, 'keterangan' => $menit > 0 ? "+{$menit} menit" : null,
            'pada' => now(), 'created_by' => $actor->userId,
        ]);
    }
}
