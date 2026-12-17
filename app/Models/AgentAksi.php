<?php

namespace App\Models;

use App\Agent\Actor;
use App\Agent\Risk;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Aksi agent yang menunggu persetujuan manusia (R2, D-127). `input` terenkripsi di basis data.
 *
 * @property int $id
 * @property int $agent_token_id
 * @property string|null $tool
 * @property string $action_key
 * @property string $action_class
 * @property string $judul
 * @property Risk $risiko
 * @property array<string, mixed> $input
 * @property string $ringkasan
 * @property array<string, mixed>|null $pratinjau
 * @property array<string, mixed>|null $dampak
 * @property string|null $alasan
 * @property string $status
 * @property Carbon $kedaluwarsa_pada
 * @property int|null $diputuskan_oleh
 * @property Carbon|null $diputuskan_pada
 * @property string|null $catatan
 * @property array<string, mixed>|null $hasil
 * @property string|null $idempotency_key
 * @property Carbon $created_at
 * @property-read AgentToken $token
 * @property-read User|null $pemutus
 */
class AgentAksi extends Model
{
    public const MENUNGGU = 'menunggu';

    public const DIEKSEKUSI = 'dieksekusi';

    public const DITOLAK = 'ditolak';

    public const GAGAL = 'gagal';

    public const DIBATALKAN = 'dibatalkan';

    public const KEDALUWARSA = 'kedaluwarsa';

    /** Masa tunggu keputusan (jam). */
    public const MASA_TUNGGU_JAM = 72;

    protected $table = 'agent_aksi';

    protected $fillable = ['agent_token_id', 'tool', 'action_key', 'action_class', 'judul', 'risiko', 'input', 'ringkasan', 'pratinjau', 'dampak', 'alasan', 'status', 'kedaluwarsa_pada', 'diputuskan_oleh', 'diputuskan_pada', 'catatan', 'hasil', 'idempotency_key'];

    protected function casts(): array
    {
        return [
            'risiko' => Risk::class,
            'input' => 'encrypted:array',
            'pratinjau' => 'array',
            'dampak' => 'array',
            'hasil' => 'array',
            'kedaluwarsa_pada' => 'datetime',
            'diputuskan_pada' => 'datetime',
        ];
    }

    /**
     * @param  Builder<AgentAksi>  $query
     * @return Builder<AgentAksi>
     */
    public function scopeMenunggu(Builder $query): Builder
    {
        return $query->where('status', self::MENUNGGU)->where('kedaluwarsa_pada', '>', now());
    }

    /**
     * Pengajuan menunggu yang boleh diputuskan Actor: pemegang agent.setujui DAN izin Action asalnya (sama dengan PutuskanAksiAgent).
     *
     * @param  Builder<AgentAksi>  $query
     * @return Builder<AgentAksi>
     */
    public function scopeDapatDiputuskan(Builder $query, Actor $actor): Builder
    {
        if ($actor->isAgent() || ! $actor->can('agent.setujui')) {
            return $query->whereRaw('0 = 1');
        }

        $kelas = self::query()->menunggu()->distinct()->pluck('action_class')
            ->filter(function (mixed $k) use ($actor): bool {
                if (! is_string($k) || ! class_exists($k)) {
                    return false;
                }
                $izin = app($k)->permission();

                return $izin === null || $actor->can($izin);
            })->values()->all();

        return $query->menunggu()->whereIn('action_class', $kelas);
    }

    public function masihMenunggu(): bool
    {
        return $this->status === self::MENUNGGU && $this->kedaluwarsa_pada->isFuture();
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::MENUNGGU => $this->kedaluwarsa_pada->isPast() ? 'Kedaluwarsa' : 'Menunggu',
            self::DIEKSEKUSI => 'Disetujui & dijalankan',
            self::DITOLAK => 'Ditolak',
            self::GAGAL => 'Gagal dijalankan',
            self::DIBATALKAN => 'Dibatalkan agent',
            self::KEDALUWARSA => 'Kedaluwarsa',
            default => $this->status,
        };
    }

    /** @return BelongsTo<AgentToken, $this> */
    public function token(): BelongsTo
    {
        return $this->belongsTo(AgentToken::class, 'agent_token_id');
    }

    /** @return BelongsTo<User, $this> */
    public function pemutus(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diputuskan_oleh');
    }
}
