<?php

namespace App\Models;

use App\Enums\JenisRencanaAjar;
use App\Enums\Semester;
use App\Enums\StatusRencanaAjar;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatKelas;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * RPP / I'dad Tadris satu mapel-kelas (Tahap 12B, D-141): draf → diajukan → disetujui / perlu perbaikan.
 *
 * @property int $id
 * @property int $mapel_kelas_id
 * @property int $kelas_id
 * @property int|null $pegawai_id
 * @property JenisRencanaAjar $jenis
 * @property Semester $semester
 * @property string $judul
 * @property int $jumlah_pertemuan
 * @property array<string, string|null> $isi
 * @property StatusRencanaAjar $status
 * @property Carbon|null $diajukan_pada
 * @property int|null $diputuskan_oleh
 * @property Carbon|null $diputuskan_pada
 * @property string|null $catatan_keputusan
 * @property-read MapelKelas $mapelKelas
 * @property-read Kelas $kelas
 * @property-read Pegawai|null $penyusun
 * @property-read User|null $penyetuju
 */
class RencanaAjar extends Model
{
    use HasPembuat, SoftDeletes, TerikatKelas;

    protected $table = 'rencana_ajar';

    public const KOLOM = ['mapel_kelas_id', 'kelas_id', 'pegawai_id', 'jenis', 'semester', 'judul', 'jumlah_pertemuan', 'isi'];

    protected $fillable = [...self::KOLOM, 'status', 'diajukan_pada', 'diputuskan_oleh', 'diputuskan_pada', 'catatan_keputusan'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'jenis' => JenisRencanaAjar::class,
            'semester' => Semester::class,
            'status' => StatusRencanaAjar::class,
            'isi' => 'array',
            'jumlah_pertemuan' => 'integer',
            'pegawai_id' => 'integer',
            'diajukan_pada' => 'datetime',
            'diputuskan_pada' => 'datetime',
        ];
    }

    /** @return BelongsTo<MapelKelas, $this> */
    public function mapelKelas(): BelongsTo
    {
        return $this->belongsTo(MapelKelas::class)->withoutGlobalScopes();
    }

    /** @return BelongsTo<Kelas, $this> */
    public function kelas(): BelongsTo
    {
        return $this->belongsTo(Kelas::class);
    }

    /** @return BelongsTo<Pegawai, $this> */
    public function penyusun(): BelongsTo
    {
        return $this->belongsTo(Pegawai::class, 'pegawai_id')->withoutGlobalScopes();
    }

    /** @return BelongsTo<User, $this> */
    public function penyetuju(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diputuskan_oleh');
    }

    /** @return list<string> label bagian wajib yang masih kosong */
    public function bagianKosong(): array
    {
        $kurang = [];

        foreach ($this->jenis->bagian() as $kunci => [$label, , $wajib]) {
            if ($wajib && blank($this->isi[$kunci] ?? null)) {
                $kurang[] = $label;
            }
        }

        return $kurang;
    }

    /** @return BelongsToMany<SilabusButir, $this> */
    public function butir(): BelongsToMany
    {
        return $this->belongsToMany(SilabusButir::class, 'rencana_ajar_butir')->withTrashed()->orderBy('silabus_id')->orderBy('semester')->orderBy('urutan');
    }
}
