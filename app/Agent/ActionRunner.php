<?php

namespace App\Agent;

use App\Actions\Action;
use App\Events\ActionBerhasil;
use App\Support\FeatureFlags;
use App\Support\Integrasi\Webhook;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Pembungkus umum semua Action (SPEC §4.1). Urutan:
 * modul aktif → izin → validasi → keputusan risiko → (dry_run | antrean persetujuan | eksekusi + audit).
 *
 * `$risikoMinimum` (D-126) menaikkan risiko efektif untuk pemanggilan tertentu, mis. tool MCP `pesan_kirim` ke > 10
 * penerima atau ke wali menjadi R2 walau Action-nya R1. Risiko efektif = maks(risiko Action, risiko minimum).
 *
 * Penolakan izin/validasi dilempar sebagai exception standar Laravel; penolakan
 * karena risiko atau modul mati dikembalikan sebagai ActionResult `rejected`.
 */
final class ActionRunner
{
    public function __construct(
        private readonly RiskPolicy $policy,
        private readonly ApprovalQueue $approvals,
        private readonly FeatureFlags $features,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function run(Action $action, Actor $actor, array $input = [], bool $dryRun = false, ?Risk $risikoMinimum = null): ActionResult
    {
        // Actor yang berjalan menentukan created_by/updated_by dan cakupan unit (ActorContext).
        return ActorContext::run($actor, fn (): ActionResult => $this->runAs($action, $actor, $input, $dryRun, $risikoMinimum));
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function runAs(Action $action, Actor $actor, array $input, bool $dryRun, ?Risk $risikoMinimum): ActionResult
    {
        $feature = $action->feature();

        if ($feature !== null && ! $this->features->enabled($feature)) {
            return ActionResult::rejected("Modul \"{$feature}\" sedang tidak aktif.");
        }

        $input = $action->prepare($input);

        if (! $action->authorize($actor, $input)) {
            throw new AuthorizationException('Anda tidak memiliki izin untuk tindakan ini.');
        }

        $validated = $this->validate($action, $input);

        $risiko = $risikoMinimum !== null && $risikoMinimum->level() > $action->risk()->level() ? $risikoMinimum : $action->risk();

        return match ($this->policy->decide($risiko, $actor)) {
            Decision::Reject => ActionResult::rejected(
                "Tindakan \"{$action->title()}\" ({$risiko->label()}) tidak tersedia untuk AI agent.",
            ),
            Decision::RequireApproval => $dryRun
                ? $this->dryRun($action, $actor, $validated)
                : $this->ajukan($action, $actor, $validated, $risiko),
            Decision::Execute => $dryRun
                ? $this->dryRun($action, $actor, $validated)
                : $this->execute($action, $actor, $validated),
        };
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function validate(Action $action, array $input): array
    {
        $rules = $action->rules($input);

        if ($rules === []) {
            return $input;
        }

        return Validator::make($input, $rules)->validate();
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function execute(Action $action, Actor $actor, array $input): ActionResult
    {
        $result = DB::transaction(function () use ($action, $actor, $input): ActionResult {
            $result = $action->handle($actor, $input);

            if ($action->risk()->writes() && $result->isOk() && ! $result->changedNothing()) {
                $this->audit->record($action, $actor, $result, $input);
            }

            return $result;
        });

        // Setelah transaksi selesai: lupakan cache turunan (penanda kerja, ringkasan dasbor — D-104).
        if ($action->risk()->writes() && $result->isOk() && ! $result->changedNothing()) {
            ActionBerhasil::dispatch($action->key(), $actor, $result);
        }

        return $result;
    }

    /**
     * Masukkan ke antrean persetujuan; bila benar-benar tertunda, pancarkan webhook `agent_action.pending` (D-123).
     *
     * @param  array<string, mixed>  $input
     */
    private function ajukan(Action $action, Actor $actor, array $input, Risk $risiko): ActionResult
    {
        $hasil = $this->approvals->submit($action, $actor, $input, $risiko);

        if ($hasil->status === ResultStatus::PendingApproval) {
            Webhook::pancarkan('agent_action.pending', [
                'aksi' => $action->key(), 'judul' => $action->title(), 'risiko' => $risiko->name, 'kanal' => $actor->channel->value,
            ]);
        }

        return $hasil;
    }

    /**
     * Jalankan Action lalu batalkan semua perubahan DB; tidak ada audit (docs/DECISIONS.md D-010).
     *
     * @param  array<string, mixed>  $input
     */
    private function dryRun(Action $action, Actor $actor, array $input): ActionResult
    {
        DB::beginTransaction();

        try {
            $result = $action->handle($actor, $input);
        } catch (Throwable $e) {
            DB::rollBack();

            throw $e;
        }

        DB::rollBack();

        return $result->asDryRun();
    }
}
