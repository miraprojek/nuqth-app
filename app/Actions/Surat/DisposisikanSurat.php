<?php

namespace App\Actions\Surat;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusLayanan;
use App\Models\Disposisi;
use App\Models\SuratMasuk;
use App\Models\User;
use App\Support\Notifikasi\Notifikasi;
use App\Support\Notifikasi\Penerima;

/** Disposisi surat masuk ke satu/lebih pengguna + notifikasi in-app. R1. Input: surat_masuk_id, kepada[] (user id), instruksi, batas_waktu? */
final class DisposisikanSurat extends Action
{
    use CakupanUnit;

    public function __construct(private readonly Notifikasi $notifikasi) {}

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Disposisi surat';
    }

    public function permission(): string
    {
        return 'surat.disposisi';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return $actor->userId !== null && parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, SuratMasuk::class, self::id($input, 'surat_masuk_id'));
    }

    public function rules(array $input): array
    {
        return [
            'surat_masuk_id' => ['required', 'integer', 'exists:surat_masuk,id'],
            'kepada' => ['required', 'array', 'min:1', 'max:20'],
            'kepada.*' => ['integer', 'distinct', 'exists:users,id'],
            'instruksi' => ['required', 'string', 'max:500'],
            'batas_waktu' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $surat = SuratMasuk::query()->withoutGlobalScopes(['unit'])->lockForUpdate()->findOrFail((int) $input['surat_masuk_id']);
        $ids = [];

        foreach ($input['kepada'] as $uid) {
            $ids[] = Disposisi::query()->create(['surat_masuk_id' => $surat->id, 'dari_user_id' => $actor->userId, 'kepada_user_id' => (int) $uid,
                'instruksi' => $input['instruksi'], 'batas_waktu' => $input['batas_waktu'] ?? null, 'status' => StatusLayanan::Baru])->id;
        }

        $sebelum = $surat->status->value;
        $surat->forceFill(['status' => StatusLayanan::Didisposisi])->save();
        $penerima = User::query()->whereIn('id', $input['kepada'])->get()->map(fn (User $u): Penerima => Penerima::user($u))->all();
        $this->notifikasi->kirim('persetujuan_internal', $penerima, ['jenis' => 'disposisi surat', 'judul' => "{$surat->nomor_agenda} — {$surat->perihal}"],
            ['kanal' => ['inapp', 'push'], 'subjek' => 'Disposisi surat']);

        return ActionResult::ok(data: ['disposisi_ids' => $ids], subject: $surat, before: ['status' => $sebelum],
            after: ['status' => 'didisposisi', 'kepada' => array_map('intval', $input['kepada'])], message: 'Disposisi dikirim ke '.count($ids).' orang.');
    }
}
