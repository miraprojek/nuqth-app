<?php

namespace App\Mcp;

use App\Agent\Actor;
use App\Agent\Channel;
use App\Api\Skop;
use App\Models\AgentToken;
use App\Models\User;

/**
 * Konteks satu sesi agent MCP (D-125): token + Actor agent (izin = izin penanggung jawab ∩ skop token, tanpa wildcard).
 *
 * HTTP: dipasang middleware `agent.token`. Stdio (`php artisan mcp:start nuqth`): dibaca lazim dari env `NUQTH_AGENT_TOKEN`.
 * Juga membawa data panggilan berjalan (tool, alasan, ringkasan) untuk antrean persetujuan R2.
 */
final class AgentKonteks
{
    private static ?self $saatIni = null;

    private static bool $sudahCobaEnv = false;

    public ?string $tool = null;

    public ?string $alasan = null;

    public ?string $ringkasan = null;

    public ?string $idempotencyKey = null;

    public function __construct(public readonly AgentToken $token, public readonly Actor $actor) {}

    public static function dariToken(AgentToken $token, ?string $ip = null, ?string $userAgent = null): self
    {
        /** @var User $pj */
        $pj = $token->penanggungJawab;
        $izin = $pj->isActive() ? Skop::izinEfektif($pj, $token->skop) : [];

        return new self($token, new Actor(
            userId: $pj->id,
            channel: Channel::Mcp,
            agentTokenId: $token->id,
            permissions: $izin,
            maxDirectRisk: $token->risiko_maks,
            ip: $ip,
            userAgent: $userAgent,
        ));
    }

    public static function pasang(?self $konteks): void
    {
        self::$saatIni = $konteks;
    }

    public static function lupakan(): void
    {
        self::$saatIni = null;
        self::$sudahCobaEnv = false;
    }

    public static function saatIni(): ?self
    {
        if (self::$saatIni === null && ! self::$sudahCobaEnv && app()->runningInConsole() && ! app()->runningUnitTests()) {
            self::$sudahCobaEnv = true;
            $polos = (string) config('nuqth.agent.token_stdio', '');
            $token = $polos === '' ? null : AgentToken::temukan($polos);

            if ($token !== null && self::masalah($token, null) === null) {
                self::$saatIni = self::dariToken($token, '127.0.0.1', 'stdio');
            }
        }

        return self::$saatIni;
    }

    /**
     * Kode masalah token, atau null bila boleh dipakai.
     *
     * @return 'dicabut'|'kedaluwarsa'|'ip_ditolak'|'penanggung_jawab_nonaktif'|null
     */
    public static function masalah(AgentToken $token, ?string $ip): ?string
    {
        $pj = $token->penanggungJawab;

        return match (true) {
            $token->dicabut() => 'dicabut',
            $token->kedaluwarsa() => 'kedaluwarsa',
            ! $token->ipDiizinkan($ip) => 'ip_ditolak',
            ! $pj->isActive() => 'penanggung_jawab_nonaktif',
            default => null,
        };
    }

    public function punyaSkop(string $skop): bool
    {
        return $skop === '' || in_array($skop, $this->token->skop, true);
    }
}
