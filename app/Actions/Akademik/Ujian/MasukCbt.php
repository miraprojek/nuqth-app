<?php

namespace App\Actions\Akademik\Ujian;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\ModeUjian;
use App\Enums\StatusPeserta;
use App\Enums\StatusUjian;
use App\Models\Santri;
use App\Models\Ujian;
use App\Models\UjianKejadian;
use App\Models\UjianPeserta;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Masuk CBT tanpa akun santri (D-060): NIS + kode akses pribadi + token ujian dari pengawas.
 * Satu peserta terkunci ke satu sesi perangkat (`sesi_id`); pindah perangkat butuh reset pengawas.
 * Saat pertama masuk: waktu mulai, batas waktu, dan urutan acak soal/opsi ditetapkan. R1.
 */
final class MasukCbt extends Action
{
    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Masuk CBT';
    }

    /** Terbuka untuk publik; kredensial diperiksa di handle(). */
    public function authorize(Actor $actor, array $input): bool
    {
        return $actor->userId === null && ! $actor->isAgent();
    }

    public function prepare(array $input): array
    {
        foreach (['nis', 'kode_akses', 'token'] as $k) {
            if (isset($input[$k]) && is_string($input[$k])) {
                $input[$k] = strtoupper(trim($input[$k]));
            }
        }

        return $input;
    }

    public function rules(array $input): array
    {
        return [
            'nis' => ['required', 'string', 'max:30'],
            'kode_akses' => ['required', 'string', 'max:20'],
            'token' => ['required', 'string', 'max:20'],
            'sesi_id' => ['required', 'string', 'max:100'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $gagal = fn (): ValidationException => ValidationException::withMessages(['nis' => 'NIS, kode akses, atau token tidak cocok.']);
        $santriIds = Santri::query()->withoutGlobalScopes()->where('nis', $input['nis'])->pluck('id');

        if ($santriIds->isEmpty()) {
            throw $gagal();
        }

        $ujianIds = Ujian::query()->withoutGlobalScopes()
            ->where('status', StatusUjian::Terbit->value)
            ->where('mode', ModeUjian::Cbt->value)
            ->where('token', $input['token'])
            ->pluck('id');

        $peserta = UjianPeserta::query()->whereIn('ujian_id', $ujianIds)->whereIn('santri_id', $santriIds)->get()
            ->first(fn (UjianPeserta $p): bool => hash_equals((string) $p->kode_akses, (string) $input['kode_akses']));

        if ($peserta === null) {
            throw $gagal();
        }

        $ujian = Ujian::query()->withoutGlobalScopes()->findOrFail($peserta->ujian_id);
        $sekarang = now();

        if (! $ujian->sedangDibuka($sekarang)) {
            throw ValidationException::withMessages(['token' => $ujian->mulai !== null && $sekarang->lt($ujian->mulai)
                ? 'Ujian belum dimulai. Dibuka '.$ujian->mulai->translatedFormat('d M Y H:i').'.'
                : 'Jendela waktu ujian sudah ditutup.']);
        }

        if ($peserta->status === StatusPeserta::Selesai) {
            throw ValidationException::withMessages(['nis' => 'Anda sudah menyelesaikan ujian ini.']);
        }

        if ($peserta->sesi_id !== null && ! hash_equals($peserta->sesi_id, (string) $input['sesi_id'])) {
            throw ValidationException::withMessages(['nis' => 'Peserta sedang aktif di perangkat lain. Minta pengawas mereset login.']);
        }

        $baru = $peserta->status === StatusPeserta::Belum;

        if ($baru) {
            $batas = $sekarang->copy()->addMinutes($ujian->durasi_menit);

            if ($ujian->selesai !== null && $batas->gt($ujian->selesai)) {
                $batas = Carbon::parse($ujian->selesai);
            }

            $butir = $ujian->butir()->with('soal.opsi')->get();
            $urutan = $butir->pluck('soal_id')->map(fn ($id): int => (int) $id)->all();

            if ($ujian->acak_soal) {
                shuffle($urutan);
            }

            $opsi = [];

            foreach ($butir as $b) {
                $ids = $b->soal->opsi->pluck('id')->map(fn ($id): int => (int) $id)->all();

                if ($ids !== []) {
                    if ($ujian->acak_opsi) {
                        shuffle($ids);
                    }

                    $opsi[(int) $b->soal_id] = $ids;
                }
            }

            $peserta->fill([
                'status' => StatusPeserta::Mengerjakan,
                'mulai_pada' => $sekarang,
                'batas_pada' => $batas,
                'urutan_soal' => $urutan,
                'urutan_opsi' => $opsi,
            ]);
        }

        $peserta->fill(['sesi_id' => (string) $input['sesi_id'], 'ip' => $actor->ip])->save();
        UjianKejadian::query()->create(['ujian_peserta_id' => $peserta->id, 'jenis' => 'masuk', 'pada' => $sekarang]);

        return ActionResult::ok(
            data: ['peserta_id' => $peserta->id, 'ujian_id' => $ujian->id],
            subject: $peserta,
            before: $baru ? ['status' => StatusPeserta::Belum->value] : [],
            after: ['status' => $peserta->status->value, 'masuk' => $sekarang->toDateTimeString()],
            message: 'Selamat mengerjakan.',
        );
    }
}
