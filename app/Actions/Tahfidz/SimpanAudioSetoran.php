<?php

namespace App\Actions\Tahfidz;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\SetoranAudio;
use App\Models\SetoranHafalan;
use App\Support\Tahfidz\AksesAudio;
use App\Support\Tahfidz\BerkasAudio;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Menyimpan atau mengganti rekaman satu setoran (D-201). Rekaman lama di-soft-delete dan berkasnya disimpan. R1.
 *
 * Input: setoran_id, path (hasil `BerkasAudio::simpanUnggahan()`), durasi_detik?.
 */
final class SimpanAudioSetoran extends Action
{
    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Simpan rekaman setoran';
    }

    public function permission(): string
    {
        return 'tahfidz.rekam';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        $s = SetoranHafalan::query()->withoutGlobalScopes(['unit', 'kelas'])->find(self::id($input, 'setoran_id'));

        return ! $actor->isAgent() && parent::authorize($actor, $input) && ($s === null || AksesAudio::bolehRekam($actor, $s));
    }

    public function rules(array $input): array
    {
        return [
            'setoran_id' => ['required', 'integer', 'exists:setoran_hafalan,id,deleted_at,NULL'],
            'path' => ['required', 'string', 'max:255'],
            'durasi_detik' => ['nullable', 'integer', 'min:0'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        // Kunci baris setoran: dua perekam bersamaan tidak menghasilkan dua rekaman aktif.
        $s = SetoranHafalan::query()->withoutGlobalScopes(['unit', 'kelas'])->lockForUpdate()->findOrFail((int) $input['setoran_id']);
        $path = (string) $input['path'];

        if (SetoranAudio::query()->withoutGlobalScope('unit')->withTrashed()->where('path', $path)->exists()) {
            throw ValidationException::withMessages(['path' => 'Berkas ini sudah dipakai rekaman lain.']);
        }

        $b = BerkasAudio::periksa($path, isset($input['durasi_detik']) ? (int) $input['durasi_detik'] : null);
        DB::afterRollBack(fn () => Storage::disk('local')->delete($path));
        $lama = SetoranAudio::query()->withoutGlobalScope('unit')->where('setoran_hafalan_id', $s->id)->get();
        $lama->each(function (SetoranAudio $a): void {
            $a->update(['alasan_hapus' => 'Diganti rekaman baru']);
            $a->delete();
        });

        $baru = SetoranAudio::query()->create([
            'setoran_hafalan_id' => $s->id, 'unit_id' => $s->unit_id, 'path' => $path, 'mime' => $b['mime'], 'ukuran' => $b['ukuran'],
            'durasi_detik' => $b['durasi'], 'sha256' => $b['sha256'], 'direkam_oleh' => $actor->userId, 'direkam_at' => now(),
        ]);

        return ActionResult::ok(
            data: ['id' => $baru->id, 'diganti' => $lama->isNotEmpty()],
            subject: $baru,
            before: $lama->isEmpty() ? [] : ['audio_id' => $lama->last()?->id, 'sha256' => $lama->last()?->sha256],
            after: ['setoran_id' => $s->id, 'mime' => $b['mime'], 'ukuran' => $b['ukuran'], 'durasi_detik' => $b['durasi'], 'sha256' => $b['sha256']],
            message: $lama->isEmpty() ? 'Rekaman setoran tersimpan.' : 'Rekaman setoran diganti.',
        );
    }
}
