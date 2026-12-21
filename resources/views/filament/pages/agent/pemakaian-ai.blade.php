{{-- Pemakaian & Pengaturan AI (Fase 12). Angka keuangan tabular-nums rata kanan; status penyedia ikon + teks. --}}
@php($rp = fn (int $n): string => 'Rp '.number_format($n, 0, ',', '.'))
<x-filament-panels::page>
    <div class="nq" style="display:grid; gap:1.25rem">
        <dl class="nq-ai-kpi" aria-label="Angka utama AI">
            <div><dt>Panggilan agent hari ini</dt><dd>{{ number_format($r['agent_hari_ini'], 0, ',', '.') }}</dd><small>tool MCP</small></div>
            <div class="nq-ai-kpi-aksen"><dt>Menunggu persetujuan</dt><dd>{{ number_format($r['agent_menunggu'], 0, ',', '.') }}</dd><small>aksi R2</small></div>
            <div><dt>Pertanyaan AI hari ini</dt><dd>{{ number_format($r['ai_hari_ini'], 0, ',', '.') }}</dd><small>Tutor, Pemandu, Bantuan</small></div>
            <div><dt>Token bulan ini</dt><dd>{{ number_format($r['token_bulan_ini'], 0, ',', '.') }}</dd></div>
            <div><dt>Biaya bulan ini</dt><dd>{{ $rp($r['biaya_bulan_ini']) }}</dd><small>estimasi</small></div>
            <div><dt>Sisa anggaran</dt><dd>{{ $r['sisa_anggaran'] === null ? 'Tanpa batas' : $rp($r['sisa_anggaran']) }}</dd>@if ($r['anggaran'] > 0)<small>dari {{ $rp($r['anggaran']) }}</small>@endif</div>
        </dl>

        <div style="display:grid; gap:1.25rem; grid-template-columns:repeat(auto-fit, minmax(min(100%, 26rem), 1fr))">
            <x-filament::section heading="Per fitur (bulan ini)">
                @if ($r['per_fitur'] === [])
                    <x-nq.empty-state judul="Belum ada pemakaian AI bulan ini" ikon="centang">Angka muncul setelah AI Tutor, Pemandu, atau Pusat Bantuan dipakai.</x-nq.empty-state>
                @else
                    <table class="nq-ai-tabel">
                        <thead><tr><th>Fitur</th><th class="nq-angka">Panggilan</th><th class="nq-angka">Token</th><th class="nq-angka">Biaya</th><th class="nq-angka">Gagal</th></tr></thead>
                        <tbody>
                            @foreach ($r['per_fitur'] as $f)
                                <tr>
                                    <td>{{ ['tutor' => 'AI Tutor', 'pemandu' => 'Pemandu AI', 'bantuan' => 'Pusat Bantuan', 'soal' => 'Bank soal', 'esai' => 'Saran skor esai'][$f['fitur']] ?? $f['fitur'] }}</td>
                                    <td class="nq-angka">{{ number_format($f['panggilan'], 0, ',', '.') }}</td>
                                    <td class="nq-angka">{{ number_format($f['token'], 0, ',', '.') }}</td>
                                    <td class="nq-angka">{{ $rp($f['biaya']) }}</td>
                                    <td class="nq-angka">{{ number_format($f['gagal'], 0, ',', '.') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </x-filament::section>

            <x-filament::section heading="Penyedia" description="Urutan aktif: {{ implode(' → ', \App\Integrations\Ai\PabrikPenyedia::urutan()) ?: 'cadangan lokal' }}">
                <table class="nq-ai-tabel">
                    <thead><tr><th>Penyedia</th><th>Status</th><th class="nq-angka">Panggilan</th><th class="nq-angka">Biaya</th></tr></thead>
                    <tbody>
                        @foreach ($r['per_penyedia'] as $p)
                            <tr>
                                <td>{{ $p['label'] }}</td>
                                <td>
                                    @if (! $p['terpasang'])
                                        <x-nq.status jenis="netral">Belum terpasang</x-nq.status>
                                    @elseif ($p['istirahat_sampai'])
                                        <x-nq.status jenis="warn">Istirahat s.d. {{ \Illuminate\Support\Carbon::createFromTimestamp($p['istirahat_sampai'])->timezone(config('app.timezone'))->format('H:i') }}</x-nq.status>
                                    @else
                                        <x-nq.status jenis="ok">Siap</x-nq.status>
                                    @endif
                                </td>
                                <td class="nq-angka">{{ number_format($p['panggilan'], 0, ',', '.') }}</td>
                                <td class="nq-angka">{{ $rp($p['biaya']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </x-filament::section>
        </div>

        <x-filament::section heading="Panggilan agent 14 hari terakhir">
            @php($maks = max(1, max(array_column($r['harian'], 'panggilan'))))
            <ol class="nq-grafik" aria-label="Panggilan tool agent per hari" data-nq-grafik>
                @foreach ($r['harian'] as $h)
                    @php($lbl = \Illuminate\Support\Carbon::parse($h['tanggal'])->translatedFormat('j/n'))
                    <li class="nq-grafik-hari" title="{{ $lbl }}: {{ $h['panggilan'] }} panggilan">
                        <span class="nq-grafik-nilai nq-angka">{{ number_format($h['panggilan'], 0, ',', '.') }}</span>
                        <span class="nq-grafik-batang" style="height: {{ round($h['panggilan'] / $maks * 8, 2) }}rem; background: var(--nuqth-primary)"></span>
                        <span class="nq-grafik-tanggal">{{ $lbl }}</span>
                    </li>
                @endforeach
            </ol>
        </x-filament::section>
    </div>
</x-filament-panels::page>
