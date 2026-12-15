<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Artikel basis pengetahuan Pusat Bantuan (sumber jawaban AI).
 *
 * @property int $id
 * @property string $judul
 * @property string $slug
 * @property string $kategori
 * @property string $isi
 * @property string|null $kata_kunci
 * @property bool $terbit
 * @property int $dilihat
 * @property int $membantu
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class KbArtikel extends Model
{
    use HasPembuat, SoftDeletes;

    protected $table = 'kb_artikel';

    protected $fillable = ['judul', 'slug', 'kategori', 'isi', 'kata_kunci', 'terbit', 'dilihat', 'membantu'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['terbit' => 'boolean', 'dilihat' => 'integer', 'membantu' => 'integer'];
    }
}
