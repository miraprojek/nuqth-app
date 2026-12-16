<?php

namespace App\Models;

use App\Enums\KanalNotifikasi;
use App\Enums\PrioritasNotifikasi;
use App\Enums\StatusOutbox;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Satu pesan keluar per penerima per kanal (SPEC §10.2). Diproses PengirimOutbox: retry eksponensial, jam tenang, rate limit.
 *
 * @property int $id
 * @property string $jenis
 * @property KanalNotifikasi $kanal
 * @property string $jalur
 * @property string $tujuan
 * @property int|null $tujuan_user_id
 * @property string|null $penerima_nama
 * @property string|null $subjek
 * @property string $isi
 * @property string|null $tautan
 * @property PrioritasNotifikasi $prioritas
 * @property StatusOutbox $status
 * @property int $percobaan
 * @property Carbon $jadwal_kirim
 * @property Carbon|null $terkirim_pada
 * @property Carbon|null $diambil_pada
 * @property int|null $diambil_token_id
 * @property string|null $error
 * @property bool $mode_uji
 * @property string|null $tujuan_asli
 * @property bool $ditunda_jam_tenang
 * @property int|null $wa_device_id
 * @property string|null $ref_penyedia
 * @property string|null $kunci_unik
 * @property string|null $bundel_kunci
 * @property string|null $sumber_type
 * @property int|null $sumber_id
 * @property int|null $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class NotifikasiOutbox extends Model
{
    protected $table = 'notifications_outbox';

    protected $fillable = ['jenis', 'kanal', 'jalur', 'tujuan', 'tujuan_user_id', 'penerima_nama', 'subjek', 'isi', 'tautan', 'prioritas', 'status', 'percobaan', 'jadwal_kirim', 'terkirim_pada', 'diambil_pada', 'diambil_token_id', 'error', 'mode_uji', 'tujuan_asli', 'ditunda_jam_tenang', 'wa_device_id', 'ref_penyedia', 'kunci_unik', 'bundel_kunci', 'sumber_type', 'sumber_id', 'created_by'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['kanal' => KanalNotifikasi::class, 'prioritas' => PrioritasNotifikasi::class, 'status' => StatusOutbox::class, 'percobaan' => 'integer', 'jadwal_kirim' => 'datetime', 'terkirim_pada' => 'datetime', 'diambil_pada' => 'datetime', 'diambil_token_id' => 'integer', 'mode_uji' => 'boolean', 'ditunda_jam_tenang' => 'boolean'];
    }

    /** @return BelongsTo<User, $this> */
    public function penerimaUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'tujuan_user_id');
    }

    /** @return BelongsTo<WaDevice, $this> */
    public function perangkat(): BelongsTo
    {
        return $this->belongsTo(WaDevice::class, 'wa_device_id');
    }
}
