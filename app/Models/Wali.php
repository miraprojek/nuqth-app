<?php

namespace App\Models;

use App\Enums\HubunganWali;
use App\Models\Concerns\HasPembuat;
use App\Support\AksesUnit;
use App\Support\Nik;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Wali santri: ayah, ibu, atau wali (SPEC §7.2). Satu wali dapat untuk beberapa santri.
 * Cakupan unit mengikuti santri yang diwalikan; wali tanpa santri terlihat semua staf berizin.
 *
 * @property int $id
 * @property int|null $user_id
 * @property string $nama
 * @property HubunganWali $hubungan
 * @property string|null $phone
 * @property string|null $email
 * @property string|null $nik
 * @property string|null $nik_hash
 * @property string|null $pekerjaan
 * @property string|null $pendidikan
 * @property string|null $penghasilan_range
 * @property string|null $alamat
 */
class Wali extends Model
{
    use HasPembuat, SoftDeletes;

    protected $table = 'wali';

    public const KOLOM = ['nama', 'hubungan', 'phone', 'email', 'pekerjaan', 'pendidikan', 'penghasilan_range', 'alamat'];

    protected $fillable = [...self::KOLOM, 'user_id', 'nik'];

    /** Rentang penghasilan per bulan (opsional, sensitif). */
    public const PILIHAN_PENGHASILAN = [
        '<1jt' => 'Kurang dari Rp1 juta',
        '1-3jt' => 'Rp1–3 juta',
        '3-5jt' => 'Rp3–5 juta',
        '5-10jt' => 'Rp5–10 juta',
        '>10jt' => 'Lebih dari Rp10 juta',
    ];

    protected $hidden = ['nik', 'nik_hash'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'hubungan' => HubunganWali::class,
            'nik' => 'encrypted',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Wali $wali): void {
            if ($wali->isDirty('nik')) {
                $wali->nik_hash = Nik::hash($wali->nik);
            }
        });

        static::addGlobalScope('unit', function (Builder $query): void {
            $ids = AksesUnit::idsTerbatasSaatIni();

            if ($ids === null) {
                return;
            }

            $query->where(function (Builder $q) use ($ids): void {
                $q->whereHas('santri', fn (Builder $s) => $s->whereIn('santri.unit_id', $ids))
                    ->orWhereDoesntHave('santri');
            });
        });
    }

    /** @return BelongsToMany<Santri, $this> */
    public function santri(): BelongsToMany
    {
        return $this->belongsToMany(Santri::class, 'santri_wali')
            ->withPivot(['hubungan', 'is_utama', 'boleh_terima_notif'])
            ->withTimestamps();
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
