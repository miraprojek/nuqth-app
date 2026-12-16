<?php

namespace App\Actions\Cms;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\Berita;
use App\Models\GaleriFoto;
use App\Models\GaleriPondok;
use App\Support\Publik\OlahGambar;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use RuntimeException;

/**
 * Membuat varian WebP (besar, detail, kartu, kartu2x, mini) + warna dominan dari foto asli (D-117). Hanya sistem
 * (dipanggil job OlahVarianGaleri). Berkas ber-hash; varian lama dihapus setelah varian baru tersimpan. R1.
 *
 * Input: jenis (galeri|foto|berita), id
 */
final class OlahVarianFoto extends Action
{
    public const MODEL = ['galeri' => GaleriPondok::class, 'foto' => GaleriFoto::class, 'berita' => Berita::class];

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Olah varian foto publik';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return $actor->isSystem();
    }

    public function rules(array $input): array
    {
        return [
            'jenis' => ['required', Rule::in(array_keys(self::MODEL))],
            'id' => ['required', 'integer', 'min:1'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        /** @var class-string<GaleriPondok|GaleriFoto|Berita> $kelas */
        $kelas = self::MODEL[$input['jenis']];
        /** @var GaleriPondok|GaleriFoto|Berita|null $model */
        $model = $kelas::query()->find((int) $input['id']);

        if ($model === null || blank($model->foto_asli)) {
            return ActionResult::rejected('Foto asli tidak ditemukan.');
        }

        $disk = Storage::disk('public');
        $asli = (string) $model->foto_asli;

        if (! $disk->exists($asli)) {
            return ActionResult::rejected('Berkas foto asli hilang dari penyimpanan.');
        }

        try {
            $src = OlahGambar::muat($disk->path($asli));
        } catch (RuntimeException $e) {
            return ActionResult::rejected($e->getMessage());
        }

        $folder = 'galeri/varian/'.$input['jenis'].'/'.$model->getKey();
        $hash = substr(sha1($asli.'|'.$disk->lastModified($asli)), 0, 10);
        $lama = array_filter(array_map(fn (string $k): mixed => $model->getAttribute($k), GaleriPondok::KOLOM_VARIAN));
        $baru = [];

        foreach (OlahGambar::VARIAN as $varian => [$lebar, $tinggi, $mutu]) {
            $img = OlahGambar::ubah($src, $lebar, $tinggi);
            $path = "{$folder}/{$hash}-{$varian}.webp";
            $disk->put($path, OlahGambar::webp($img, $mutu), 'public');
            $baru['foto_'.$varian] = $path;
        }

        $data = [...$baru, 'warna_dominan' => OlahGambar::warnaDominan($src), 'lebar' => min(imagesx($src), 65535), 'tinggi' => min(imagesy($src), 65535)];
        // Tanpa event model: hanya kolom teknis varian (created_by/updated_by tetap milik penyunting).
        $kelas::query()->whereKey($model->getKey())->update($data);

        foreach ($lama as $path) {
            if (is_string($path) && ! in_array($path, $baru, true) && Str::startsWith($path, 'galeri/varian/')) {
                $disk->delete($path);
            }
        }

        /** @var Model $model */
        return ActionResult::ok(data: $baru, subject: $model, before: [], after: ['varian' => count($baru), 'warna_dominan' => $data['warna_dominan']],
            message: 'Varian foto dibuat.');
    }
}
