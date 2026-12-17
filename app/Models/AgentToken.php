<?php

namespace App\Models;

use App\Agent\Risk;
use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Token MCP khusus AI agent (D-125). Nilai polos `nqa_…` hanya tampil sekali saat dibuat;
 * yang disimpan hanya SHA-256-nya.
 *
 * @property int $id
 * @property string $nama
 * @property string $token_hash
 * @property string $awalan
 * @property int $penanggung_jawab_id
 * @property list<string> $skop
 * @property list<int>|null $unit_ids
 * @property Risk $risiko_maks
 * @property int $kuota_panggilan_harian
 * @property int $kuota_tulis_harian
 * @property list<string>|null $ip_diizinkan
 * @property Carbon|null $kedaluwarsa_pada
 * @property Carbon|null $dicabut_pada
 * @property int|null $dicabut_oleh
 * @property Carbon|null $terakhir_dipakai_pada
 * @property Carbon $created_at
 * @property-read User $penanggungJawab
 */
class AgentToken extends Model
{
    use HasPembuat;

    public const AWALAN = 'nqa_';

    protected $table = 'agent_token';

    protected $fillable = ['nama', 'token_hash', 'awalan', 'penanggung_jawab_id', 'skop', 'unit_ids', 'risiko_maks', 'kuota_panggilan_harian', 'kuota_tulis_harian', 'ip_diizinkan', 'kedaluwarsa_pada', 'dicabut_pada', 'dicabut_oleh', 'terakhir_dipakai_pada'];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return [
            'skop' => 'array',
            'unit_ids' => 'array',
            'ip_diizinkan' => 'array',
            'risiko_maks' => Risk::class,
            'kuota_panggilan_harian' => 'integer',
            'kuota_tulis_harian' => 'integer',
            'kedaluwarsa_pada' => 'datetime',
            'dicabut_pada' => 'datetime',
            'terakhir_dipakai_pada' => 'datetime',
        ];
    }

    /** Buat nilai token polos baru (awalan `nqa_` + 48 karakter acak). */
    public static function buatNilai(): string
    {
        return self::AWALAN.Str::random(48);
    }

    public static function hash(string $polos): string
    {
        return hash('sha256', $polos);
    }

    public static function temukan(string $polos): ?self
    {
        if (! str_starts_with($polos, self::AWALAN)) {
            return null;
        }

        return self::query()->where('token_hash', self::hash($polos))->first();
    }

    /** @var array<int, list<int>|null> */
    private static array $memoUnit = [];

    /**
     * Batas unit token (null = mengikuti penanggung jawab). Dimemo per proses; dikosongkan saat token disimpan.
     *
     * @return list<int>|null
     */
    public static function unitBatas(int $id): ?array
    {
        if (! array_key_exists($id, self::$memoUnit)) {
            $ids = self::query()->whereKey($id)->value('unit_ids');
            $ids = is_string($ids) ? json_decode($ids, true) : $ids;
            self::$memoUnit[$id] = is_array($ids) && $ids !== [] ? array_values(array_map('intval', $ids)) : null;
        }

        return self::$memoUnit[$id];
    }

    protected static function booted(): void
    {
        static::saved(fn () => self::$memoUnit = []);
    }

    public function dicabut(): bool
    {
        return $this->dicabut_pada !== null;
    }

    public function kedaluwarsa(): bool
    {
        return $this->kedaluwarsa_pada !== null && $this->kedaluwarsa_pada->isPast();
    }

    public function aktif(): bool
    {
        return ! $this->dicabut() && ! $this->kedaluwarsa();
    }

    /** Label status untuk UI: Aktif · Kedaluwarsa · Dicabut. */
    public function statusLabel(): string
    {
        return match (true) {
            $this->dicabut() => 'Dicabut',
            $this->kedaluwarsa() => 'Kedaluwarsa',
            default => 'Aktif',
        };
    }

    public function ipDiizinkan(?string $ip): bool
    {
        $daftar = array_values(array_filter((array) $this->ip_diizinkan));

        return $daftar === [] || ($ip !== null && in_array($ip, $daftar, true));
    }

    /** @return BelongsTo<User, $this> */
    public function penanggungJawab(): BelongsTo
    {
        return $this->belongsTo(User::class, 'penanggung_jawab_id');
    }

    /** @return HasMany<AgentAksi, $this> */
    public function aksi(): HasMany
    {
        return $this->hasMany(AgentAksi::class);
    }

    /** @return HasMany<AgentLogSesi, $this> */
    public function logSesi(): HasMany
    {
        return $this->hasMany(AgentLogSesi::class);
    }
}
