<?php

namespace App\Actions\Surat;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\SifatSurat;
use App\Enums\StatusLayanan;
use App\Models\Disposisi;
use App\Models\Pegawai;
use App\Models\PenugasanPengurus;
use App\Models\SuratMasuk;
use App\Models\User;
use App\Support\Masker;
use App\Support\Notifikasi\Notifikasi;
use App\Support\Notifikasi\Penerima;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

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
        $induk = self::id($input, 'induk_id');

        if ($actor->userId === null) {
            return false;
        }

        // Penerima meneruskan disposisinya sendiri tanpa izin tambahan; selain itu hanya pemegang hak disposisi di unitnya.
        return $induk !== null
            ? Disposisi::query()->whereKey($induk)->where('kepada_user_id', $actor->userId)->where('surat_masuk_id', self::id($input, 'surat_masuk_id'))->exists()
            : parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, SuratMasuk::class, self::id($input, 'surat_masuk_id'));
    }

    public function rules(array $input): array
    {
        return [
            'surat_masuk_id' => ['required', 'integer', 'exists:surat_masuk,id'],
            'induk_id' => ['nullable', 'integer', Rule::exists('disposisi', 'id')],
            'kepada' => ['required_without:divisi_id', 'array', 'min:1', 'max:20'],
            'kepada.*' => ['integer', 'distinct', Rule::exists('users', 'id')->where('status', User::STATUS_AKTIF)],
            'divisi_id' => ['nullable', 'integer', Rule::exists('divisi', 'id')->whereNull('deleted_at')],
            'instruksi' => ['required', 'string', 'max:500'],
            'batas_waktu' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
        ];
    }

    /** Catatan pada surat rahasia tidak ikut tertulis di audit. */
    public function auditInput(array $input): array
    {
        return SuratMasuk::query()->withoutGlobalScope('unit')->whereKey(self::id($input, 'surat_masuk_id'))->value('sifat') === SifatSurat::Rahasia ? [...$input, 'instruksi' => Masker::HIDDEN] : $input;
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $surat = SuratMasuk::query()->withoutGlobalScopes(['unit'])->lockForUpdate()->findOrFail((int) $input['surat_masuk_id']);
        $induk = isset($input['induk_id']) ? Disposisi::query()->lockForUpdate()->findOrFail((int) $input['induk_id']) : null;

        if ($induk?->status === StatusLayanan::Selesai) {
            return ActionResult::rejected('Disposisi ini sudah selesai, jadi tidak bisa diteruskan.');
        }

        $kepada = array_values(array_unique(array_map('intval', $input['kepada'] ?? [])));
        $divisiId = self::id($input, 'divisi_id');

        if ($divisiId !== null) {
            $kepada = array_values(array_unique([...$kepada, $this->pejabatDivisi($divisiId)]));
        }

        if ($induk !== null && (in_array($actor->userId, $kepada, true) || Pegawai::query()->withoutGlobalScopes()->whereIn('user_id', $kepada)->whereNull('deleted_at')->distinct()->count('user_id') !== count($kepada))) {
            throw ValidationException::withMessages(['kepada' => 'Disposisi hanya bisa diteruskan ke pegawai lain.']);
        }

        $ids = [];

        foreach ($kepada as $uid) {
            $ids[] = Disposisi::query()->create(['surat_masuk_id' => $surat->id, 'induk_id' => $induk?->id, 'divisi_id' => $divisiId, 'dari_user_id' => $actor->userId, 'kepada_user_id' => $uid,
                'instruksi' => $input['instruksi'], 'batas_waktu' => $input['batas_waktu'] ?? null, 'status' => StatusLayanan::Baru])->id;
        }

        $sebelum = $surat->status->value;
        $surat->forceFill(['status' => StatusLayanan::Didisposisi])->save();
        $induk?->forceFill(['status' => StatusLayanan::Diproses])->save();
        $penerima = User::query()->whereIn('id', $kepada)->get()->map(fn (User $u): Penerima => Penerima::user($u))->all();
        $this->notifikasi->kirim('persetujuan_internal', $penerima, ['jenis' => 'disposisi surat', 'judul' => $surat->nomor_agenda.' — '.($surat->sifat === SifatSurat::Rahasia ? 'surat rahasia' : $surat->perihal)],
            ['kanal' => ['inapp', 'push'], 'subjek' => 'Disposisi surat']);

        return ActionResult::ok(data: ['disposisi_ids' => $ids], subject: $surat, before: ['status' => $sebelum],
            after: ['status' => 'didisposisi', 'kepada' => $kepada, 'induk_id' => $induk?->id], message: 'Disposisi dikirim ke '.count($ids).' orang.');
    }

    /** Pejabat teratas divisi yang jabatannya terisi dan punya akun aktif. */
    private function pejabatDivisi(int $divisiId): int
    {
        $uid = PenugasanPengurus::query()->withoutGlobalScope('unit')->berlaku()
            ->join('struktur_organisasi', 'struktur_organisasi.id', '=', 'penugasan_pengurus.struktur_organisasi_id')->join('pegawai', 'pegawai.id', '=', 'penugasan_pengurus.pegawai_id')
            ->join('users', 'users.id', '=', 'pegawai.user_id')->where('users.status', User::STATUS_AKTIF)->where('struktur_organisasi.divisi_id', $divisiId)
            ->orderBy('struktur_organisasi.urutan')->orderBy('struktur_organisasi.id')->orderBy('penugasan_pengurus.id')->value('pegawai.user_id');

        return $uid === null ? throw ValidationException::withMessages(['divisi_id' => 'Divisi ini belum punya pejabat aktif. Pilih orangnya langsung.']) : (int) $uid;
    }
}
