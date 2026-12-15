<?php

namespace App\Accounting;

use App\Agent\ActorContext;
use App\Enums\JenisPersetujuan;
use App\Enums\StatusPersetujuan;
use App\Models\Persetujuan;
use App\Support\Notifikasi\Peristiwa;
use Illuminate\Validation\ValidationException;

/**
 * Antrean persetujuan keuangan (SPEC §9 butir 3 & 4): transaksi besar, pembatalan (void), tutup buku.
 * Pemutus wajib orang lain dari pengaju (pemisahan tugas) — ditegakkan di PutuskanPersetujuan.
 */
final class AntreanPersetujuan
{
    /** Ambang transaksi besar dari pengaturan (default Rp5.000.000). */
    public static function ambang(): int
    {
        return max(0, (int) pengaturan('keuangan.ambang_transaksi_besar', 5000000));
    }

    public static function perluPersetujuan(int $nominal): bool
    {
        return $nominal >= self::ambang();
    }

    /**
     * @param  list<string>  $dampak
     *
     * @throws ValidationException
     */
    public static function ajukan(JenisPersetujuan $jenis, string $subjekType, int $subjekId, string $ringkasan, int $nominal, array $dampak, ?string $alasan): Persetujuan
    {
        $ada = Persetujuan::query()
            ->where('jenis', $jenis)->where('subjek_type', $subjekType)->where('subjek_id', $subjekId)
            ->where('status', StatusPersetujuan::Menunggu)
            ->exists();

        if ($ada) {
            throw ValidationException::withMessages(['subjek_id' => 'Sudah ada pengajuan yang menunggu keputusan untuk transaksi ini.']);
        }

        $actor = ActorContext::current();

        $persetujuan = Persetujuan::query()->create([
            'jenis' => $jenis,
            'subjek_type' => $subjekType,
            'subjek_id' => $subjekId,
            'ringkasan' => mb_substr($ringkasan, 0, 255),
            'nominal' => $nominal,
            'dampak' => $dampak,
            'alasan' => $alasan !== null ? mb_substr($alasan, 0, 500) : null,
            'diajukan_oleh' => $actor?->userId,
            'diajukan_via' => $actor?->channel->value ?? 'system',
            'agent_token_id' => $actor?->agentTokenId,
            'status' => StatusPersetujuan::Menunggu,
        ]);

        Peristiwa::persetujuan($jenis, $persetujuan->ringkasan, $persetujuan->id);

        return $persetujuan;
    }
}
