<?php

namespace App\Mcp\Resources;

use App\Mcp\AgentKonteks;
use Illuminate\Auth\AuthenticationException;
use Laravel\Mcp\Server\Resource;

/** Resource MCP hanya terdaftar/terbaca bila token agent sah (D-126). */
abstract class SumberAgent extends Resource
{
    protected string $mimeType = 'text/markdown';

    public function shouldRegister(): bool
    {
        return AgentKonteks::saatIni() !== null;
    }

    protected function konteks(): AgentKonteks
    {
        return AgentKonteks::saatIni() ?? throw new AuthenticationException('Token agent tidak valid.');
    }
}
