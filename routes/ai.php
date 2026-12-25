<?php

use App\Http\Middleware\OtentikasiAgent;
use App\Mcp\Servers\PondokServer;
use Laravel\Mcp\Facades\Mcp;

/*
| Server MCP untuk AI agent (Fase 12, SPEC §13.2). Otentikasi Bearer token agent; batas laju kasar per token, D-237
| (batas panggilan tool ada di AgentTool). Stdio: `php artisan mcp:start nuqth` dengan env NUQTH_AGENT_TOKEN.
*/
Mcp::web('/mcp', PondokServer::class)->middleware([OtentikasiAgent::class, 'throttle:mcp']);

Mcp::local('nuqth', PondokServer::class);
