<?php

namespace App\Models;

use App\Enums\SifatSurat;
use App\Enums\StatusLayanan;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Agenda surat masuk + disposisi.
 *
 * @property int $id
 * @property string $nomor_agenda
 * @property int|null $unit_id
 * @property string|null $nomor_surat
 * @property Carbon|null $tanggal_surat
 * @property Carbon $tanggal_terima
 * @property string $pengirim
 * @property string $perihal
 * @property SifatSurat $sifat
 * @property string|null $klasifikasi
 * @property string|null $ringkasan
 * @property string|null $berkas
 * @property StatusLayanan $status
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class SuratMasuk extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'surat_masuk';

    protected $fillable = ['nomor_agenda', 'unit_id', 'nomor_surat', 'tanggal_surat', 'tanggal_terima', 'pengirim', 'perihal', 'sifat', 'klasifikasi', 'ringkasan', 'berkas', 'status'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['tanggal_surat' => 'date', 'tanggal_terima' => 'date', 'sifat' => SifatSurat::class, 'status' => StatusLayanan::class];
    }

    public static function termasukSemuaUnit(): bool
    {
        return true;
    }

    /** @return HasMany<Disposisi, $this> */
    public function disposisi(): HasMany
    {
        return $this->hasMany(Disposisi::class, 'surat_masuk_id');
    }
}
