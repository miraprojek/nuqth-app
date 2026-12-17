{{-- Antrean Persetujuan AI Agent (Fase 12, D-127) — Zona Operasional: kartu bento putih, lencana risiko simbol + teks. --}}
<x-filament-panels::page>
    <div class="nq nq-antrean">
        <div class="nq-antrean-tab" role="tablist" aria-label="Tampilan antrean">
            <button type="button" role="tab" aria-selected="{{ $tab === 'menunggu' ? 'true' : 'false' }}" wire:click="pilihTab('menunggu')">
                Menunggu<span class="nq-angka">{{ number_format($jumlahMenunggu, 0, ',', '.') }}</span>
            </button>
            <button type="button" role="tab" aria-selected="{{ $tab === 'riwayat' ? 'true' : 'false' }}" wire:click="pilihTab('riwayat')">Riwayat</button>
        </div>

        @if ($daftar->isEmpty())
            <x-nq.empty-state :judul="$tab === 'menunggu' ? 'Tidak ada pengajuan menunggu' : 'Belum ada riwayat'" ikon="centang">
                {{ $tab === 'menunggu' ? 'Saat AI agent mengajukan tindakan R2 (mis. menerbitkan pengumuman atau tagihan), kartunya muncul di sini.' : 'Keputusan atas pengajuan agent tercatat di sini.' }}
            </x-nq.empty-state>
        @else
            @foreach ($daftar as $a)
                @php
                    $menunggu = $a->masihMenunggu();
                    $sisaJam = $menunggu ? (int) now()->diffInHours($a->kedaluwarsa_pada, true) : null;
                    $status = $menunggu ? 'menunggu' : ($a->status === \App\Models\AgentAksi::MENUNGGU ? 'kedaluwarsa' : $a->status);
                    $jenis = match ($status) { 'dieksekusi' => 'ok', 'ditolak', 'gagal' => 'danger', 'menunggu' => 'warn', default => 'netral' };
                    $baris = \App\Filament\Pages\Agent\AntreanPersetujuanAgent::barisPratinjau($a);
                @endphp
                <article @class(['nq-aksi-kartu', 'ring-2 ring-primary-500' => $aksi === $a->id]) data-status="{{ $status }}" wire:key="aksi-{{ $a->id }}" aria-labelledby="aksi-{{ $a->id }}-judul">
                    <header class="nq-aksi-kepala">
                        <div style="display:grid; gap:.35rem; min-width:0">
                            <div style="display:flex; flex-wrap:wrap; gap:.4rem; align-items:center">
                                <x-nq.risiko :risiko="$a->risiko" />
                                <x-nq.status :jenis="$jenis">{{ $a->statusLabel() }}</x-nq.status>
                            </div>
                            <h2 id="aksi-{{ $a->id }}-judul" class="nq-aksi-judul">{{ $a->ringkasan }}</h2>
                            <div class="nq-aksi-meta">
                                <span>Agent <strong>{{ $a->token->nama }}</strong></span>
                                <span>Penanggung jawab <strong>{{ $a->token->penanggungJawab->name }}</strong></span>
                                <span>Tool <code class="nq-kode">{{ $a->tool ?? '—' }}</code></span>
                                <span>Diajukan {{ $a->created_at->translatedFormat('j M Y, H:i') }}</span>
                            </div>
                        </div>
                        @if ($menunggu)
                            <span class="nq-hitung-mundur" data-dekat="{{ $sisaJam !== null && $sisaJam < 12 ? 1 : 0 }}">Kedaluwarsa dalam {{ $sisaJam }} jam</span>
                        @endif
                    </header>

                    @if (($a->dampak['orang'] ?? null) !== null || ($a->dampak['rupiah'] ?? null) !== null)
                        <dl class="nq-aksi-dampak" aria-label="Dampak">
                            @if (($a->dampak['orang'] ?? null) !== null)
                                <div><dt>Orang terdampak</dt><dd>{{ number_format((int) $a->dampak['orang'], 0, ',', '.') }}</dd></div>
                            @endif
                            @if (($a->dampak['rupiah'] ?? null) !== null)
                                <div><dt>Total</dt><dd>Rp {{ number_format((int) $a->dampak['rupiah'], 0, ',', '.') }}</dd></div>
                            @endif
                        </dl>
                    @endif

                    @if ($a->alasan)
                        <div class="nq-aksi-alasan"><span>Alasan dari agent (teks tak tepercaya)</span>{{ $a->alasan }}</div>
                    @endif

                    @if ($baris !== [] || ($a->pratinjau['pesan'] ?? null))
                        <details @if ($menunggu) open @endif>
                            <summary style="cursor:pointer; font-size:var(--nq-teks-sm); font-weight:600">Pratinjau hasil (dry-run){{ ($a->pratinjau['pesan'] ?? null) ? ' · '.$a->pratinjau['pesan'] : '' }}</summary>
                            @if ($baris !== [])
                                <div class="nq-aksi-pratinjau" style="margin-top:.5rem">
                                    <table>
                                        <tbody>
                                            @foreach ($baris as $k => $v)
                                                <tr><th scope="row">{{ $k }}</th><td>{{ \Illuminate\Support\Str::limit($v, 160) }}</td></tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            @endif
                        </details>
                    @endif

                    @if (! $menunggu && ($a->catatan || $a->pemutus))
                        <p class="nq-aksi-meta">
                            @if ($a->pemutus)<span>Diputuskan <strong>{{ $a->pemutus->name }}</strong> · {{ $a->diputuskan_pada?->translatedFormat('j M Y, H:i') }}</span>@endif
                            @if ($a->catatan)<span>Catatan: {{ $a->catatan }}</span>@endif
                        </p>
                    @endif

                    @if ($menunggu && $bolehPutus)
                        <footer class="nq-aksi-kaki">
                            <span class="nq-redup">Dijalankan ulang dengan validasi &amp; izin terbaru saat Anda menyetujui.</span>
                            <div class="nq-aksi-tombol">
                                {{ ($this->tolakAction)(['aksi' => $a->id]) }}
                                {{ ($this->setujuiAction)(['aksi' => $a->id]) }}
                            </div>
                        </footer>
                    @endif
                </article>
            @endforeach

            {{ $daftar->links() }}
        @endif
    </div>

</x-filament-panels::page>
