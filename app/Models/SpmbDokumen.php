<?php

namespace App\Models;

use App\Enums\StatusDokumenSpmb;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;

/**
 * Berkas pendaftar SPMB di disk privat `local` (spmb/<id>/...). Hanya dibuka panitia lewat URL bertanda tangan sementara.
 *
 * @property int $id
 * @property int $spmb_pendaftar_id
 * @property string $jenis
 * @property string $path
 * @property string|null $nama_asli
 * @property string|null $mime
 * @property int $ukuran
 * @property StatusDokumenSpmb $status
 * @property string|null $catatan
 * @property int|null $diperiksa_oleh
 * @property Carbon|null $diperiksa_pada
 * @property Carbon|null $created_at
 * @property-read SpmbPendaftar $pendaftar
 */
class SpmbDokumen extends Model
{
    use SoftDeletes;

    protected $table = 'spmb_dokumen';

    protected $fillable = ['spmb_pendaftar_id', 'jenis', 'path', 'nama_asli', 'mime', 'ukuran', 'status', 'catatan', 'diperiksa_oleh', 'diperiksa_pada'];

    protected $hidden = ['path'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['status' => StatusDokumenSpmb::class, 'ukuran' => 'integer', 'diperiksa_pada' => 'datetime'];
    }

    /** @return BelongsTo<SpmbPendaftar, $this> */
    public function pendaftar(): BelongsTo
    {
        return $this->belongsTo(SpmbPendaftar::class, 'spmb_pendaftar_id');
    }

    public function label(): string
    {
        return SpmbJalur::DOKUMEN[$this->jenis] ?? $this->jenis;
    }

    /** Tautan unduh sementara (10 menit) khusus panitia; tetap diperiksa izin di route. */
    public function urlSementara(int $menit = 10): string
    {
        return URL::temporarySignedRoute('spmb.berkas', now()->addMinutes($menit), ['dokumen' => $this->id]);
    }
}
