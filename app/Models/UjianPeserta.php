<?php

namespace App\Models;

use App\Enums\StatusPeserta;
use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Peserta CBT: kode akses per peserta (terenkripsi, dicetak di kartu peserta), batas waktu,
 * kunci satu perangkat (`sesi_id`), hitungan pindah tab, urutan soal/opsi acak, skor & nilai.
 *
 * @property int $id
 * @property int $ujian_id
 * @property int $santri_id
 * @property int $kelas_id
 * @property string $kode_akses
 * @property StatusPeserta $status
 * @property Carbon|null $mulai_pada
 * @property Carbon|null $batas_pada
 * @property Carbon|null $dijeda_pada
 * @property Carbon|null $selesai_pada
 * @property string|null $sesi_id
 * @property string|null $ip
 * @property int $pindah_tab
 * @property list<int>|null $urutan_soal
 * @property array<int, list<int>>|null $urutan_opsi soal_id => urutan id opsi (kunci JSON angka didekode sebagai int)
 * @property string|null $skor
 * @property string|null $skor_maks
 * @property string|null $nilai
 * @property bool $perlu_koreksi
 * @property Carbon|null $dikirim_ke_nilai_pada
 * @property-read Ujian $ujian
 * @property-read Santri $santri
 * @property-read Kelas $kelas
 * @property-read Collection<int, Jawaban> $jawaban
 * @property-read Collection<int, UjianKejadian> $kejadian
 */
class UjianPeserta extends Model
{
    use HasPembuat;

    protected $table = 'ujian_peserta';

    protected $fillable = [
        'ujian_id', 'santri_id', 'kelas_id', 'kode_akses', 'status', 'mulai_pada', 'batas_pada', 'dijeda_pada', 'selesai_pada',
        'sesi_id', 'ip', 'pindah_tab', 'urutan_soal', 'urutan_opsi', 'skor', 'skor_maks', 'nilai', 'perlu_koreksi', 'dikirim_ke_nilai_pada',
    ];

    protected $hidden = ['kode_akses', 'sesi_id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kode_akses' => 'encrypted',
            'status' => StatusPeserta::class,
            'mulai_pada' => 'datetime',
            'batas_pada' => 'datetime',
            'dijeda_pada' => 'datetime',
            'selesai_pada' => 'datetime',
            'pindah_tab' => 'integer',
            'urutan_soal' => 'array',
            'urutan_opsi' => 'array',
            'skor' => 'decimal:2',
            'skor_maks' => 'decimal:2',
            'nilai' => 'decimal:2',
            'perlu_koreksi' => 'boolean',
            'dikirim_ke_nilai_pada' => 'datetime',
        ];
    }

    /** @return BelongsTo<Ujian, $this> */
    public function ujian(): BelongsTo
    {
        return $this->belongsTo(Ujian::class)->withoutGlobalScopes();
    }

    /** @return BelongsTo<Santri, $this> */
    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class)->withoutGlobalScopes()->withTrashed();
    }

    /** @return BelongsTo<Kelas, $this> */
    public function kelas(): BelongsTo
    {
        return $this->belongsTo(Kelas::class)->withoutGlobalScopes()->withTrashed();
    }

    /** @return HasMany<Jawaban, $this> */
    public function jawaban(): HasMany
    {
        return $this->hasMany(Jawaban::class);
    }

    /** @return HasMany<UjianKejadian, $this> */
    public function kejadian(): HasMany
    {
        return $this->hasMany(UjianKejadian::class)->orderBy('pada');
    }

    /** Sisa detik pengerjaan (dibekukan saat dijeda). */
    public function sisaDetik(?Carbon $pada = null): int
    {
        if ($this->batas_pada === null) {
            return 0;
        }

        $acuan = $this->status === StatusPeserta::Dijeda && $this->dijeda_pada !== null ? $this->dijeda_pada : ($pada ?? now());

        return max(0, (int) $acuan->diffInSeconds($this->batas_pada, false));
    }
}
