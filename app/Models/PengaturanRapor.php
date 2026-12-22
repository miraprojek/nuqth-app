<?php

namespace App\Models;

use App\Enums\BahasaPengantar;
use App\Enums\TemplateRapor;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use App\Support\Akademik\HitungKhs;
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
 * @property array<string, int>|null $khs_bobot
 * @property array<string, list<string>>|null $khs_pemetaan
 * @property array<string, int>|null $ews_aturan
 * @property string|null $nama_inggris_lembaga
 * @property-read Unit $unit
 */
class PengaturanRapor extends Model
{
    use HasPembuat, TerikatUnit;

    protected $table = 'pengaturan_rapor';

    public const KOLOM = ['unit_id', 'template', 'bahasa', 'predikat', 'judul', 'judul_arab', 'jabatan_kepala', 'tanggal_rapor', 'angka_arab', 'tampilkan_peringkat',
        'khs_bobot', 'khs_pemetaan', 'ews_aturan', 'nama_inggris_lembaga'];

    /** Aturan EWS bawaan (Tahap 12D-1, D-168): turun ≥ 5 poin, ≥ 2 mapel di bawah KKM, alpa ≥ 5 hari. */
    public const EWS_BAWAAN = ['turun' => 5, 'mapel_bawah' => 2, 'alpa' => 5];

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
            'khs_bobot' => 'array',
            'khs_pemetaan' => 'array',
            'ews_aturan' => 'array',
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

    /** @return array<string, int> bobot KHS (ph, nk, asts, asas) */
    public function khsBobot(): array
    {
        return array_map('intval', array_replace(HitungKhs::BOBOT_BAWAAN, array_intersect_key($this->khs_bobot ?? [], HitungKhs::BOBOT_BAWAAN)));
    }

    /** @return array<string, list<string>> kode komponen per kolom KHS */
    public function khsPemetaan(): array
    {
        $p = $this->khs_pemetaan ?? HitungKhs::PEMETAAN_BAWAAN;

        return array_map(fn (string $k): array => array_map('strval', $p[$k] ?? []), array_combine(HitungKhs::KOLOM, HitungKhs::KOLOM));
    }

    /** @return array{turun: int, mapel_bawah: int, alpa: int} */
    public function ewsAturan(): array
    {
        $a = array_replace(self::EWS_BAWAAN, array_intersect_key($this->ews_aturan ?? [], self::EWS_BAWAAN));

        return ['turun' => (int) $a['turun'], 'mapel_bawah' => (int) $a['mapel_bawah'], 'alpa' => (int) $a['alpa']];
    }

    public function arab(): bool
    {
        return $this->bahasa === BahasaPengantar::Arab;
    }
}
