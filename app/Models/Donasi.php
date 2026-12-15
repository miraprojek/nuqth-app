<?php

namespace App\Models;

use App\Enums\Dana;
use App\Enums\StatusDokumen;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Donasi/infak yang diterima (kwitansi donasi), terikat bila untuk kampanye berpembatasan.
 *
 * @property int $id
 * @property string $nomor
 * @property int|null $kampanye_donasi_id
 * @property int|null $unit_id
 * @property Carbon $tanggal
 * @property string $nama_donatur
 * @property string|null $kontak
 * @property bool $anonim
 * @property int $jumlah
 * @property Dana $dana
 * @property string $jenis
 * @property int $akun_kas_id
 * @property string|null $keterangan
 * @property StatusDokumen $status
 * @property int|null $jurnal_id
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Donasi extends Model
{
    use HasPembuat, TerikatUnit;

    protected $table = 'donasi';

    protected $fillable = ['nomor', 'kampanye_donasi_id', 'unit_id', 'tanggal', 'nama_donatur', 'kontak', 'anonim', 'jumlah', 'dana', 'jenis', 'akun_kas_id', 'keterangan', 'status', 'jurnal_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['tanggal' => 'date', 'jumlah' => 'integer', 'anonim' => 'boolean', 'dana' => Dana::class, 'status' => StatusDokumen::class];
    }

    public static function termasukSemuaUnit(): bool
    {
        return true;
    }

    /** @return BelongsTo<KampanyeDonasi, $this> */
    public function kampanye(): BelongsTo
    {
        return $this->belongsTo(KampanyeDonasi::class, 'kampanye_donasi_id');
    }

    /** @return BelongsTo<Akun, $this> */
    public function akunKas(): BelongsTo
    {
        return $this->belongsTo(Akun::class, 'akun_kas_id')->withTrashed();
    }
}
