<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Jenis cuti pegawai (tahunan, sakit, melahirkan, alasan penting) dengan kuota tahunan.
 *
 * @property int $id
 * @property string $kode
 * @property string $nama
 * @property int $kuota_tahunan
 * @property bool $potong_saldo
 * @property bool $is_aktif
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
class CutiJenis extends Model
{
    use HasPembuat, SoftDeletes;

    protected $table = 'cuti_jenis';

    protected $fillable = ['kode', 'nama', 'kuota_tahunan', 'potong_saldo', 'is_aktif'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['potong_saldo' => 'boolean', 'is_aktif' => 'boolean', 'kuota_tahunan' => 'integer'];
    }
}
