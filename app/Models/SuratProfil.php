<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Kop, kode, pola nomor, dan penandatangan surat resmi satu penerbit (Tahap 12G-2, D-224). `unit_id` kosong = pondok.
 * Baca lewat `ProfilSurat::untuk()`, yang mengisi nilai bawaan bila barisnya belum ada.
 *
 * @property int $id
 * @property string $kunci
 * @property int|null $unit_id
 * @property string $kode_surat_lembaga
 * @property string|null $yayasan
 * @property string $lembaga
 * @property string|null $subjudul
 * @property string|null $identitas_izin
 * @property string|null $alamat
 * @property string|null $telepon
 * @property string|null $surel
 * @property string|null $laman
 * @property string|null $kota
 * @property string|null $logo
 * @property bool $pakai_logo_yayasan
 * @property int|null $penandatangan_pegawai_id
 * @property string|null $penandatangan_nama
 * @property string|null $penandatangan_jabatan
 * @property string|null $penandatangan_nomor
 * @property string $pola_nomor
 * @property array<string, string> $kode_jenis
 * @property-read Pegawai|null $penandatangan
 */
class SuratProfil extends Model
{
    use HasPembuat, TerikatUnit;

    protected $table = 'surat_profil';

    protected $fillable = ['kunci', 'unit_id', 'kode_surat_lembaga', 'yayasan', 'lembaga', 'subjudul', 'identitas_izin', 'alamat', 'telepon', 'surel', 'laman', 'kota', 'logo', 'pakai_logo_yayasan',
        'penandatangan_pegawai_id', 'penandatangan_nama', 'penandatangan_jabatan', 'penandatangan_nomor', 'pola_nomor', 'kode_jenis'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['unit_id' => 'integer', 'pakai_logo_yayasan' => 'boolean', 'kode_jenis' => 'array'];
    }

    /** @return BelongsTo<Pegawai, $this> */
    public function penandatangan(): BelongsTo
    {
        return $this->belongsTo(Pegawai::class, 'penandatangan_pegawai_id')->withoutGlobalScope('unit')->withTrashed();
    }
}
