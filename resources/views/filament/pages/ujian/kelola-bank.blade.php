<x-filament-panels::page>
    <div class="nq-akd nq-uj">
        <div class="nq-uj-bento">
            <x-nq.ringkas-angka label="Jumlah soal" :nilai="$soal->count()" :ket="$perJenis->map(fn ($n, $j) => $j.' '.$n)->implode(' · ') ?: 'Belum ada soal'" />
            <x-nq.ringkas-angka label="Total bobot" :nilai="rtrim(rtrim(number_format($totalBobot, 2, ',', '.'), '0'), ',')" ket="Nilai akhir = skor ÷ total bobot × 100" />
            <x-nq.ringkas-angka label="Status" :nilai="$bank->terkunci() ? 'Terkunci' : 'Terbuka'" :ket="$bank->terkunci() ? 'Dikerjakan sejak '.$bank->dikunci_pada->translatedFormat('d M Y H.i').'. Duplikat bank untuk versi baru.' : 'Terkunci otomatis saat peserta pertama mulai.'" />
        </div>

        @forelse ($soal as $s)
            <article class="nq-akd-lembar nq-uj-soal" wire:key="soal-{{ $s->id }}" id="soal-{{ $s->id }}">
                <header class="nq-akd-bilah">
                    <div class="nq-uj-lencana">
                        <strong class="nq-angka">Soal {{ $s->nomor }}</strong>
                        <x-nq.status jenis="netral">{{ $s->jenis->getLabel() }}</x-nq.status>
                        <span class="nq-ringkas-ket nq-angka">Bobot {{ rtrim(rtrim(number_format((float) $s->bobot, 2, ',', '.'), '0'), ',') }}{{ $s->level_kognitif ? ' · '.$s->level_kognitif : '' }}{{ $s->mode_skor === \App\Enums\ModeSkor::Mutlak ? ' · Mutlak' : '' }}</span>
                    </div>
                    @if ($bisaUbah)
                        <div class="nq-uj-aksi">
                            <x-filament::icon-button icon="heroicon-o-chevron-up" color="gray" label="Naikkan soal {{ $s->nomor }}" wire:click="geser({{ $s->id }}, -1)" :disabled="$loop->first" />
                            <x-filament::icon-button icon="heroicon-o-chevron-down" color="gray" label="Turunkan soal {{ $s->nomor }}" wire:click="geser({{ $s->id }}, 1)" :disabled="$loop->last" />
                            {{ ($this->ubahAction)(['soal' => $s->id]) }}
                            {{ ($this->duplikatSoalAction)(['soal' => $s->id]) }}
                            {{ ($this->hapusSoalAction)(['soal' => $s->id]) }}
                        </div>
                    @endif
                </header>
                <x-cbt.pratinjau-soal :soal="$s" />
            </article>
        @empty
            <x-nq.empty-state ikon="heroicon-o-rectangle-stack" judul="Bank ini masih kosong">Tulis soal satu per satu, atau unduh template Excel lalu impor sekaligus.</x-nq.empty-state>
        @endforelse
    </div>
</x-filament-panels::page>
