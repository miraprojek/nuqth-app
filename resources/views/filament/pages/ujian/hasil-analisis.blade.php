<section class="nq-akd-lembar" aria-label="Analisis butir">
    <div class="nq-akd-bilah">
        <div class="nq-akd-info">
            @if ($analisis)
                <strong class="nq-angka">{{ $analisis['peserta'] }} peserta</strong>
                <span class="nq-angka">Reliabilitas (alfa Cronbach): {{ $analisis['reliabilitas'] === null ? 'tidak dapat dihitung' : $tampil($analisis['reliabilitas']) }}</span>
                <span class="nq-angka">Dihitung {{ $ujian->analisis_pada?->translatedFormat('d M Y H.i') }}</span>
            @else
                <span>Hanya peserta yang sudah selesai yang dihitung.</span>
            @endif
        </div>
        @if ($bisaKoreksi && $ringkas['selesai'] > 0)
            <x-filament::button size="sm" icon="heroicon-o-calculator" wire:click="hitungAnalisis">{{ $analisis ? 'Hitung ulang' : 'Hitung analisis' }}</x-filament::button>
        @endif
    </div>

    @if (! $analisis)
        <x-nq.empty-state ikon="heroicon-o-chart-bar" judul="Analisis belum dihitung">Analisis menunjukkan soal yang terlalu sukar, tidak membedakan, atau pengecohnya tidak dipilih.</x-nq.empty-state>
    @else
        <div class="nq-akd-gulir" tabindex="0" role="region" aria-label="Tabel analisis butir">
            <table class="nq-tabel">
                <thead><tr><th>Soal</th><th class="nq-kanan">Kesukaran (P)</th><th class="nq-kanan">Daya pembeda (D)</th><th>Pilihan peserta</th><th>Rekomendasi</th></tr></thead>
                <tbody>
                    @foreach ($analisis['butir'] as $b)
                        <tr>
                            <td><strong class="nq-angka">{{ $b['nomor'] }}</strong> <span class="nq-uj-cuplikan" dir="auto">{{ \Illuminate\Support\Str::limit($pertanyaan[$b['soal_id']] ?? '', 90) }}</span></td>
                            <td class="nq-kanan">{{ $tampil($b['p']) }}<br><small>{{ $b['kesukaran'] ?? '—' }}</small></td>
                            <td class="nq-kanan">{{ $tampil($b['d']) }}<br><small>{{ $b['pembeda'] ?? '—' }}</small></td>
                            <td>
                                @forelse ($b['pengecoh'] as $o)
                                    <span @class(['nq-uj-pengecoh nq-angka', 'nq-uj-benar' => $o['kunci'], 'nq-uj-mati' => ! $o['efektif']])>{{ $o['k'] }}{{ $o['kunci'] ? ' ✓' : ($o['efektif'] ? '' : ' ✗') }} {{ $tampil($o['persen']) }}%</span>
                                @empty
                                    —
                                @endforelse
                            </td>
                            <td><x-nq.status :jenis="['Diterima' => 'ok', 'Diterima, tinjau kesukaran' => 'info', 'Revisi soal' => 'warn', 'Ganti soal' => 'danger'][$b['rekomendasi']] ?? 'netral'">{{ $b['rekomendasi'] }}</x-nq.status></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <p class="nq-uj-isi nq-ringkas-ket">P di bawah 0,30 berarti sukar dan di atas 0,70 mudah. D di bawah 0,20 perlu direvisi. ✓ = kunci, ✗ = pengecoh dipilih kurang dari 5% peserta. Alfa Cronbach baru dihitung bila semua peserta mendapat soal yang sama dan seluruh uraian sudah dinilai.</p>
    @endif
</section>
