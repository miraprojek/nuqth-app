<?php

namespace App\Models;

use App\Enums\JenisSetoran;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use App\Support\Tahfidz\Mushaf;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Setoran hafalan (SPEC §6.7, §7.4): rentang surah/ayat tervalidasi mushaf, nilai kelancaran & tajwid.
 * Hanya ziyadah yang lulus menambah capaian hafalan.
 *
 * @property int $id
 * @property int $unit_id
 * @property int $santri_id
 * @property int|null $halaqah_id
 * @property Carbon $tanggal
 * @property JenisSetoran $jenis
 * @property int $surah_awal
 * @property int $ayat_awal
 * @property int $surah_akhir
 * @property int $ayat_akhir
 * @property int $indeks_awal
 * @property int $indeks_akhir
 * @property int $jumlah_ayat
 * @property int $juz_awal
 * @property int $juz_akhir
 * @property string|null $halaman
 * @property int $nilai_kelancaran
 * @property int $nilai_tajwid
 * @property string $predikat
 * @property bool $lulus
 * @property int|null $penguji_id
 * @property string|null $catatan
 * @property string|null $alasan_batal
 * @property-read Santri $santri
 * @property-read Halaqah|null $halaqah
 * @property-read User|null $penguji
 * @property-read SetoranAudio|null $audio
 */
class SetoranHafalan extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'setoran_hafalan';

    protected $fillable = [
        'unit_id', 'santri_id', 'halaqah_id', 'tanggal', 'jenis', 'surah_awal', 'ayat_awal', 'surah_akhir', 'ayat_akhir',
        'indeks_awal', 'indeks_akhir', 'jumlah_ayat', 'juz_awal', 'juz_akhir', 'halaman', 'nilai_kelancaran',
        'nilai_tajwid', 'predikat', 'lulus', 'penguji_id', 'catatan', 'kanal', 'alasan_batal',
    ];

    protected function casts(): array
    {
        return ['jenis' => JenisSetoran::class, 'tanggal' => 'date', 'lulus' => 'boolean'];
    }

    public function rentang(): string
    {
        return Mushaf::labelRentang($this->surah_awal, $this->ayat_awal, $this->surah_akhir, $this->ayat_akhir);
    }

    public function namaArabAwal(): string
    {
        return Mushaf::surah($this->surah_awal)['nama_arab'] ?? '';
    }

    /** @return BelongsTo<Santri, $this> */
    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class)->withoutGlobalScopes(['unit', 'kelas']);
    }

    /** @return BelongsTo<Halaqah, $this> */
    public function halaqah(): BelongsTo
    {
        return $this->belongsTo(Halaqah::class)->withoutGlobalScopes(['unit', 'kelas']);
    }

    /** @return BelongsTo<User, $this> */
    public function penguji(): BelongsTo
    {
        return $this->belongsTo(User::class, 'penguji_id');
    }

    /** @return HasOne<SetoranAudio, $this> Rekaman yang sedang berlaku */
    public function audio(): HasOne
    {
        return $this->hasOne(SetoranAudio::class, 'setoran_hafalan_id')->withoutGlobalScope('unit');
    }
}
