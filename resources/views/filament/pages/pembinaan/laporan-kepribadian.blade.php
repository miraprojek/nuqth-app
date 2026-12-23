<x-filament-panels::page>
    <div class="nq nq-dasbor nq-akd">
        <x-filament::section data-nq-tur="kepribadian-saring">
            <div class="nq-akd-filter">
                <label class="nq-akd-label"><span>Kelas</span><x-filament::input.wrapper><x-filament::input.select wire:model.live="kelasId">@foreach ($pilihan as $id => $label)<option value="{{ $id }}">{{ $label }}</option>@endforeach</x-filament::input.select></x-filament::input.wrapper></label>
                <label class="nq-akd-label"><span>Semester</span><x-filament::input.wrapper><x-filament::input.select wire:model.live="semester">@foreach (\App\Enums\Semester::cases() as $c)<option value="{{ $c->value }}">{{ $c->getLabel() }}</option>@endforeach</x-filament::input.select></x-filament::input.wrapper></label>
            </div>
        </x-filament::section>
        @if ($kelas === null)
            <x-filament::section><x-nq.empty-state ikon="kosong" judul="Belum ada kelas">Laporan muncul bila Anda wali kelas, atau membina kamar yang sudah berpenghuni.</x-nq.empty-state></x-filament::section>
        @else
            <x-nq.ringkas-angka label="Laporan terbit" :nilai="$laporan->filter->terbit()->count().'/'.$daftar->count()" :ket="'Catatan wali kelas terisi: '.$laporan->whereNotNull('catatan_wali_kelas')->count()" />
            {{-- Filament merender aksi tersembunyi sebagai tombol mati, jadi diperiksa dulu. --}}
            <x-filament::section :heading="'Daftar '.mb_strtolower(istilah('santri')).' '.$kelas->nama" data-nq-tur="kepribadian-daftar">
                <x-slot:afterHeader>
                    <div class="nq-pot-aksi" data-nq-tur="kepribadian-aksi">
                        @if ($this->cetakKelasAction->isVisible()){{ $this->cetakKelasAction }}@endif
                        @if ($this->terbitkanKelasAction->isVisible()){{ $this->terbitkanKelasAction }}@endif
                    </div>
                </x-slot:afterHeader>
                @if ($cetak !== null)
                    <p class="nq-pot-redup" style="margin-bottom: .75rem" @if (in_array($cetak->status, [\App\Enums\StatusCetak::Antre, \App\Enums\StatusCetak::Proses], true)) wire:poll.5s @endif>
                        Cetak terakhir {{ $cetak->created_at?->translatedFormat('j M Y H:i') }}: {{ $cetak->status->getLabel() }}, {{ $cetak->jumlah }} laporan.
                        @if ($cetak->path !== null)<a class="nq-pot-tautan" href="{{ route('filament.admin.kepribadian.massal', $cetak->id) }}" target="_blank" rel="noopener">Unduh PDF</a>
                        @elseif ($cetak->status === \App\Enums\StatusCetak::Selesai)PDF ditarik karena ada laporan yang berubah; cetak ulang.@endif
                    </p>
                @endif
                @if ($daftar->isEmpty())
                    <x-nq.empty-state ikon="kosong" :judul="'Belum ada '.mb_strtolower(istilah('santri'))">Kelas ini belum punya anggota aktif.</x-nq.empty-state>
                @else
                    <div class="nq-akd-gulir"><table class="nq-akd-tabel-biasa">
                        <thead><tr><th>Nama</th><th>{{ istilah('musyrif') }}</th><th>Wali kelas</th><th>Status</th><th>Aksi</th></tr></thead>
                        <tbody>@foreach ($daftar as $s)
                            @php($l = $laporan->get($s->id))
                            <tr wire:key="kpr-{{ $s->id }}">
                                <td>{{ $s->nama }}<br><span class="nq-pot-redup nq-angka">{{ $s->nis }}</span></td>
                                @foreach (['catatan_musyrif', 'catatan_wali_kelas'] as $k)<td><x-nq.status :jenis="filled($l?->$k) ? 'ok' : 'netral'">{{ filled($l?->$k) ? 'Terisi' : 'Belum' }}</x-nq.status></td>@endforeach
                                <td>@if ($l === null)<x-nq.status jenis="netral">Belum dibuat</x-nq.status>@else<x-nq.status :jenis="$l->terbit() ? 'ok' : 'warn'">{{ $l->status->getLabel() }}</x-nq.status>@endif</td>
                                <td><div class="nq-pot-aksi" style="justify-content: flex-start">
                                    @if ($l === null || ! $l->terbit())
                                        @if ($this->isiAction->isVisible()){{ ($this->isiAction)(['santri' => $s->id]) }}@endif
                                    @endif
                                    @if ($l !== null)
                                        @if (\App\Filament\Support\Aksi::bisa('kepribadian.cetak'))<a class="nq-pot-tautan" href="{{ route('filament.admin.kepribadian.laporan', $l->id) }}" target="_blank" rel="noopener" aria-label="{{ $l->terbit() ? 'Unduh PDF' : 'Pratinjau' }} {{ $s->nama }}">{{ $l->terbit() ? 'Unduh PDF' : 'Pratinjau' }}</a>@endif
                                        @if ($l->terbit() && $this->tarikAction->isVisible()){{ ($this->tarikAction)(['laporan' => $l->id]) }}@endif
                                        @if (! $l->terbit() && filled($l->catatan_wali_kelas) && $this->terbitkanAction->isVisible()){{ ($this->terbitkanAction)(['santri' => $s->id]) }}@endif
                                    @endif
                                </div></td>
                            </tr>
                        @endforeach</tbody>
                    </table></div>
                @endif
            </x-filament::section>
        @endif
    </div>
</x-filament-panels::page>
