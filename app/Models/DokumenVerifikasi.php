<?php

namespace App\Models;

use App\Enums\JenisDokumenVerifikasi;
use App\Enums\StatusDokumenVerifikasi;
use App\Enums\TipeRombel;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Catatan QR verifikasi dokumen akademik (Tahap 12D-1, D-164). Hanya sidik isi + metadata publik; isi dokumen tidak disimpan.
 *
 * @property int $id
 * @property string $kode
 * @property JenisDokumenVerifikasi $jenis_dokumen
 * @property TipeRombel|null $jalur
 * @property int|null $unit_id
 * @property string $subjek_type
 * @property int $subjek_id
 * @property string|null $nomor_dokumen
 * @property string $periode_label
 * @property string $payload_hash
 * @property string $tanda_tangan
 * @property bool $final
 * @property StatusDokumenVerifikasi $status
 * @property int|null $diganti_oleh_id
 * @property array<string, string>|null $metadata_publik_json
 * @property int|null $diterbitkan_oleh
 * @property Carbon $diterbitkan_at
 * @property Carbon|null $dicabut_at
 * @property int|null $dicabut_oleh
 * @property string|null $alasan_cabut
 * @property-read Unit|null $unit
 * @property-read DokumenVerifikasi|null $penggantinya
 */
class DokumenVerifikasi extends Model
{
    use SoftDeletes, TerikatUnit;

    protected $table = 'dokumen_verifikasi';

    protected $fillable = [
        'kode', 'jenis_dokumen', 'jalur', 'unit_id', 'subjek_type', 'subjek_id', 'nomor_dokumen', 'periode_label',
        'payload_hash', 'tanda_tangan', 'final', 'status', 'diganti_oleh_id', 'metadata_publik_json',
        'diterbitkan_oleh', 'diterbitkan_at', 'dicabut_at', 'dicabut_oleh', 'alasan_cabut',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'jenis_dokumen' => JenisDokumenVerifikasi::class,
            'jalur' => TipeRombel::class,
            'status' => StatusDokumenVerifikasi::class,
            'final' => 'boolean',
            'metadata_publik_json' => 'array',
            'diterbitkan_at' => 'datetime',
            'dicabut_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /** @return BelongsTo<DokumenVerifikasi, $this> */
    public function penggantinya(): BelongsTo
    {
        return $this->belongsTo(self::class, 'diganti_oleh_id')->withoutGlobalScopes();
    }

    public function url(): string
    {
        return route('verifikasi.dokumen', ['kode' => $this->kode]);
    }
}
