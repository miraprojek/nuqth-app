<?php

namespace App\Models;

use App\Enums\CakupanJabatan;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Master jabatan pondok/unit beserta divisi, formasi, dan tupoksi (SPEC §6.9, D-219). Pejabatnya ada di `penugasan_pengurus`;
 * kolom user_id, nama_pejabat, nomor_sk, mulai, dan selesai hanya data lama.
 *
 * @property int $id
 * @property int|null $unit_id
 * @property int|null $divisi_id
 * @property string $jabatan
 * @property CakupanJabatan $cakupan
 * @property int $formasi
 * @property int|null $user_id
 * @property string|null $nama_pejabat
 * @property int|null $atasan_id
 * @property int $urutan
 * @property array{tugas_pokok?: string|null, fungsi?: list<string>, wewenang?: list<string>, tanggung_jawab?: list<string>}|null $tupoksi
 * @property string|null $nomor_sk
 * @property Carbon|null $mulai
 * @property Carbon|null $selesai
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class StrukturOrganisasi extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    /** Bagian tupoksi berbentuk daftar → labelnya. */
    public const DAFTAR_TUPOKSI = ['fungsi' => 'Fungsi', 'wewenang' => 'Wewenang', 'tanggung_jawab' => 'Tanggung jawab'];

    protected $table = 'struktur_organisasi';

    protected $fillable = ['unit_id', 'divisi_id', 'jabatan', 'cakupan', 'formasi', 'atasan_id', 'urutan', 'tupoksi'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['mulai' => 'date', 'selesai' => 'date', 'urutan' => 'integer', 'formasi' => 'integer', 'cakupan' => CakupanJabatan::class, 'tupoksi' => 'array'];
    }

    public static function termasukSemuaUnit(): bool
    {
        return true;
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return BelongsTo<StrukturOrganisasi, $this> */
    public function atasan(): BelongsTo
    {
        return $this->belongsTo(StrukturOrganisasi::class, 'atasan_id');
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /** @return BelongsTo<Divisi, $this> */
    public function divisi(): BelongsTo
    {
        return $this->belongsTo(Divisi::class)->withoutGlobalScope('unit')->withTrashed();
    }

    /** @return HasMany<PenugasanPengurus, $this> */
    public function penugasan(): HasMany
    {
        return $this->hasMany(PenugasanPengurus::class);
    }

    /** @return HasMany<PenugasanPengurus, $this> */
    public function penugasanBerlaku(): HasMany
    {
        return $this->penugasan()->berlaku();
    }
}
