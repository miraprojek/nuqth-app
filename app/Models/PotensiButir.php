<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use LogicException;

/**
 * Butir angket. `kode_dimensi` dan `kunci` RAHASIA: hanya dibaca mesin skor di server, tidak pernah dikirim ke peserta.
 *
 * @property int $id
 * @property int $instrumen_id
 * @property string $kode_butir
 * @property int $no_urut
 * @property string $teks
 * @property string $kode_dimensi
 * @property string $arah
 * @property list<array{id: string, teks: string}>|null $opsi
 * @property string|null $kunci
 * @property string|null $media_url
 * @property bool $aktif
 */
class PotensiButir extends Model
{
    use HasPembuat, SoftDeletes;

    protected $table = 'potensi_butir';

    protected $fillable = ['instrumen_id', 'kode_butir', 'no_urut', 'teks', 'kode_dimensi', 'arah', 'opsi', 'kunci', 'media_url', 'aktif'];

    /** Kunci jawaban tidak pernah ikut terserialisasi ke JSON/Livewire. */
    protected $hidden = ['kode_dimensi', 'kunci'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'instrumen_id' => 'integer',
            'no_urut' => 'integer',
            'opsi' => 'array',
            'aktif' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        // Kunci dimensi KM-001..KM-080 menentukan paritas skor (§A4), termasuk pada salinan milik unit.
        static::updating(function (PotensiButir $butir): void {
            if ($butir->isDirty(['kode_dimensi', 'kode_butir']) && self::terkunci((string) $butir->getOriginal('kode_butir'))) {
                throw new LogicException('Kode dimensi butir KM-001 sampai KM-080 tidak boleh diubah.');
            }
        });
    }

    public static function terkunci(string $kodeButir): bool
    {
        return preg_match('/^KM-(\d{3})$/', $kodeButir, $m) === 1 && (int) $m[1] >= 1 && (int) $m[1] <= 80;
    }

    /** @return BelongsTo<PotensiInstrumen, $this> */
    public function instrumen(): BelongsTo
    {
        return $this->belongsTo(PotensiInstrumen::class, 'instrumen_id')->withoutGlobalScopes(['unit']);
    }
}
