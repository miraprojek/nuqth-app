<?php

namespace App\Models;

use App\Enums\BahasaPengantar;
use App\Enums\TemplateRapor;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Pengaturan rapor per unit (SPEC §6.6): template, bahasa, predikat, kop, tanggal rapor.
 *
 * @property int $id
 * @property int $unit_id
 * @property TemplateRapor $template
 * @property BahasaPengantar $bahasa
 * @property list<array{min: int|float, kode: string, label: string, label_arab?: string|null}> $predikat
 * @property string|null $judul
 * @property string|null $judul_arab
 * @property string|null $jabatan_kepala
 * @property Carbon|null $tanggal_rapor
 * @property bool $angka_arab
 * @property bool $tampilkan_peringkat
 * @property-read Unit $unit
 */
class PengaturanRapor extends Model
{
    use HasPembuat, TerikatUnit;

    protected $table = 'pengaturan_rapor';

    public const KOLOM = ['unit_id', 'template', 'bahasa', 'predikat', 'judul', 'judul_arab', 'jabatan_kepala', 'tanggal_rapor', 'angka_arab', 'tampilkan_peringkat'];

    protected $fillable = self::KOLOM;

    /** Predikat bawaan (urut dari tertinggi). */
    public const PREDIKAT_BAWAAN = [
        ['min' => 90, 'kode' => 'A', 'label' => 'Sangat baik', 'label_arab' => 'ممتاز'],
        ['min' => 80, 'kode' => 'B', 'label' => 'Baik', 'label_arab' => 'جيد جدا'],
        ['min' => 70, 'kode' => 'C', 'label' => 'Cukup', 'label_arab' => 'جيد'],
        ['min' => 60, 'kode' => 'D', 'label' => 'Kurang', 'label_arab' => 'مقبول'],
        ['min' => 0, 'kode' => 'E', 'label' => 'Perlu bimbingan', 'label_arab' => 'راسب'],
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'template' => TemplateRapor::class,
            'bahasa' => BahasaPengantar::class,
            'predikat' => 'array',
            'tanggal_rapor' => 'date',
            'angka_arab' => 'boolean',
            'tampilkan_peringkat' => 'boolean',
        ];
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /** Pengaturan tersimpan, atau bawaan (tidak disimpan) sesuai jenjang unit. */
    public static function untukUnit(int $unitId): self
    {
        $ada = self::query()->withoutGlobalScopes()->where('unit_id', $unitId)->first();

        if ($ada !== null) {
            return $ada;
        }

        $jenjang = Unit::query()->withoutGlobalScopes()->whereKey($unitId)->value('jenjang');
        $diniyah = in_array($jenjang, ['tmi', 'diniyah'], true);

        return new self([
            'unit_id' => $unitId,
            'template' => $diniyah ? TemplateRapor::Diniyah : TemplateRapor::Nasional,
            'bahasa' => BahasaPengantar::Indonesia,
            'predikat' => self::PREDIKAT_BAWAAN,
            'angka_arab' => false,
            'tampilkan_peringkat' => false,
        ]);
    }

    public function arab(): bool
    {
        return $this->bahasa === BahasaPengantar::Arab;
    }
}
