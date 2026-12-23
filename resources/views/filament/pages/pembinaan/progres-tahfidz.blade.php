@php use App\Filament\Pages\Pembinaan\ProgresTahfidz as P; use App\Support\Tahfidz\Mushaf; @endphp
<x-filament-panels::page>
    <div class="nq-pb">
        <x-filament::section>
            <div class="nq-pb-filter">
                <label class="nq-pb-label"><span>Kelas</span>
                    <x-filament::input.wrapper>
                        <x-filament::input.select wire:model.live="kelasId">
                            <option value="">Semua kelas</option>
                            @foreach ($kelasPilihan as $id => $nama)<option value="{{ $id }}">{{ $nama }}</option>@endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </label>
                <label class="nq-pb-label"><span>Halaqah</span>
                    <x-filament::input.wrapper>
                        <x-filament::input.select wire:model.live="halaqahId">
                            <option value="">Semua halaqah</option>
                            @foreach ($halaqahPilihan as $id => $nama)<option value="{{ $id }}">{{ $nama }}</option>@endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </label>
                <label class="nq-pb-label"><span>Cari {{ mb_strtolower(istilah('santri')) }}</span>
                    <x-filament::input.wrapper>
                        <x-filament::input type="search" wire:model.live.debounce.400ms="cari" placeholder="Nama atau NIS" />
                    </x-filament::input.wrapper>
                </label>
            </div>
            <div class="nq-pb-chip" role="group" aria-label="Saring status">
                @foreach (['' => 'Semua', 'ok' => P::labelStatus('ok'), 'warn' => P::labelStatus('warn'), 'danger' => P::labelStatus('danger'), 'netral' => P::labelStatus('netral')] as $k => $label)
                    <button type="button" wire:click="$set('status', '{{ $k }}')" @class(['nq-pb-chip-btn', 'nq-aktif' => $status === $k]) aria-pressed="{{ $status === $k ? 'true' : 'false' }}">
                        @if ($k !== '')<span class="nq-pb-chip-simbol" aria-hidden="true">{{ P::simbolStatus($k) }}</span>@endif{{ $label }} @if ($k !== '')<span class="nq-angka">{{ $ringkas[$k] ?? 0 }}</span>@endif
                    </button>
                @endforeach
            </div>
        </x-filament::section>

        @if ($detail !== null)
            <section class="nq-pb-kartu" wire:key="detail-{{ $detail['santri']->id }}" aria-labelledby="judul-detail">
                <header class="nq-pb-kartu-kepala">
                    <div>
                        <h2 id="judul-detail" class="nq-pb-judul">{{ $detail['santri']->nama }}</h2>
                        <p class="nq-pb-sub"><span class="nq-kode">{{ $detail['santri']->nis }}</span> · {{ $detail['santri']->kelas?->nama ?? '—' }}
                            @if ($detail['btq']) · BTQ: {{ $detail['btq']->level?->nama }} @endif</p>
                    </div>
                    <div class="nq-pb-aksi">
                        @if ($bolehCetak)
                            <x-filament::button tag="a" size="sm" icon="heroicon-o-printer" :href="route('filament.admin.pembinaan.raport-tahfidz', $detail['santri']->id)" target="_blank">Raport tahfidz</x-filament::button>
                        @endif
                        <x-filament::button size="sm" color="gray" wire:click="pilih(null)">Tutup</x-filament::button>
                    </div>
                </header>

                <div class="nq-pb-statistik">
                    <div><span class="nq-pb-angka-besar nq-angka">{{ $detail['juz_penuh'] }}</span><span>juz penuh</span></div>
                    <div><span class="nq-pb-angka-besar nq-angka">{{ number_format($detail['ayat_hafal'], 0, ',', '.') }}</span><span>dari {{ number_format(Mushaf::JUMLAH_AYAT, 0, ',', '.') }} ayat</span></div>
                    <div><span class="nq-pb-angka-besar nq-angka">{{ number_format($detail['persen_total'], 1, ',', '.') }}%</span><span>dari 30 juz</span></div>
                    <div>
                        <span class="nq-pb-angka-besar nq-angka">{{ $detail['persen_target'] === null ? '—' : number_format($detail['persen_target'], 1, ',', '.').'%' }}</span>
                        <span>target {{ $detail['target'] ?? 'belum ditetapkan' }}</span>
                        <x-nq.status :jenis="$detail['status'] === 'netral' ? 'netral' : $detail['status']">{{ P::labelStatus($detail['status']) }}</x-nq.status>
                    </div>
                </div>

                <ol class="nq-juz-peta" aria-label="Peta 30 juz">
                    @foreach ($juz as $j)
                        @php $persen = P::persenJuz($j, $detail['per_juz'][$j - 1] ?? 0); @endphp
                        <li @class(['nq-juz', 'nq-juz-penuh' => $persen >= 100, 'nq-juz-sebagian' => $persen > 0 && $persen < 100, 'nq-juz-target' => in_array($j, $detail['juz_target'], true)])
                            style="--p: {{ $persen }}%; --i: {{ $j - 1 }}" title="Juz {{ $j }}: {{ $persen }}%">
                            <span class="nq-juz-no nq-angka">{{ $j }}</span>
                            <span class="nq-juz-persen nq-angka">@if ($persen >= 100)✓ @endif{{ $persen }}%</span>
                        </li>
                    @endforeach
                </ol>
                <p class="nq-pb-bantuan"><span class="nq-juz-contoh nq-juz-penuh" aria-hidden="true"></span> ✓ juz hafal penuh &nbsp; <span class="nq-juz-contoh nq-juz-sebagian" aria-hidden="true"></span> sebagian (persen tertulis) &nbsp; <span class="nq-juz-contoh nq-juz-target" aria-hidden="true"></span> juz target tahun ini</p>

                <div class="nq-pb-dua">
                    <div>
                        <h3 class="nq-pb-subjudul">Setoran terakhir</h3>
                        @forelse ($detail['setoran'] as $s)
                            <div class="nq-pb-setoran" wire:key="setoran-{{ $s->id }}">
                                <x-nq.arab class="nq-pb-surah">{{ Mushaf::surah($s->surah_awal)['nama_arab'] ?? '' }}</x-nq.arab>
                                <div>
                                    <strong>{{ $s->rentang() }}</strong>
                                    <span class="nq-pb-sub">{{ $s->tanggal->translatedFormat('j M Y') }} · {{ $s->jenis->getLabel() }} · <span class="nq-angka">{{ $s->jumlah_ayat }}</span> ayat</span>
                                </div>
                                <x-nq.status :jenis="$s->lulus ? 'ok' : 'danger'">{{ $s->predikat }}</x-nq.status>
                                @if ($s->catatan)<p class="nq-pb-catatan">{{ $s->catatan }}</p>@endif
                                @include('filament.pages.pembinaan._audio-setoran')
                            </div>
                        @empty
                            <x-nq.empty-state ikon="kosong">Belum ada setoran.</x-nq.empty-state>
                        @endforelse
                    </div>
                    <div>
                        <h3 class="nq-pb-subjudul">Ujian tasmi'</h3>
                        @forelse ($detail['tasmi'] as $t)
                            <div class="nq-pb-setoran">
                                <span class="nq-pb-lencana-juz nq-angka">Juz {{ $t->juz }}</span>
                                <span class="nq-pb-sub">{{ $t->tanggal->translatedFormat('j M Y') }} · nilai <span class="nq-angka">{{ number_format((float) $t->nilai_akhir, 1, ',', '.') }}</span></span>
                                <x-nq.status :jenis="$t->lulus ? 'ok' : 'danger'">{{ $t->predikat }}</x-nq.status>
                            </div>
                        @empty
                            <x-nq.empty-state ikon="kosong">Belum ada ujian tasmi'.</x-nq.empty-state>
                        @endforelse
                    </div>
                </div>
            </section>
        @endif

        @if ($baris->isEmpty())
            <x-nq.empty-state ikon="orang" judul="Belum ada data">Tidak ada {{ mb_strtolower(istilah('santri')) }} yang cocok dengan saringan ini.</x-nq.empty-state>
        @else
            <div class="nq-pb-tabel-wadah">
                <table class="nq-pb-tabel">
                    <thead>
                        <tr>
                            <th>{{ istilah('santri') }}</th>
                            <th>30 juz</th>
                            <th class="nq-pb-num">Juz penuh</th>
                            <th class="nq-pb-num">Ayat</th>
                            <th class="nq-pb-num">Target</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($baris as $b)
                            <tr wire:key="pt-{{ $b['santri_id'] }}" @class(['nq-aktif' => $santriId === $b['santri_id']])>
                                <td>
                                    <button type="button" class="nq-pb-nama" wire:click="pilih({{ $b['santri_id'] }})">{{ $b['nama'] }}</button>
                                    <span class="nq-pb-sub"><span class="nq-kode">{{ $b['nis'] }}</span> · {{ $b['kelas'] ?? '—' }}</span>
                                </td>
                                <td>
                                    <span class="nq-juz-bilah" role="img" aria-label="{{ $b['juz_penuh'] }} juz penuh dari 30">
                                        @foreach ($juz as $j)
                                            @php $p = P::persenJuz($j, $b['per_juz'][$j - 1] ?? 0); @endphp
                                            <i @class(['nq-penuh' => $p >= 100, 'nq-sebagian' => $p > 0 && $p < 100])></i>
                                        @endforeach
                                    </span>
                                </td>
                                <td class="nq-pb-num nq-angka">{{ $b['juz_penuh'] }}</td>
                                <td class="nq-pb-num nq-angka">{{ number_format($b['ayat_hafal'], 0, ',', '.') }}</td>
                                <td class="nq-pb-num nq-angka">{{ $b['persen_target'] === null ? '—' : number_format($b['persen_target'], 0).'%' }}</td>
                                <td><x-nq.status :jenis="$b['status']">{{ P::labelStatus($b['status']) }}</x-nq.status></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($terpotong)
                <p class="nq-pb-bantuan">Menampilkan {{ P::BATAS }} {{ mb_strtolower(istilah('santri')) }} pertama. Persempit dengan saringan kelas atau halaqah.</p>
            @endif
        @endif
    </div>
</x-filament-panels::page>
