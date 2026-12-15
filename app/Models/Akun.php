<?php

namespace App\Models;

use App\Enums\TipeAkun;
use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Bagan akun (COA) entitas nonlaba ISAK 35 (SPEC §7.6). Akun header hanya pengelompok (tidak diposting).
 * `kode_sistem` menandai akun yang dipakai posting rules (mis. `piutang_santri`).
 *
 * @property int $id
 * @property string $kode
 * @property string $nama
 * @property TipeAkun $tipe
 * @property string $normal_balance debit|kredit
 * @property int|null $parent_id
 * @property bool $is_header
 * @property bool $is_kas_bank
 * @property string|null $jenis_kas tunai|bank
 * @property string|null $kelompok_arus_kas
 * @property string|null $kode_sistem
 * @property bool $is_aktif
 * @property string|null $keterangan
 * @property-read Akun|null $induk
 */
class Akun extends Model
{
    use HasPembuat, SoftDeletes;

    protected $table = 'akun';

    protected $fillable = ['kode', 'nama', 'tipe', 'normal_balance', 'parent_id', 'is_header', 'is_kas_bank', 'jenis_kas', 'kelompok_arus_kas', 'kode_sistem', 'is_aktif', 'keterangan'];

    protected function casts(): array
    {
        return ['tipe' => TipeAkun::class, 'is_header' => 'boolean', 'is_kas_bank' => 'boolean', 'is_aktif' => 'boolean'];
    }

    /** @return BelongsTo<Akun, $this> */
    public function induk(): BelongsTo
    {
        return $this->belongsTo(Akun::class, 'parent_id');
    }

    /** @return HasMany<JurnalBaris, $this> */
    public function baris(): HasMany
    {
        return $this->hasMany(JurnalBaris::class);
    }

    public function label(): string
    {
        return "{$this->kode} — {$this->nama}";
    }

    public function normalDebit(): bool
    {
        return $this->normal_balance === 'debit';
    }
}
