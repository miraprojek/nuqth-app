<?php

namespace App\Agent;

use App\Models\User;

/**
 * Siapa yang menjalankan sebuah Action (SPEC §4.1): user manusia, AI agent, atau sistem.
 *
 * Untuk agent, `userId` = penanggung jawab manusia dan `permissions` = irisan izin
 * penanggung jawab ∩ skop token (dihitung pemanggil, Fase 12).
 */
readonly class Actor
{
    /** Izin wildcard: semua izin. */
    public const ALL_PERMISSIONS = '*';

    /**
     * @param  list<string>  $permissions
     */
    public function __construct(
        public ?int $userId,
        public Channel $channel,
        public ?int $agentTokenId = null,
        public array $permissions = [],
        public Risk $maxDirectRisk = Risk::R3,
        public ?string $ip = null,
        public ?string $userAgent = null,
        public ?int $perangkatId = null,
        public ?int $pesertaUjianId = null,
        public ?int $apiTokenId = null,
        public ?int $agentAksiId = null,
        public ?int $disetujuiOleh = null,
    ) {}

    /**
     * Actor untuk user manusia. Izin dari spatie/laravel-permission (SPEC §5);
     * Super Admin mendapat wildcard, user nonaktif tidak punya izin apa pun.
     */
    public static function fromUser(
        User $user,
        Channel $channel = Channel::Web,
        ?string $ip = null,
        ?string $userAgent = null,
    ): self {
        return new self(
            userId: $user->id,
            channel: $channel,
            permissions: self::permissionsOf($user),
            ip: $ip,
            userAgent: $userAgent,
        );
    }

    /**
     * @return list<string>
     */
    private static function permissionsOf(User $user): array
    {
        if (! $user->isActive()) {
            return [];
        }

        if ($user->isSuperAdmin()) {
            return [self::ALL_PERMISSIONS];
        }

        /** @var list<string> */
        return $user->getAllPermissions()->pluck('name')->values()->all();
    }

    /** Actor untuk job terjadwal, seeder, dan proses internal. */
    public static function system(): self
    {
        return new self(userId: null, channel: Channel::System, permissions: [self::ALL_PERMISSIONS]);
    }

    /**
     * Actor untuk AI agent (MCP/API) yang memakai token agent.
     *
     * @param  list<string>  $permissions  izin efektif (irisan penanggung jawab ∩ skop token)
     */
    public static function agent(
        int $agentTokenId,
        int $responsibleUserId,
        array $permissions,
        Risk $maxDirectRisk = Risk::R0,
        Channel $channel = Channel::Mcp,
    ): self {
        return new self(
            userId: $responsibleUserId,
            channel: $channel,
            agentTokenId: $agentTokenId,
            permissions: $permissions,
            maxDirectRisk: $maxDirectRisk,
        );
    }

    /**
     * Actor untuk perangkat absen (kiosk/pembaca RFID) yang lolos token perangkat (D-042).
     * Tidak punya penanggung jawab manusia; Action perangkat memeriksa `perangkatId` sendiri.
     */
    public static function perangkat(int $perangkatId, ?string $ip = null, ?string $userAgent = null): self
    {
        return new self(userId: null, channel: Channel::Perangkat, ip: $ip, userAgent: $userAgent, perangkatId: $perangkatId);
    }

    /**
     * Actor untuk peserta CBT yang masuk dengan NIS + kode akses + token ujian (D-060). Santri belum
     * punya akun (Fase 10), sehingga tidak ada userId; Action CBT memeriksa `pesertaUjianId` sendiri.
     */
    public static function pesertaUjian(int $pesertaId, ?string $ip = null, ?string $userAgent = null): self
    {
        return new self(userId: null, channel: Channel::Web, ip: $ip, userAgent: $userAgent, pesertaUjianId: $pesertaId);
    }

    /**
     * Actor untuk formulir publik anonim (laporan perundungan, survei rasa aman — D-070). Tanpa akun dan
     * tanpa izin; Action publik tidak memakai permission(). IP tidak disimpan demi anonimitas.
     */
    public static function publik(): self
    {
        return new self(userId: null, channel: Channel::Web);
    }

    /**
     * Actor untuk REST API v1 (D-120): pemilik token sebagai penanggung jawab, izin = izin pemilik ∩ skop token
     * (dihitung `App\Api\Skop::izinEfektif`). Bukan agent: risiko diputuskan seperti manusia, tetapi endpoint
     * hanya membuka Action yang sesuai skop.
     *
     * @param  list<string>  $permissions
     */
    public static function api(int $userId, int $tokenId, array $permissions, ?string $ip = null, ?string $userAgent = null): self
    {
        return new self(userId: $userId, channel: Channel::Api, permissions: $permissions, ip: $ip, userAgent: $userAgent, apiTokenId: $tokenId);
    }

    /**
     * Salinan Actor agent untuk mengeksekusi aksi R2 yang sudah disetujui manusia (D-127).
     * Hanya dibuat oleh `PutuskanAksiAgent`; RiskPolicy lalu mengizinkan eksekusi (kecuali R3).
     */
    public function untukAksiDisetujui(int $aksiId, int $penyetujuId): self
    {
        return new self($this->userId, $this->channel, $this->agentTokenId, $this->permissions, $this->maxDirectRisk, $this->ip,
            $this->userAgent, $this->perangkatId, $this->pesertaUjianId, $this->apiTokenId, $aksiId, $penyetujuId);
    }

    public function isApi(): bool
    {
        return $this->apiTokenId !== null;
    }

    public function isPesertaUjian(): bool
    {
        return $this->pesertaUjianId !== null;
    }

    public function isPerangkat(): bool
    {
        return $this->perangkatId !== null;
    }

    public function isAgent(): bool
    {
        return $this->agentTokenId !== null;
    }

    public function isSystem(): bool
    {
        return $this->channel === Channel::System && $this->userId === null;
    }

    public function can(string $permission): bool
    {
        return in_array(self::ALL_PERMISSIONS, $this->permissions, true)
            || in_array($permission, $this->permissions, true);
    }

    /** Super Admin (atau sistem): memegang semua izin. */
    public function hasAllPermissions(): bool
    {
        return in_array(self::ALL_PERMISSIONS, $this->permissions, true);
    }

    public function user(): ?User
    {
        return $this->userId === null ? null : User::find($this->userId);
    }
}
