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
 * @property int|null $ujian_event_peserta_id
 * @property int $sesi_ke
 * @property int|null $ruang_id
 * @property string|null $resume_hash
 * @property int $pelanggaran
 * @property int $pel_reset generasi hitungan: naik setiap peringatan dihapus pengawas
 * @property list<array{id: int, o?: list<string>, k?: list<string>}>|null $urutan_soal_json
 * @property int $jumlah_terjawab
 * @property Carbon|null $sinkron_pada
 * @property string|null $nilai_objektif
 * @property string|null $nilai_esai
 * @property string|null $hadir_status
 * @property string|null $hadir_metode
 * @property Carbon|null $hadir_pada
 * @property-read UjianEventPeserta|null $pesertaEvent
 * @property-read Ruang|null $ruang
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
        'ujian_event_peserta_id', 'sesi_ke', 'ruang_id', 'resume_hash', 'pelanggaran', 'pel_reset', 'urutan_soal_json', 'jumlah_terjawab', 'sinkron_pada',
        'nilai_objektif', 'nilai_esai', 'hadir_status', 'hadir_metode', 'hadir_pada', 'hadir_oleh',
    ];

    protected $hidden = ['kode_akses', 'sesi_id', 'resume_hash'];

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
            'sesi_ke' => 'integer',
            'pelanggaran' => 'integer',
            'pel_reset' => 'integer',
            'urutan_soal_json' => 'array',
            'jumlah_terjawab' => 'integer',
            'sinkron_pada' => 'datetime',
            'nilai_objektif' => 'decimal:2',
            'nilai_esai' => 'decimal:2',
            'hadir_pada' => 'datetime',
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

    /** @return BelongsTo<UjianEventPeserta, $this> */
    public function pesertaEvent(): BelongsTo
    {
        return $this->belongsTo(UjianEventPeserta::class, 'ujian_event_peserta_id');
    }

    /** @return BelongsTo<Ruang, $this> */
    public function ruang(): BelongsTo
    {
        return $this->belongsTo(Ruang::class)->withoutGlobalScopes();
    }

    /** Kode akses yang berlaku: kode kartu event bila jadwal terhubung ke event. */
    public function kodeBerlaku(): string
    {
        return $this->pesertaEvent->kode_akses ?? $this->kode_akses;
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

    /** Perangkat ini pemegang `resume_key` yang berlaku (mesin CBT baru)? */
    public function perangkatDikenal(?string $kunci): bool
    {
        return $this->resume_hash !== null && $kunci !== null && hash_equals($this->resume_hash, hash('sha256', $kunci));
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
