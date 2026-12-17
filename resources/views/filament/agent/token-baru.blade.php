{{-- Token agent sekali tampil + konfigurasi klien MCP yang sudah terisi (Claude Code & Hermes). --}}
@php
    $slug = \Illuminate\Support\Str::slug($nama !== '' ? $nama : 'nuqth', '-');
    $claude = 'claude mcp add --transport http '.$slug.' '.$url.' --header "Authorization: Bearer '.$token.'"';
    $hermes = json_encode(['mcp_servers' => [$slug => ['url' => $url, 'headers' => ['Authorization' => 'Bearer '.$token]]]], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
@endphp
<div class="nq-konfig-mcp" style="display:grid; gap:1rem; min-width:0">
    @include('filament.integrasi.rahasia', ['judul' => 'Token (header Authorization: Bearer …)', 'nilai' => $token, 'catatan' => null])
    <div style="display:grid; gap:.4rem; min-width:0">
        <div style="font-size:.875rem; font-weight:600">Claude Code</div>
        <pre>{{ $claude }}</pre>
    </div>
    <div style="display:grid; gap:.4rem; min-width:0">
        <div style="font-size:.875rem; font-weight:600">Hermes / klien MCP lain (HTTP)</div>
        <pre>{{ $hermes }}</pre>
    </div>
    <p style="font-size:.75rem; opacity:.75">Panggil <code>sistem_whoami</code> dulu untuk memastikan skop. Panduan lengkap: docs/AGENT.md.</p>
</div>
