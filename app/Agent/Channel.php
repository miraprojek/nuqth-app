<?php

namespace App\Agent;

/**
 * Kanal asal sebuah tindakan (SPEC §2 prinsip 2, §4.1).
 */
enum Channel: string
{
    case Web = 'web';
    case Api = 'api';
    case Mcp = 'mcp';
    case System = 'system';
    case Perangkat = 'perangkat';

    public function label(): string
    {
        return match ($this) {
            self::Web => 'Web',
            self::Api => 'API',
            self::Mcp => 'MCP (AI agent)',
            self::System => 'Sistem',
            self::Perangkat => 'Perangkat absen',
        };
    }
}
