<?php

namespace App\Actions\Sarpras;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusLayanan;
use App\Models\Inventaris;
use App\Models\SarprasPeminjaman;
use App\Support\Notifikasi\Notifikasi;
use App\Support\Notifikasi\Penerima;

/**
 * Ajukan peminjaman ruang atau barang. Bentrok jadwal ruang (diajukan/disetujui/dipinjam) ditolak. R1.
 * Input: ruang_id | inventaris_id, jumlah?, mulai, selesai, keperluan
 */
final class AjukanPeminjamanSarpras extends Action
{
    public function __construct(private readonly Notifikasi $notifikasi) {}

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Ajukan peminjaman sarpras';
    }

    public function permission(): string
    {
        return 'sarpras.pinjam';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return $actor->userId !== null && parent::authorize($actor, $input);
    }

    public function rules(array $input): array
    {
        return [
            'ruang_id' => ['required_without:inventaris_id', 'nullable', 'integer', 'exists:ruang,id'],
            'inventaris_id' => ['required_without:ruang_id', 'nullable', 'integer', 'exists:inventaris,id'],
            'jumlah' => ['nullable', 'integer', 'min:1'],
            'mulai' => ['required', 'date', 'after_or_equal:today'],
            'selesai' => ['required', 'date', 'after:mulai'],
            'keperluan' => ['required', 'string', 'max:255'],
        ];
    }

    public static function bentrok(?int $ruangId, string $mulai, string $selesai, ?int $kecuali = null): bool
    {
        return $ruangId !== null && SarprasPeminjaman::query()->where('ruang_id', $ruangId)
            ->whereIn('status', [StatusLayanan::Diajukan->value, StatusLayanan::Disetujui->value, StatusLayanan::Dipinjam->value])
            ->when($kecuali !== null, fn ($q) => $q->whereKeyNot($kecuali))
            ->where('mulai', '<', $selesai)->where('selesai', '>', $mulai)->exists();
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        if (isset($input['inventaris_id'])) {
            $barang = Inventaris::query()->withoutGlobalScopes(['unit'])->findOrFail((int) $input['inventaris_id']);

            if (! $barang->bisa_dipinjam) {
                return ActionResult::rejected('Barang ini tidak dapat dipinjam.');
            }

            if ((int) ($input['jumlah'] ?? 1) > $barang->jumlah) {
                return ActionResult::rejected("Jumlah melebihi stok ({$barang->jumlah}).");
            }
        }

        if (self::bentrok(isset($input['ruang_id']) ? (int) $input['ruang_id'] : null, (string) $input['mulai'], (string) $input['selesai'])) {
            return ActionResult::rejected('Ruang sudah dipesan pada rentang waktu tersebut.');
        }

        $p = SarprasPeminjaman::query()->create([
            'peminjam_id' => $actor->userId, 'ruang_id' => $input['ruang_id'] ?? null, 'inventaris_id' => $input['inventaris_id'] ?? null,
            'jumlah' => (int) ($input['jumlah'] ?? 1), 'mulai' => $input['mulai'], 'selesai' => $input['selesai'], 'keperluan' => $input['keperluan'],
            'status' => StatusLayanan::Diajukan,
        ]);

        $this->notifikasi->kirim('persetujuan_internal', Penerima::pemegangIzin('sarpras.kelola'),
            ['jenis' => 'peminjaman sarpras', 'judul' => $p->keperluan], ['kanal' => ['inapp'], 'kunci' => "pinjam-sarpras:{$p->id}"]);

        return ActionResult::ok(data: ['id' => $p->id], subject: $p, before: [], after: ['ruang_id' => $p->ruang_id, 'inventaris_id' => $p->inventaris_id, 'mulai' => (string) $p->mulai],
            message: 'Pengajuan peminjaman terkirim.');
    }
}
