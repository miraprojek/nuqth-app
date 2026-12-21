<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\URL;

/**
 * Gambar di dalam soal CBT: berkas di disk privat, dibuka hanya lewat URL bertanda tangan.
 *
 * @property int $id
 * @property int $bank_soal_id
 * @property string $path
 * @property string $mime
 * @property int $ukuran
 */
class SoalGambar extends Model
{
    public const DISK = 'local';

    protected $table = 'soal_gambar';

    protected $fillable = ['bank_soal_id', 'path', 'mime', 'ukuran', 'created_by'];

    protected $hidden = ['path'];

    /** @return BelongsTo<BankSoal, $this> */
    public function bank(): BelongsTo
    {
        return $this->belongsTo(BankSoal::class, 'bank_soal_id')->withoutGlobalScopes();
    }

    /** URL relatif bertanda tangan; masa berlaku menutup durasi ujian terpanjang. */
    public static function url(int $id, int $menit = 360): string
    {
        return URL::temporarySignedRoute('cbt.gambar', now()->addMinutes($menit), ['gambar' => $id], absolute: false);
    }
}
