<?php

namespace App\Models;

use App\Enums\KelompokMapel;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Komponen nilai & bobot per unit (SPEC §6.6): harian, tugas, PTS, PAS, praktik, hafalan, dst.
 * Bobot dinormalkan terhadap komponen yang berlaku untuk kelompok mapel (D-055).
 *
 * @property int $id
 * @property int $unit_id
 * @property string $kode
 * @property string $nama
 * @property string|null $nama_arab
 * @property int $bobot
 * @property int $urutan
 * @property list<string>|null $berlaku_untuk
 * @property bool $is_aktif
 * @property-read Unit $unit
 */
class KomponenNilai extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'komponen_nilai';

    public const KOLOM = ['unit_id', 'kode', 'nama', 'nama_arab', 'bobot', 'urutan', 'berlaku_untuk', 'is_aktif'];

    protected $fillable = self::KOLOM;

    /** Komponen bawaan saat unit belum mengatur (SPEC §6.6). */
    public const BAWAAN = [
        ['kode' => 'harian', 'nama' => 'Harian', 'nama_arab' => 'اليومي', 'bobot' => 20, 'berlaku_untuk' => null],
        ['kode' => 'tugas', 'nama' => 'Tugas', 'nama_arab' => 'الواجب', 'bobot' => 15, 'berlaku_untuk' => null],
        ['kode' => 'pts', 'nama' => 'PTS', 'nama_arab' => 'امتحان نصف الفصل', 'bobot' => 25, 'berlaku_untuk' => null],
        ['kode' => 'pas', 'nama' => 'PAS', 'nama_arab' => 'امتحان آخر الفصل', 'bobot' => 30, 'berlaku_untuk' => null],
        ['kode' => 'praktik', 'nama' => 'Praktik', 'nama_arab' => 'التطبيق', 'bobot' => 10, 'berlaku_untuk' => ['umum', 'kejuruan', 'muatan_lokal']],
        ['kode' => 'hafalan', 'nama' => 'Hafalan', 'nama_arab' => 'الحفظ', 'bobot' => 10, 'berlaku_untuk' => ['diniyah']],
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'bobot' => 'integer',
            'urutan' => 'integer',
            'berlaku_untuk' => 'array',
            'is_aktif' => 'boolean',
        ];
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function berlakuUntuk(KelompokMapel $kelompok): bool
    {
        return $this->berlaku_untuk === null || $this->berlaku_untuk === [] || in_array($kelompok->value, $this->berlaku_untuk, true);
    }
}
