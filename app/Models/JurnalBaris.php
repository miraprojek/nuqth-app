<?php

namespace App\Models;

use App\Enums\Dana;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Baris jurnal: satu sisi (debit ATAU kredit), rupiah bulat, per unit & dana (SPEC §7.6). Tidak dapat diubah.
 *
 * @property int $id
 * @property int $jurnal_id
 * @property int $akun_id
 * @property int $debit
 * @property int $kredit
 * @property int|null $unit_id
 * @property Dana $dana
 * @property string|null $keterangan
 * @property int|null $santri_id
 * @property int $urutan
 * @property-read Akun $akun
 * @property-read Jurnal $jurnal
 */
class JurnalBaris extends Model
{
    public $timestamps = false;

    protected $table = 'jurnal_baris';

    protected $fillable = ['jurnal_id', 'akun_id', 'debit', 'kredit', 'unit_id', 'dana', 'keterangan', 'santri_id', 'urutan'];

    protected function casts(): array
    {
        return ['debit' => 'integer', 'kredit' => 'integer', 'dana' => Dana::class, 'urutan' => 'integer'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Baris jurnal tidak boleh diubah.'));
        static::deleting(fn () => throw new LogicException('Baris jurnal tidak boleh dihapus.'));
    }

    /** @return BelongsTo<Akun, $this> */
    public function akun(): BelongsTo
    {
        return $this->belongsTo(Akun::class)->withTrashed();
    }

    /** @return BelongsTo<Jurnal, $this> */
    public function jurnal(): BelongsTo
    {
        return $this->belongsTo(Jurnal::class)->withoutGlobalScopes();
    }
}
