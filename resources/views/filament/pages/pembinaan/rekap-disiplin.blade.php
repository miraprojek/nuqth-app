@php use App\Filament\Pages\Pembinaan\RekapDisiplin as R; @endphp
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
                <label class="nq-pb-label"><span>Cari {{ mb_strtolower(istilah('santri')) }}</span>
                    <x-filament::input.wrapper>
                        <x-filament::input type="search" wire:model.live.debounce.400ms="cari" placeholder="Nama atau NIS" />
                    </x-filament::input.wrapper>
                </label>
            </div>
            <div class="nq-pb-chip" role="group" aria-label="Saring lampu">
                @foreach (['' => 'Yang punya catatan', 'ok' => R::labelLampu('ok'), 'warn' => R::labelLampu('warn'), 'danger' => R::labelLampu('danger')] as $k => $label)
                    <button type="button" wire:click="$set('lampu', '{{ $k }}')" @class(['nq-pb-chip-btn', 'nq-aktif' => $lampu === $k]) aria-pressed="{{ $lampu === $k ? 'true' : 'false' }}">
                        @if ($k !== '')<span class="nq-pb-chip-simbol" aria-hidden="true">{{ R::simbolLampu($k) }}</span>@endif{{ $label }} @if ($k !== '')<span class="nq-angka">{{ $ringkas[$k] ?? 0 }}</span>@endif
                    </button>
                @endforeach
                <x-nq.status jenis="info">Surat panggilan berjalan <span class="nq-angka">{{ $suratBerjalan }}</span></x-nq.status>
            </div>
        </x-filament::section>

        @if ($tindakan->isNotEmpty())
            <x-filament::section heading="Tindakan disiplin menunggu penanganan" icon="heroicon-o-bell-alert">
                @foreach ($tindakan as $t)
                    <div class="nq-pb-setoran" wire:key="td-{{ $t->id }}">
                        <x-nq.status :jenis="$t->tindakan->butuhSurat() ? 'danger' : 'warn'">{{ $t->tindakan->getLabel() }}</x-nq.status>
                        <div>
                            <strong>{{ $t->santri?->nama }}</strong>
                            <span class="nq-pb-sub">{{ $t->tanggal->translatedFormat('j M Y') }} · poin bersih <span class="nq-angka">{{ $t->poin_saat_itu }}</span>
                                @if ($t->suratPanggilan) · surat <span class="nq-kode">{{ $t->suratPanggilan->nomor ?? 'draf' }}</span>@endif</span>
                        </div>
                        @if ($t->suratPanggilan?->pdf_path)
                            <x-filament::link :href="route('filament.admin.pembinaan.surat-panggilan', $t->suratPanggilan->id)" target="_blank" icon="heroicon-o-document-arrow-down" size="sm">PDF</x-filament::link>
                        @endif
                        {{ ($this->selesaikanAction)(['id' => $t->id]) }}
                    </div>
                @endforeach
            </x-filament::section>
        @endif

        @if ($baris->isEmpty())
            <x-nq.empty-state ikon="centang" judul="Belum ada catatan poin">Pelanggaran dan prestasi yang dicatat akan terekap di sini.</x-nq.empty-state>
        @else
            <div class="nq-pb-tabel-wadah">
                <table class="nq-pb-tabel">
                    <thead>
                        <tr>
                            <th>{{ istilah('santri') }}</th>
                            <th class="nq-pb-num">Pelanggaran</th>
                            <th class="nq-pb-num">Prestasi</th>
                            <th class="nq-pb-num">Poin bersih</th>
                            <th>Status</th>
                            <th>Ambang berikutnya</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($baris as $b)
                            <tr wire:key="rd-{{ $b['santri']->id }}">
                                <td>{{ $b['santri']->nama }} <span class="nq-pb-sub"><span class="nq-kode">{{ $b['santri']->nis }}</span> · {{ $b['santri']->kelas?->nama ?? '—' }}</span></td>
                                <td class="nq-pb-num nq-angka">{{ $b['pelanggaran'] }}</td>
                                <td class="nq-pb-num nq-angka">{{ $b['prestasi'] > 0 ? '−'.$b['prestasi'] : '0' }}</td>
                                <td class="nq-pb-num nq-angka"><strong>{{ $b['bersih'] }}</strong></td>
                                <td><x-nq.status :jenis="$b['lampu']">{{ R::labelLampu($b['lampu']) }}</x-nq.status></td>
                                <td class="nq-pb-sub">
                                    @if ($b['berikut']) <span class="nq-angka">{{ $b['berikut']['sisa'] }}</span> poin lagi → {{ $b['berikut']['label'] }} @else — @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="nq-pb-bantuan">Poin bersih = poin pelanggaran − poin prestasi pada tahun ajaran aktif. Saat poin melewati ambang surat panggilan, surat panggilan {{ mb_strtolower(istilah('wali')) }} diterbitkan otomatis.</p>
        @endif
    </div>
</x-filament-panels::page>
