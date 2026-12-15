<?php

namespace App\Actions\Sarpras;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\ModeLaporan;
use App\Enums\PrioritasKerusakan;
use App\Enums\StatusLayanan;
use App\Models\LaporanKerusakan;
use App\Models\Ruang;
use App\Models\User;
use App\Support\Keuangan\Penomoran;
use App\Support\Notifikasi\Notifikasi;
use App\Support\Notifikasi\Penerima;
use Illuminate\Validation\Rule;

/**
 * Laporan kerusakan sarpras (SPEC §6.13): dari QR ruang (`/lapor/{kode}`, publik tanpa login) atau panel.
 * Mode biasa/rahasia/anonim — anonim tidak menyimpan identitas sama sekali; identitas terenkripsi & tidak masuk
 * audit. Prioritas darurat mengirim notifikasi berprioritas tinggi. Foto disimpan pemanggil di disk privat. R1.
 *
 * Input: kode_lapor | ruang_id, mode, pelapor_nama?, pelapor_kontak?, judul, uraian, foto?, prioritas?, inventaris_id?
 */
final class LaporKerusakan extends Action
{
    public function __construct(private readonly Notifikasi $notifikasi) {}

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Lapor kerusakan';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        // QR publik: siapa pun yang memegang kode ruang. Panel: pemegang izin lapor.
        return filled($input['kode_lapor'] ?? null) || $actor->can('sarpras.lapor');
    }

    public function rules(array $input): array
    {
        return [
            'kode_lapor' => ['required_without:ruang_id', 'nullable', 'string', 'max:16', 'exists:ruang,kode_lapor'],
            'ruang_id' => ['required_without:kode_lapor', 'nullable', 'integer', 'exists:ruang,id'],
            'inventaris_id' => ['nullable', 'integer', 'exists:inventaris,id'],
            'mode' => ['required', Rule::enum(ModeLaporan::class)],
            'pelapor_nama' => ['nullable', Rule::requiredIf(($input['mode'] ?? null) !== ModeLaporan::Anonim->value), 'string', 'max:100'],
            'pelapor_kontak' => ['nullable', 'string', 'max:100'],
            'judul' => ['required', 'string', 'min:3', 'max:150'],
            'uraian' => ['required', 'string', 'min:5', 'max:3000'],
            'foto' => ['nullable', 'string', 'max:255'],
            'prioritas' => ['nullable', Rule::enum(PrioritasKerusakan::class)],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $ruang = isset($input['kode_lapor'])
            ? Ruang::query()->withoutGlobalScopes()->where('kode_lapor', $input['kode_lapor'])->firstOrFail()
            : Ruang::query()->withoutGlobalScopes()->findOrFail((int) $input['ruang_id']);
        $anonim = $input['mode'] === ModeLaporan::Anonim->value;
        $prioritas = PrioritasKerusakan::tryFrom((string) ($input['prioritas'] ?? '')) ?? PrioritasKerusakan::Sedang;

        $l = LaporanKerusakan::query()->create([
            'nomor' => Penomoran::berikut('laporan_kerusakan', 'LK-'.now()->format('Ym').'-'),
            'ruang_id' => $ruang->id, 'inventaris_id' => $input['inventaris_id'] ?? null, 'mode' => $input['mode'],
            'pelapor_nama' => $anonim ? null : ($input['pelapor_nama'] ?? null),
            'pelapor_kontak' => $anonim ? null : (($input['pelapor_kontak'] ?? null) ?: null),
            'pelapor_user_id' => $anonim ? null : $actor->userId,
            'judul' => $input['judul'], 'uraian' => $input['uraian'], 'foto' => $input['foto'] ?? null,
            'prioritas' => $prioritas, 'status' => StatusLayanan::Baru, 'sumber' => isset($input['kode_lapor']) ? 'qr' : 'panel',
        ]);

        $penerima = Penerima::pemegangIzin('sarpras.kelola', $ruang->unit_id);
        $pj = $ruang->pj_user_id !== null ? User::query()->find($ruang->pj_user_id) : null;
        if ($pj !== null) {
            $penerima[] = Penerima::user($pj);
        }

        $this->notifikasi->kirim('laporan_kerusakan', $penerima,
            ['nomor' => $l->nomor, 'ruang' => $ruang->nama, 'judul' => $l->judul, 'prioritas' => $prioritas->getLabel()],
            ['prioritas' => $prioritas === PrioritasKerusakan::Darurat ? 'tinggi' : 'normal', 'kunci' => "lk:{$l->id}", 'sumber' => $l]);

        return ActionResult::ok(data: ['nomor' => $l->nomor], subject: $l, before: [],
            after: ['nomor' => $l->nomor, 'ruang_id' => $ruang->id, 'mode' => $l->mode->value, 'prioritas' => $prioritas->value, 'sumber' => $l->sumber],
            message: "Terima kasih, laporan {$l->nomor} diterima dan diteruskan ke petugas sarpras.");
    }
}
