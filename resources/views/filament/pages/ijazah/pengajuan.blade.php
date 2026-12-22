@php
    use App\Accounting\Rupiah;
    use App\Enums\StatusPengajuanIjazah as S;
    $lencana = fn (S $s): string => match ($s) { S::Diajukan => 'warn', S::Terverifikasi => 'info', S::Terbit => 'ok', S::Ditolak => 'danger' };
@endphp
<x-filament-panels::page>
    <div class="nq nq-dasbor nq-akd">
        @if ($p === null)
            <section class="nq-kpi">
                @foreach (S::cases() as $s)
                    <button type="button" class="nq-kpi-kartu" style="text-align:left; cursor:pointer" wire:click="$set('status', '{{ $status === $s->value ? '' : $s->value }}')" aria-pressed="{{ $status === $s->value ? 'true' : 'false' }}">
                        <span class="nq-kpi-label">{{ $s->getLabel() }}</span><strong class="nq-kpi-angka nq-angka">{{ $jumlah[$s->value] ?? 0 }}</strong>
                        <span class="nq-kpi-label">{{ $status === $s->value ? 'Sedang disaring' : 'Ketuk untuk menyaring' }}</span>
                    </button>
                @endforeach
            </section>
            @if ($daftar->isEmpty())
                <x-nq.empty-state ikon="kosong" judul="Belum ada pengajuan ijazah">Pengajuan dari Portal atau yang dibuat tata usaha tampil di sini.</x-nq.empty-state>
            @else
                <div class="nq-akd-lembar"><div class="nq-akd-gulir">
                    <table class="nq-akd-tabel-biasa">
                        <thead><tr><th>{{ istilah('santri') }}</th><th>Diajukan</th><th>Keuangan</th><th>Akademik</th><th>Status</th><th></th></tr></thead>
                        <tbody>
                        @foreach ($daftar as $d)
                            <tr wire:key="pj-{{ $d->id }}">
                                <td>{{ $d->santri->nama }} <span class="nq-kode" style="color:var(--nuqth-ink-muted)">{{ $d->santri->nis }}</span></td>
                                <td>{{ $d->diajukan_pada->translatedFormat('j M Y') }} · {{ $d->asal === 'portal' ? 'Portal' : 'Tata usaha' }}</td>
                                <td>{{ $d->keuangan_pada?->translatedFormat('j M Y') ?? '–' }}</td>
                                <td>{{ $d->akademik_pada?->translatedFormat('j M Y') ?? '–' }}</td>
                                <td><x-nq.status :jenis="$lencana($d->status)">{{ $d->status->getLabel() }}</x-nq.status>@if ($d->ijazah) <span class="nq-kode">{{ $d->ijazah->serial_no }}</span>@endif</td>
                                <td style="text-align:right"><x-filament::button size="sm" color="gray" wire:click="buka({{ $d->id }})">Periksa</x-filament::button></td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div></div>
            @endif
        @else
            <div class="nq-akd-lembar">
                <div class="nq-akd-bilah">
                    <div class="nq-akd-info"><strong>{{ $p->santri->nama }}</strong><span>{{ $p->santri->nis }} · {{ $p->unit->nama }}</span><x-nq.status :jenis="$lencana($p->status)">{{ $p->status->getLabel() }}</x-nq.status></div>
                    <div style="display:flex; gap:.5rem; flex-wrap:wrap">
                        <x-filament::button color="gray" icon="heroicon-m-arrow-left" wire:click="buka(null)">Daftar</x-filament::button>
                        @if ($p->ijazah)
                            <x-filament::button tag="a" icon="heroicon-m-printer" target="_blank" :href="route('filament.admin.ijazah.cetak', ['ijazah' => $p->ijazah->id])">Cetak ijazah</x-filament::button>
                        @else
                            <x-filament::button tag="a" color="gray" icon="heroicon-m-eye" target="_blank" :href="route('filament.admin.ijazah.pratinjau', ['pengajuan' => $p->id])">Pratinjau</x-filament::button>
                        @endif
                        {{ $this->keuanganAction }} {{ $this->akademikAction }} {{ $this->setujuiAction }} {{ $this->tolakAction }}
                    </div>
                </div>

                <ol class="nq-tahap" aria-label="Tahap pengajuan">
                    @foreach ([['Diajukan', $p->diajukan_pada, $p->diajukan_oleh], ['Keuangan', $p->keuangan_pada, $p->keuangan_oleh], ['Akademik', $p->akademik_pada, $p->akademik_oleh], $p->status === S::Ditolak ? ['Ditolak', $p->ditolak_pada, $p->ditolak_oleh] : ['Disetujui & terbit', $p->disetujui_pada, $p->disetujui_oleh]] as $n => [$nama, $waktu, $oleh])
                        <li class="nq-tahap-butir" data-selesai="{{ $waktu ? 'ya' : 'belum' }}">
                            <span class="nq-tahap-nomor" aria-hidden="true">{{ $waktu ? '✓' : $n + 1 }}</span>
                            <span><strong>{{ $nama }}</strong><small>{{ $waktu ? $waktu->translatedFormat('j M Y H:i').($oleh ? ' · '.($pemutus[$oleh] ?? '–') : '') : 'Menunggu' }}</small></span>
                        </li>
                    @endforeach
                </ol>

                @if ($p->alasan_tolak)<p class="nq-akd-bantuan"><strong>Alasan ditolak:</strong> {{ $p->alasan_tolak }}</p>@endif
                @if ($p->catatan)<p class="nq-akd-bantuan"><strong>Catatan pengaju:</strong> {{ $p->catatan }}</p>@endif
                @if ($kurangLembaga !== [])<p class="nq-akd-bantuan"><x-nq.status jenis="warn">Pengaturan ijazah belum lengkap</x-nq.status> {{ ucfirst(implode(', ', $kurangLembaga)) }}.</p>@endif

                <div class="nq-akd-gulir">
                    <table class="nq-akd-tabel-biasa">
                        <thead><tr><th>Syarat</th><th>Hasil</th><th>Rincian</th><th class="nq-akd-num">Nominal</th><th></th></tr></thead>
                        <tbody>
                        @foreach ($clearance as $c)
                            <tr wire:key="cl-{{ $c->syarat->value }}">
                                <td><strong>{{ $c->syarat->getLabel() }}</strong></td>
                                <td>
                                    @if ($c->terpenuhi)<x-nq.status jenis="ok">Terpenuhi</x-nq.status>
                                    @elseif ($c->lolos())<x-nq.status jenis="info">Dispensasi</x-nq.status>
                                    @else<x-nq.status jenis="danger">Tertahan</x-nq.status>@endif
                                </td>
                                <td>
                                    @foreach (array_slice($c->rincian ?? [], 0, 4) as $r)<div>{{ $r }}</div>@endforeach
                                    @if (count($c->rincian ?? []) > 4)<div>dan {{ count($c->rincian) - 4 }} lainnya</div>@endif
                                    @if ($c->dispensasi_pada)
                                        <div class="nq-akd-bantuan">Dispensasi {{ $pemutus[$c->dispensasi_oleh] ?? 'sistem' }}, {{ $c->dispensasi_pada->translatedFormat('j M Y') }}, sampai {{ Rupiah::format((int) $c->dispensasi_nominal) }}: {{ $c->dispensasi_alasan }}@if (! $c->lolos()) <strong>Gugur karena tanggungan bertambah.</strong>@endif</div>
                                    @endif
                                </td>
                                <td class="nq-akd-num nq-angka">{{ $c->nominal > 0 ? Rupiah::format($c->nominal) : '–' }}</td>
                                <td style="text-align:right">@if (! $c->lolos() && $c->syarat->bisaDispensasi()){{ ($this->dispensasiAction)(['syarat' => $c->syarat->value]) }}@endif</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                @if ($p->status->berjalan())<p class="nq-akd-bantuan">Hasil dibaca langsung dari data terbaru dan dihitung sekali lagi saat ijazah diterbitkan.</p>@endif
            </div>
        @endif
    </div>
    <x-filament-actions::modals />
</x-filament-panels::page>
