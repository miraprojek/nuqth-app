<?php

namespace App\Models;

use App\Enums\JenisKelamin;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Ruang yang dipakai sebuah event ujian: denah baris × kolom dan kekhususan jenis kelamin.
 *
 * @property int $id
 * @property int $ujian_event_id
 * @property int $ruang_id
 * @property int $baris
 * @property int $kolom
 * @property JenisKelamin|null $jk_khusus
 * @property bool $jk_otomatis L/P hasil Smart Seating; boleh dihitung ulang (Tahap 12C-2)
 * @property int $urutan
 * @property-read Ruang $ruang
 */
class UjianRuangEvent extends Model
{
    protected $table = 'ujian_ruang_event';

    protected $fillable = ['ujian_event_id', 'ruang_id', 'baris', 'kolom', 'jk_khusus', 'jk_otomatis', 'urutan'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['baris' => 'integer', 'kolom' => 'integer', 'jk_khusus' => JenisKelamin::class, 'jk_otomatis' => 'boolean', 'urutan' => 'integer'];
    }

    /** @return BelongsTo<Ruang, $this> */
    public function ruang(): BelongsTo
    {
        return $this->belongsTo(Ruang::class)->withoutGlobalScopes()->withTrashed();
    }

    public function kapasitas(): int
    {
        return $this->baris * $this->kolom;
    }
}
