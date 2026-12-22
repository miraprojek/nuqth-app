<?php

namespace App\Models;

use App\Enums\JenisBerkasAlumni;
use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use LogicException;

/**
 * Berkas digital alumni di disk privat (Tahap 12D-2), milik santri atau alumni historis tanpa data santri.
 *
 * @property int $id
 * @property int|null $santri_id
 * @property int|null $alumni_id
 * @property JenisBerkasAlumni $jenis
 * @property string $judul
 * @property string $path
 * @property string $nama_asli
 * @property string $mime
 * @property int $ukuran
 * @property string $sha256
 */
class AlumniBerkas extends Model
{
    use HasPembuat, SoftDeletes;

    protected $table = 'alumni_berkas';

    protected $fillable = ['santri_id', 'alumni_id', 'jenis', 'judul', 'path', 'nama_asli', 'mime', 'ukuran', 'sha256'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['jenis' => JenisBerkasAlumni::class, 'ukuran' => 'integer'];
    }

    protected static function booted(): void
    {
        static::saving(function (self $m): void {
            if ($m->santri_id === null && $m->alumni_id === null) {
                throw new LogicException('Pemilik (santri atau alumni) wajib diisi.');
            }
        });
    }

    /** @return BelongsTo<Santri, $this> */
    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class)->withoutGlobalScopes(['unit', 'kelas'])->withTrashed();
    }

    /** @return BelongsTo<Alumni, $this> */
    public function alumni(): BelongsTo
    {
        return $this->belongsTo(Alumni::class, 'alumni_id')->withTrashed();
    }
}
