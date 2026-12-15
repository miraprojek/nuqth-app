<?php

namespace App\Models;

use App\Enums\KondisiBarang;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Barang inventaris per ruang.
 *
 * @property int $id
 * @property int|null $unit_id
 * @property int|null $ruang_id
 * @property string $kode
 * @property string $nama
 * @property string|null $kategori
 * @property string|null $merek
 * @property int $jumlah
 * @property KondisiBarang $kondisi
 * @property Carbon|null $tanggal_perolehan
 * @property int|null $nilai_perolehan
 * @property int|null $aset_tetap_id
 * @property bool $bisa_dipinjam
 * @property string|null $catatan
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Inventaris extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'inventaris';

    protected $fillable = ['unit_id', 'ruang_id', 'kode', 'nama', 'kategori', 'merek', 'jumlah', 'kondisi', 'tanggal_perolehan', 'nilai_perolehan', 'aset_tetap_id', 'bisa_dipinjam', 'catatan'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['jumlah' => 'integer', 'kondisi' => KondisiBarang::class, 'tanggal_perolehan' => 'date', 'nilai_perolehan' => 'integer', 'bisa_dipinjam' => 'boolean'];
    }

    public static function termasukSemuaUnit(): bool
    {
        return true;
    }

    /** @return BelongsTo<Ruang, $this> */
    public function ruang(): BelongsTo
    {
        return $this->belongsTo(Ruang::class, 'ruang_id');
    }
}
