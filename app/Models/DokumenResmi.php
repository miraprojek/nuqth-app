<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Dokumen resmi pondok (SK, SOP, kebijakan, bukti akreditasi) dengan pencarian teks penuh (SPEC §6.9).
 *
 * @property int $id
 * @property int|null $unit_id
 * @property string $jenis
 * @property string|null $nomor
 * @property string $judul
 * @property Carbon|null $tanggal
 * @property string|null $isi_teks
 * @property string|null $kata_kunci
 * @property string|null $berkas
 * @property bool $rahasia
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class DokumenResmi extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'dokumen_resmi';

    protected $fillable = ['unit_id', 'jenis', 'nomor', 'judul', 'tanggal', 'isi_teks', 'kata_kunci', 'berkas', 'rahasia'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['tanggal' => 'date', 'rahasia' => 'boolean'];
    }

    public static function termasukSemuaUnit(): bool
    {
        return true;
    }

    /**
     * Pencarian teks penuh (D-109): MySQL FULLTEXT mode boolean (awalan kata `kata*`) pada judul, isi & kata kunci,
     * digabung LIKE pada nomor/judul agar nomor SK dan kata < 3 huruf tetap ketemu; driver lain memakai LIKE saja.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeCari(Builder $query, string $kata): Builder
    {
        $kata = trim($kata);
        if ($kata === '') {
            return $query;
        }
        $like = '%'.addcslashes($kata, '%_\\').'%';

        if (DB::connection($this->getConnectionName())->getDriverName() !== 'mysql') {
            return $query->where(fn (Builder $q) => $q->where('judul', 'like', $like)->orWhere('nomor', 'like', $like)
                ->orWhere('isi_teks', 'like', $like)->orWhere('kata_kunci', 'like', $like));
        }

        $boolean = collect(preg_split('/\s+/u', preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $kata) ?? '') ?: [])
            ->filter(fn (string $w): bool => mb_strlen($w) >= 3)->map(fn (string $w): string => '+'.$w.'*')->implode(' ');

        return $query->where(function (Builder $q) use ($boolean, $like): void {
            if ($boolean !== '') {
                $q->whereFullText(['judul', 'isi_teks', 'kata_kunci'], $boolean, ['mode' => 'boolean']);
            }
            $q->orWhere('nomor', 'like', $like)->orWhere('judul', 'like', $like)->orWhere('kata_kunci', 'like', $like);
        });
    }
}
