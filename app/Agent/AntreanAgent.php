<?php

namespace App\Agent;

use App\Actions\Action;
use App\Mcp\AgentKonteks;
use App\Models\AgentAksi;
use App\Models\AgentToken;
use App\Support\Notifikasi\Notifikasi;
use App\Support\Notifikasi\Penerima;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Antrean persetujuan R2 untuk AI agent (SPEC §13.5, D-127). Menggantikan NullApprovalQueue.
 *
 * Pengajuan: pratinjau dry-run (dibatalkan) → dampak (orang, rupiah) → baris `agent_aksi` menunggu 72 jam
 * → notifikasi `agent_menunggu` ke penanggung jawab + pemegang `agent.setujui`. Tidak ada data bisnis yang berubah.
 * Eksekusi hanya lewat `PutuskanAksiAgent` oleh manusia.
 */
final class AntreanAgent implements ApprovalQueue
{
    /** Tool siaran: maks. 1 pengajuan menunggu per jam per token (SPEC §13.5). */
    public const TOOL_SIARAN = ['pengumuman_terbitkan', 'pesan_kirim'];

    public function __construct(private readonly Notifikasi $notifikasi) {}

    public function submit(Action $action, Actor $actor, array $input, ?Risk $risiko = null): ActionResult
    {
        $token = $actor->agentTokenId === null ? null : AgentToken::query()->find($actor->agentTokenId);

        if ($token === null) {
            return ActionResult::rejected('Tindakan ini memerlukan persetujuan manusia dan hanya dapat diajukan oleh token agent.');
        }

        $konteks = AgentKonteks::saatIni();
        $tool = $konteks?->tool;
        $risiko ??= $action->risk();

        $sama = AgentAksi::query()->menunggu()->where('agent_token_id', $token->id)->where('action_key', $action->key())->get()
            ->first(fn (AgentAksi $a): bool => $a->input == $input);

        if ($sama !== null) {
            return $this->tertunda($sama, 'Pengajuan yang sama masih menunggu persetujuan; tidak diajukan ulang.');
        }

        if (in_array($tool, self::TOOL_SIARAN, true)
            && AgentAksi::query()->where('agent_token_id', $token->id)->whereIn('tool', self::TOOL_SIARAN)->where('status', AgentAksi::MENUNGGU)
                ->where('created_at', '>=', now()->subHour())->exists()) {
            return ActionResult::rejected('Masih ada siaran yang menunggu persetujuan dari token ini. Maksimal 1 siaran tertunda per jam.');
        }

        [$pratinjau, $peringatan] = $this->pratinjau($action, $actor, $input);

        $aksi = AgentAksi::query()->create([
            'agent_token_id' => $token->id,
            'tool' => $tool,
            'action_key' => $action->key(),
            'action_class' => $action::class,
            'judul' => $action->title(),
            'risiko' => $risiko,
            'input' => $input,
            'ringkasan' => $konteks->ringkasan ?? $action->title(),
            'pratinjau' => $pratinjau,
            'dampak' => self::dampak($pratinjau),
            'alasan' => $konteks?->alasan,
            'status' => AgentAksi::MENUNGGU,
            'kedaluwarsa_pada' => now()->addHours(AgentAksi::MASA_TUNGGU_JAM),
            'idempotency_key' => $konteks?->idempotencyKey,
        ]);

        $this->beriTahu($aksi, $token);

        return $this->tertunda($aksi, "Menunggu persetujuan manusia: {$aksi->ringkasan}.", $peringatan);
    }

    /** @param  list<string>  $peringatan */
    private function tertunda(AgentAksi $aksi, string $pesan, array $peringatan = []): ActionResult
    {
        return new ActionResult(
            status: ResultStatus::PendingApproval,
            message: $pesan,
            warnings: $peringatan,
            nextSteps: ['Panggil agent_aksi_status dengan agent_aksi_id '.$aksi->id.' untuk memantau keputusan.', 'Jangan mengajukan ulang aksi yang sama.'],
            approval: ['agent_action_id' => $aksi->id, 'url' => self::tautan($aksi), 'expires_at' => $aksi->kedaluwarsa_pada->toIso8601String()],
        );
    }

    /**
     * Jalankan Action dalam transaksi yang selalu dibatalkan untuk menampilkan apa yang akan berubah.
     *
     * @param  array<string, mixed>  $input
     * @return array{0: array<string, mixed>, 1: list<string>}
     */
    private function pratinjau(Action $action, Actor $actor, array $input): array
    {
        DB::beginTransaction();

        try {
            $hasil = $action->handle($actor, $input);
            $data = is_array($hasil->data) ? $hasil->data : ['hasil' => $hasil->data];

            return [array_filter(['pesan' => $hasil->message, 'data' => $data]), $hasil->warnings];
        } catch (Throwable $e) {
            return [['pesan' => 'Pratinjau tidak dapat dibuat: '.Str::limit($e->getMessage(), 200)], []];
        } finally {
            DB::rollBack();
        }
    }

    /**
     * Dampak ringkas dari data pratinjau: jumlah orang & total rupiah (kunci yang lazim dipakai Action).
     *
     * @param  array<string, mixed>  $pratinjau
     * @return array{orang: int|null, rupiah: int|null}
     */
    public static function dampak(array $pratinjau): array
    {
        $data = is_array($pratinjau['data'] ?? null) ? $pratinjau['data'] : [];
        $orang = null;
        $rupiah = null;

        foreach (['jumlah_santri', 'jumlah_penerima', 'penerima', 'jumlah', 'dibuat', 'jumlah_tagihan'] as $k) {
            if (isset($data[$k]) && is_numeric($data[$k])) {
                $orang = (int) $data[$k];
                break;
            }

            if (isset($data[$k]) && is_array($data[$k])) {
                $orang = count($data[$k]);
                break;
            }
        }

        foreach (['total', 'total_nominal', 'total_rupiah', 'nominal', 'jumlah_rupiah'] as $k) {
            if (isset($data[$k]) && is_numeric($data[$k])) {
                $rupiah = (int) $data[$k];
                break;
            }
        }

        return ['orang' => $orang, 'rupiah' => $rupiah];
    }

    public static function tautan(AgentAksi $aksi): string
    {
        return url('/admin/agent/antrean?aksi='.$aksi->id);
    }

    private function beriTahu(AgentAksi $aksi, AgentToken $token): void
    {
        $penerima = collect(Penerima::pemegangIzin('agent.setujui'));
        $pj = $token->penanggungJawab;

        if ($pj->isActive()) {
            $penerima->push(Penerima::user($pj));
        }

        $this->notifikasi->kirim('agent_menunggu', $penerima->unique(fn (Penerima $p): string => (string) ($p->userId ?? $p->phone ?? $p->email))->values(),
            ['agent' => $token->nama, 'aksi' => $aksi->ringkasan, 'tautan' => self::tautan($aksi)],
            ['kunci' => 'agent_aksi:'.$aksi->id, 'tautan' => self::tautan($aksi)]);
    }
}
