<?php

namespace App\Models;

use App\Enums\SumberJurnal;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Jurnal double-entry (SPEC §7.6, §9). Tidak pernah diubah/dihapus setelah diposting: yang boleh berubah
 * hanya status `void` dan tautan ke jurnal pembaliknya. Dibuat hanya lewat App\Accounting\JurnalPoster.
 *
 * @property int $id
 * @property string $nomor
 * @property Carbon $tanggal
 * @property string $keterangan
 * @property SumberJurnal $sumber
 * @property string|null $sumber_type
 * @property int|null $sumber_id
 * @property int|null $unit_id
 * @property string $status posted|void
 * @property int|null $void_of_id
 * @property int|null $dibalik_oleh_id
 * @property int $total
 * @property int|null $dibuat_oleh
 * @property string $kanal
 * @property Carbon $created_at
 * @property-read Collection<int, JurnalBaris> $baris
 * @property-read Unit|null $unit
 * @property-read User|null $pembuat
 * @property-read Jurnal|null $asal
 * @property-read Jurnal|null $pembalik
 */
class Jurnal extends Model
{
    use HasPembuat, TerikatUnit;

    public const POSTED = 'posted';

    public const VOID = 'void';

    /** Kolom yang boleh berubah setelah posting. */
    private const BOLEH_BERUBAH = ['status', 'dibalik_oleh_id', 'updated_by', 'updated_at'];

    protected $table = 'jurnal';

    protected $fillable = ['nomor', 'tanggal', 'keterangan', 'sumber', 'sumber_type', 'sumber_id', 'unit_id', 'status', 'void_of_id', 'dibalik_oleh_id', 'total', 'dibuat_oleh', 'kanal'];

    protected function casts(): array
    {
        return ['tanggal' => 'date', 'sumber' => SumberJurnal::class, 'total' => 'integer'];
    }

    protected static function booted(): void
    {
        static::updating(function (Jurnal $jurnal): void {
            $terlarang = array_diff(array_keys($jurnal->getDirty()), self::BOLEH_BERUBAH);

            if ($terlarang !== []) {
                throw new LogicException('Jurnal terposting tidak boleh diubah ('.implode(', ', $terlarang).'). Gunakan pembatalan (void).');
            }
        });

        static::deleting(fn () => throw new LogicException('Jurnal tidak boleh dihapus. Gunakan pembatalan (void).'));
    }

    public static function termasukSemuaUnit(): bool
    {
        return true;
    }

    /** @return HasMany<JurnalBaris, $this> */
    public function baris(): HasMany
    {
        return $this->hasMany(JurnalBaris::class)->orderBy('urutan');
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class)->withoutGlobalScopes();
    }

    /** @return BelongsTo<User, $this> */
    public function pembuat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dibuat_oleh');
    }

    /** @return BelongsTo<Jurnal, $this> */
    public function asal(): BelongsTo
    {
        return $this->belongsTo(Jurnal::class, 'void_of_id')->withoutGlobalScopes();
    }

    /** @return BelongsTo<Jurnal, $this> */
    public function pembalik(): BelongsTo
    {
        return $this->belongsTo(Jurnal::class, 'dibalik_oleh_id')->withoutGlobalScopes();
    }

    public function isVoid(): bool
    {
        return $this->status === self::VOID;
    }
}
