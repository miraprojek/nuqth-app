<?php

namespace App\Models;

use App\Enums\KejadianAmplop;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Rantai penjagaan amplop: hanya tambah.
 *
 * @property int $id
 * @property int $ujian_amplop_id
 * @property KejadianAmplop $kejadian
 * @property int|null $pegawai_id
 * @property int|null $jumlah_ljk
 * @property int|null $selisih
 * @property string|null $catatan
 * @property string|null $klien_uuid
 * @property Carbon $pada
 * @property int|null $created_by
 * @property-read UjianAmplop $amplop
 * @property-read Pegawai|null $pegawai
 */
class UjianAmplopLog extends Model
{
    protected $table = 'ujian_amplop_log';

    protected $fillable = ['ujian_amplop_id', 'kejadian', 'pegawai_id', 'jumlah_ljk', 'selisih', 'catatan', 'klien_uuid', 'pada', 'created_by'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kejadian' => KejadianAmplop::class,
            'jumlah_ljk' => 'integer',
            'selisih' => 'integer',
            'pada' => 'datetime',
        ];
    }

    /** @return BelongsTo<UjianAmplop, $this> */
    public function amplop(): BelongsTo
    {
        return $this->belongsTo(UjianAmplop::class, 'ujian_amplop_id');
    }

    /** @return BelongsTo<Pegawai, $this> */
    public function pegawai(): BelongsTo
    {
        return $this->belongsTo(Pegawai::class)->withoutGlobalScopes()->withTrashed();
    }

    public const UPDATED_AT = null;
}
