<?php

namespace App\Models;

use App\Enums\Dana;
use App\Enums\StatusTagihan;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Tagihan santri = subledger piutang (SPEC §7.6). Sisa = jumlah − diskon − terbayar.
 * Nominal tidak pernah diubah setelah terbit: koreksi lewat potongan atau pembatalan (void).
 *
 * @property int $id
 * @property string $nomor
 * @property int $unit_id
 * @property int $santri_id
 * @property int $tagihan_jenis_id
 * @property int|null $tagihan_batch_id
 * @property string $periode
 * @property string|null $keterangan
 * @property Dana $dana
 * @property int $jumlah
 * @property int $diskon
 * @property int $terbayar
 * @property Carbon $tanggal
 * @property Carbon $jatuh_tempo
 * @property StatusTagihan $status
 * @property int|null $jurnal_id
 * @property-read Santri $santri
 * @property-read TagihanJenis $jenis
 * @property-read Collection<int, TagihanCicilan> $cicilan
 * @property-read Collection<int, TagihanPotongan> $potongan
 * @property-read Collection<int, PembayaranAlokasi> $alokasi
 */
class Tagihan extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'tagihan';

    protected $fillable = ['nomor', 'unit_id', 'santri_id', 'tagihan_jenis_id', 'tagihan_batch_id', 'periode', 'keterangan', 'dana', 'jumlah', 'diskon', 'terbayar', 'tanggal', 'jatuh_tempo', 'status', 'jurnal_id'];

    protected function casts(): array
    {
        return [
            'dana' => Dana::class, 'status' => StatusTagihan::class, 'tanggal' => 'date', 'jatuh_tempo' => 'date',
            'jumlah' => 'integer', 'diskon' => 'integer', 'terbayar' => 'integer',
        ];
    }

    public function sisa(): int
    {
        return $this->status === StatusTagihan::Batal ? 0 : max(0, $this->jumlah - $this->diskon - $this->terbayar);
    }

    /** @return BelongsTo<Santri, $this> */
    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class)->withoutGlobalScopes(['unit', 'kelas']);
    }

    /** @return BelongsTo<TagihanJenis, $this> */
    public function jenis(): BelongsTo
    {
        return $this->belongsTo(TagihanJenis::class, 'tagihan_jenis_id')->withoutGlobalScopes()->withTrashed();
    }

    /** @return HasMany<TagihanCicilan, $this> */
    public function cicilan(): HasMany
    {
        return $this->hasMany(TagihanCicilan::class)->orderBy('ke');
    }

    /** @return HasMany<TagihanPotongan, $this> */
    public function potongan(): HasMany
    {
        return $this->hasMany(TagihanPotongan::class)->withoutGlobalScopes();
    }

    /** @return HasMany<PembayaranAlokasi, $this> */
    public function alokasi(): HasMany
    {
        return $this->hasMany(PembayaranAlokasi::class);
    }

    public function judul(): string
    {
        return $this->jenis->nama.' '.self::labelPeriode($this->periode);
    }

    /** "2026-12" → "Desember 2026"; selain itu apa adanya. */
    public static function labelPeriode(string $periode): string
    {
        if (preg_match('/^\d{4}-\d{2}$/', $periode) !== 1) {
            return $periode;
        }

        return Carbon::create((int) substr($periode, 0, 4), (int) substr($periode, 5, 2), 1)->translatedFormat('F Y');
    }
}
