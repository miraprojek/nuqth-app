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
    ) {}

    /**
     * Actor untuk user manusia.
     *
     * Fase 0: user aktif mendapat semua izin (lihat docs/DECISIONS.md D-008).
     * Fase 1 menggantinya dengan izin dari spatie/laravel-permission.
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
            permissions: $user->isActive() ? [self::ALL_PERMISSIONS] : [],
            ip: $ip,
            userAgent: $userAgent,
        );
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

    public function user(): ?User
    {
        return $this->userId === null ? null : User::find($this->userId);
    }
}
