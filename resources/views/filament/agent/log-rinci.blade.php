{{-- Rincian satu panggilan tool MCP. Input sudah dimasking saat dicatat (Masker::payload). --}}
<div style="display:grid; gap:.75rem; min-width:0" class="nq-konfig-mcp">
    <div style="display:flex; flex-wrap:wrap; gap:.5rem; align-items:center">
        <x-nq.risiko :risiko="$log->risiko" />
        <span class="nq-redup">Agent {{ $log->token->nama }} · {{ number_format($log->durasi_ms, 0, ',', '.') }} ms</span>
    </div>
    @if ($log->audit_log_id)<p class="nq-redup">Audit log #<span class="nq-angka">{{ $log->audit_log_id }}</span></p>@endif
    @if ($log->agent_aksi_id)<p class="nq-redup">Pengajuan persetujuan #<span class="nq-angka">{{ $log->agent_aksi_id }}</span></p>@endif
    <div style="font-size:.875rem; font-weight:600">Input (dimasking)</div>
    <pre>{{ json_encode($log->input ?? [], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
</div>
