<?php

namespace App\Actions\Cbt;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\SoalGambar;
use App\Support\Publik\OlahGambar;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/** Menyimpan gambar soal di disk privat. Gambar dikode ulang ke WebP (metadata & muatan tersembunyi hilang). R1. */
final class UnggahGambarSoal extends Action
{
    use KelolaBank;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Unggah gambar soal';
    }

    public function permission(): string
    {
        return 'bank_soal.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehBank($actor, $input);
    }

    public function rules(array $input): array
    {
        return ['bank_soal_id' => ['required', 'integer', self::bankAda()], 'berkas_gambar' => ['required', 'file', 'mimetypes:image/jpeg,image/png,image/webp', 'max:5120']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $bank = self::bankTerbuka((int) $input['bank_soal_id']);
        /** @var UploadedFile $berkas */
        $berkas = $input['berkas_gambar'];

        try {
            $isi = OlahGambar::webp(OlahGambar::ubah(OlahGambar::muat($berkas->getRealPath()), 1200, null), 85);
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['berkas_gambar' => $e->getMessage()]);
        }

        $path = "cbt/soal/{$bank->id}/".Str::ulid()->toBase32().'.webp';
        Storage::disk(SoalGambar::DISK)->put($path, $isi);
        $gambar = $bank->gambar()->create(['path' => $path, 'mime' => 'image/webp', 'ukuran' => strlen($isi), 'created_by' => $actor->userId]);

        return ActionResult::ok(data: ['id' => $gambar->id], subject: $gambar, before: [], after: ['bank_soal_id' => $bank->id, 'ukuran' => strlen($isi)], message: 'Gambar tersimpan.');
    }
}
