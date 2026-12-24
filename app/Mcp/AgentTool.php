<?php

namespace App\Mcp;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use App\Agent\ActorContext;
use App\Agent\AuditLogger;
use App\Agent\Risk;
use App\Api\Skop;
use App\Models\AgentIdempotensi;
use App\Models\AgentLogSesi;
use App\Support\AksesUnit;
use App\Support\FeatureFlags;
use App\Support\Masker;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tool;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Dasar semua tool MCP NUQTH (SPEC §13.2, D-126). Tool hanya memvalidasi input, memanggil Query/Action, dan memformat hasil.
 *
 * Alur `handle()`: konteks token → token masih berlaku → skop → penjaga R3 → izin minimal → kuota harian (panggilan & tulis)
 * → batas laju per token → batas 200 baris → idempotensi → `run()` di dalam ActorContext agent → simpan idempotensi
 * → `agent_log_sesi` (+ audit akses skop sensitif) → hasil terstruktur §13.8.
 *
 * Tool tulis WAJIB lewat `jalankan()` → ActionRunner (izin, validasi, keputusan risiko, audit, antrean R2); tidak ada jalan pintas.
 */
abstract class AgentTool extends Tool
{
    /** Batas baris per panggilan tulis (SPEC §13.5). */
    public const MAKS_BARIS = 200;

    /** Skop token yang dibutuhkan (config/nuqth_skop.php). */
    protected string $scope = '';

    /** Risiko bawaan tool; tool dengan risiko dinamis menaikkannya lewat `jalankan(..., risikoMinimum)`. */
    protected Risk $risk = Risk::R0;

    /** @var list<string> Izin minimal (salah satu) untuk tool baca; tool tulis diperiksa Action. */
    protected array $izin = [];

    /** Modul opsional yang harus aktif (FeatureFlags). */
    protected ?string $fitur = null;

    /**
     * Parameter khusus tool (tanpa dry_run/idempotency_key/alasan yang ditambahkan otomatis untuk tool tulis).
     *
     * @return array<string, mixed>
     */
    abstract protected function parameter(JsonSchema $schema): array;

    abstract protected function run(Request $request, AgentKonteks $konteks): HasilTool;

    public function scope(): string
    {
        return $this->scope;
    }

    public function risk(): Risk
    {
        return $this->risk;
    }

    public function menulis(): bool
    {
        return $this->risk->writes();
    }

    /** Hanya tampil di `tools/list` bila token memegang skopnya; R3 tidak pernah didaftarkan. */
    public function shouldRegister(): bool
    {
        $konteks = AgentKonteks::saatIni();

        return $this->risk !== Risk::R3 && $konteks !== null && $konteks->punyaSkop($this->scope);
    }

    /** @return array<string, mixed> */
    public function annotations(): array
    {
        return [
            'readOnlyHint' => ! $this->menulis(),
            'destructiveHint' => false,
            'idempotentHint' => ! $this->menulis(),
            'openWorldHint' => false,
        ];
    }

    public function description(): string
    {
        return parent::description().' [Skop: '.$this->scope.' · Risiko: '.$this->risk->value.']';
    }

    /** @return array<string, mixed> */
    public function schema(JsonSchema $schema): array
    {
        $param = $this->parameter($schema);

        if (! $this->menulis()) {
            return $param;
        }

        return $param + [
            'dry_run' => $schema->boolean()->description('true = pratinjau tanpa menyimpan. Disarankan dipanggil lebih dulu.'),
            'idempotency_key' => $schema->string()->description('Kunci unik (≤ 120 karakter). Panggilan ulang dengan kunci sama mengembalikan hasil sebelumnya.'),
            'alasan' => $schema->string()->description('Alasan pengajuan untuk penyetuju manusia (wajib diisi bila aksi menjadi R2).'),
        ];
    }

    public function handle(Request $request): ResponseFactory
    {
        $mulai = hrtime(true);
        $konteks = AgentKonteks::saatIni();

        if ($konteks === null) {
            return $this->respons(HasilTool::ditolak('tidak_terautentikasi', 'Token agent tidak valid atau tidak dikirim.'));
        }

        $dryRun = $this->menulis() && (bool) $request->get('dry_run', false);
        $hasil = $this->proses($request, $konteks, $dryRun);
        $this->catat($request, $konteks, $hasil, $dryRun, (int) ((hrtime(true) - $mulai) / 1_000_000));

        return $this->respons($hasil);
    }

    private function proses(Request $request, AgentKonteks $konteks, bool $dryRun): HasilTool
    {
        $masalah = AgentKonteks::masalah($konteks->token->refresh(), $konteks->actor->ip);

        if ($masalah !== null) {
            return HasilTool::ditolak($masalah, 'Token agent tidak lagi berlaku ('.str_replace('_', ' ', $masalah).').');
        }

        if (! $konteks->punyaSkop($this->scope)) {
            return HasilTool::ditolak('skop', "Token ini tidak memiliki skop `{$this->scope}`.");
        }

        if ($this->risk === Risk::R3) {
            return HasilTool::ditolak('risiko', 'Tindakan R3 tidak tersedia untuk AI agent.');
        }

        if ($this->fitur !== null && ! app(FeatureFlags::class)->enabled($this->fitur)) {
            return HasilTool::ditolak('fitur', 'Modul ini sedang dinonaktifkan.');
        }

        if ($this->izin !== [] && ! collect($this->izin)->contains(fn (string $i): bool => $konteks->actor->can($i))) {
            return HasilTool::ditolak('izin', 'Penanggung jawab token tidak memiliki izin untuk data ini.');
        }

        // laravel/mcp tidak menegakkan `required` skema JSON; tegakkan di sini agar tidak memakan kuota.
        $kurang = array_values(array_filter((array) ($this->toArray()['inputSchema']['required'] ?? []),
            fn (mixed $k): bool => is_string($k) && in_array($request->get($k), [null, '', []], true)));

        if ($kurang !== []) {
            return HasilTool::galat('validasi', 'Parameter wajib belum diisi: '.implode(', ', $kurang).'.');
        }

        $kuota = $this->periksaKuota($konteks, $dryRun);

        if ($kuota !== null) {
            return $kuota;
        }

        $kunciLaju = 'agent-laju:'.$konteks->token->id;
        $batasLaju = max(1, (int) config('nuqth.agent.batas_per_menit', 120));

        if (RateLimiter::tooManyAttempts($kunciLaju, $batasLaju)) {
            return HasilTool::ditolak('batas_laju', 'Terlalu banyak panggilan per menit untuk token ini. Coba lagi sebentar.');
        }

        RateLimiter::hit($kunciLaju, 60);

        foreach ($request->all() as $nilai) {
            if (is_array($nilai) && array_is_list($nilai) && count($nilai) > self::MAKS_BARIS) {
                return HasilTool::ditolak('terlalu_banyak', 'Maksimal '.self::MAKS_BARIS.' baris per panggilan tulis. Pecah menjadi beberapa panggilan.');
            }
        }

        $kunci = $this->menulis() && ! $dryRun ? $this->kunciIdempotensi($request) : null;

        if ($kunci !== null) {
            $lama = AgentIdempotensi::query()->where('agent_token_id', $konteks->token->id)->where('kunci', $kunci)->where('kedaluwarsa_pada', '>', now())->first();

            if ($lama !== null) {
                if ($lama->hash_input !== $this->hashInput($request)) {
                    return HasilTool::galat('idempotensi_bentrok', 'idempotency_key ini sudah dipakai untuk input yang berbeda.');
                }

                $ulang = HasilTool::dariArray((array) json_decode($lama->hasil, true));

                return new HasilTool($ulang->status, $ulang->data, $ulang->untrusted, [...$ulang->warnings, 'Hasil ulang dari idempotency_key yang sama; tidak ada perubahan baru.'],
                    $ulang->approval, $ulang->nextSteps, $ulang->pesan, $ulang->kodeGalat, $ulang->dryRun, $ulang->auditLogId);
            }
        }

        $konteks->tool = $this->name();
        $konteks->alasan = is_string($request->get('alasan')) ? mb_substr(trim($request->get('alasan')), 0, 1000) : null;
        $konteks->ringkasan = null;
        $konteks->idempotencyKey = $kunci;

        try {
            /** @var HasilTool $hasil */
            $hasil = ActorContext::run($konteks->actor, fn (): HasilTool => $this->run($request, $konteks));
        } catch (ValidationException $e) {
            return HasilTool::galat('validasi', collect($e->errors())->flatten()->implode(' '));
        } catch (AuthorizationException) {
            return HasilTool::ditolak('izin', 'Penanggung jawab token tidak memiliki izin untuk tindakan atau data ini.');
        } catch (ModelNotFoundException) {
            return HasilTool::galat('tidak_ditemukan', 'Data tidak ditemukan atau di luar cakupan unit token.');
        } catch (HttpExceptionInterface $e) {
            return HasilTool::ditolak('izin', $e->getMessage() !== '' ? $e->getMessage() : 'Akses ditolak.');
        }

        if ($kunci !== null && $hasil->berhasil()) {
            AgentIdempotensi::query()->updateOrCreate(['agent_token_id' => $konteks->token->id, 'kunci' => $kunci], [
                'tool' => $this->name(), 'hash_input' => $this->hashInput($request),
                'hasil' => (string) json_encode($hasil->toArray(), JSON_UNESCAPED_UNICODE), 'kedaluwarsa_pada' => now()->addDay(),
            ]);
        }

        return $hasil;
    }

    private function periksaKuota(AgentKonteks $konteks, bool $dryRun): ?HasilTool
    {
        $token = $konteks->token;
        $hariIni = AgentLogSesi::query()->where('agent_token_id', $token->id)->where('created_at', '>=', now()->startOfDay());

        if ($token->kuota_panggilan_harian > 0 && (clone $hariIni)->count() >= $token->kuota_panggilan_harian) {
            return HasilTool::ditolak('kuota_harian', 'Kuota panggilan harian token ini sudah habis.');
        }

        if ($this->menulis() && ! $dryRun && $token->kuota_tulis_harian > 0
            && (clone $hariIni)->where('menulis', true)->whereIn('status', ['ok', 'pending_approval'])->count() >= $token->kuota_tulis_harian) {
            return HasilTool::ditolak('kuota_tulis', 'Kuota tulis harian token ini sudah habis.');
        }

        return null;
    }

    private function kunciIdempotensi(Request $request): ?string
    {
        $kunci = $request->get('idempotency_key');

        return is_string($kunci) && trim($kunci) !== '' ? mb_substr(trim($kunci), 0, 120) : null;
    }

    private function hashInput(Request $request): string
    {
        $input = collect($request->all())->except(['idempotency_key', 'dry_run'])->sortKeys()->all();

        return hash('sha256', $this->name().'|'.json_encode($input));
    }

    private function catat(Request $request, AgentKonteks $konteks, HasilTool $hasil, bool $dryRun, int $durasi): void
    {
        $menulis = $this->menulis() && ! $dryRun;
        $auditId = null;

        if ($menulis && $hasil->status === 'ok') {
            $auditId = $hasil->auditLogId;
        }

        AgentLogSesi::query()->create([
            'agent_token_id' => $konteks->token->id,
            'tool' => $this->name(),
            'risiko' => $hasil->status === 'pending_approval' ? Risk::R2->value : $this->risk->value,
            'menulis' => $menulis,
            'status' => $hasil->status,
            'input' => Masker::payload(collect($request->all())->except(['idempotency_key'])->all()),
            'durasi_ms' => $durasi,
            'kode_galat' => $hasil->kodeGalat,
            'agent_aksi_id' => $hasil->approval['agent_action_id'] ?? null,
            'audit_log_id' => is_numeric($auditId) ? (int) $auditId : null,
            'created_at' => now(),
        ]);

        if (Skop::sensitif($this->scope) && $hasil->status === 'ok') {
            app(AuditLogger::class)->catatAkses('agent.akses_sensitif', "AI agent membaca data sensitif ({$this->scope})", $konteks->actor,
                ['tool' => $this->name(), 'skop' => $this->scope]);
        }
    }

    private function respons(HasilTool $hasil): ResponseFactory
    {
        $arr = $hasil->toArray();

        if ($hasil->status === 'rejected' || $hasil->status === 'error') {
            return Response::make(Response::error((string) json_encode($arr, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)))->withStructuredContent($arr);
        }

        return Response::structured($arr);
    }

    /**
     * Jalankan Action lewat ActionRunner (izin → validasi → keputusan risiko → dry_run/antrean R2/eksekusi + audit).
     *
     * @param  class-string<Action>  $kelas
     * @param  array<string, mixed>  $input
     * @param  (Closure(ActionResult): mixed)|null  $format
     */
    protected function jalankan(Request $request, string $kelas, array $input, ?Risk $risikoMinimum = null, ?Closure $format = null): HasilTool
    {
        $konteks = AgentKonteks::saatIni();
        $actor = $konteks->actor ?? throw new AuthorizationException;
        $action = app($kelas);
        $hasil = app(ActionRunner::class)->run($action, $actor, $input, (bool) $request->get('dry_run', false), $risikoMinimum);
        $keluaran = HasilTool::dariAction($hasil, $format);

        if ($keluaran->status !== 'ok' || $hasil->dryRun) {
            return $keluaran;
        }

        $audit = app(AuditLogger::class)->terakhirOlehToken($actor->agentTokenId, $action->key());

        return $keluaran->denganAudit(is_numeric($audit) ? (int) $audit : null);
    }

    protected function actor(): Actor
    {
        return AgentKonteks::saatIni()->actor ?? throw new AuthorizationException;
    }

    /**
     * Hanya parameter yang dikenal dan diisi, supaya kunci lain (mis. id draf milik orang) tidak ikut sampai ke Action.
     *
     * @param  list<string>  $kunci
     * @return array<string, mixed>
     */
    protected function ambil(Request $request, array $kunci): array
    {
        return array_filter(array_intersect_key($request->all(), array_flip($kunci)), fn (mixed $v): bool => $v !== null);
    }

    /** Penolakan bila `unit_id` (kosong = Pondok) di luar cakupan token; null = boleh. */
    protected function diUnit(Request $request): ?HasilTool
    {
        $unit = $request->get('unit_id');

        return AksesUnit::boleh($this->actor(), $unit === null ? null : (int) $unit) ? null
            : HasilTool::ditolak('izin', 'Unit penerbit di luar cakupan token. Isi unit_id dengan unit yang boleh diakses.');
    }

    /** Batas jumlah hasil baca (1..maks, bawaan). */
    protected function batas(Request $request, int $bawaan = 10, int $maks = 25): int
    {
        return max(1, min($maks, (int) ($request->get('limit') ?? $bawaan)));
    }
}
