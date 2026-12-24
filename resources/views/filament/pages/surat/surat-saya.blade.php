@php
    use App\Enums\SifatSurat;
    use App\Enums\StatusLayanan;
@endphp
<x-filament-panels::page>
    <div class="nq-ku nq-sub">
        <section class="nq-org-bagian" aria-label="Disposisi untuk saya" data-nq-tur="surat-disposisi">
            <h2>Disposisi untuk saya</h2>
            @forelse ($disposisi as $d)
                @php($selesai = $d->status === StatusLayanan::Selesai)
                @php($lewat = ! $selesai && $d->batas_waktu !== null && $d->batas_waktu->lt(today()))
                <details class="nq-org-amanah" wire:key="disposisi-{{ $d->id }}" @if (! $selesai) open @endif>
                    <summary>
                        <span><strong>{{ $d->surat->perihal }}</strong>
                            <span class="nq-ku-dampak-catatan"><span class="nq-kode">{{ $d->surat->nomor_agenda }}</span> · {{ $d->surat->pengirim }}</span>
                        </span>
                        <x-nq.status :jenis="$selesai ? 'ok' : ($lewat ? 'danger' : 'warn')">{{ $selesai ? 'Selesai' : ($lewat ? 'Lewat batas waktu' : $d->status->getLabel()) }}</x-nq.status>
                    </summary>
                    <div class="nq-org-tupoksi">
                        <p><strong>Dari {{ $d->dari?->name ?? '–' }}:</strong> {{ $d->instruksi }}</p>
                        <p class="nq-ku-dampak-catatan">
                            @if ($d->surat->sifat !== SifatSurat::Biasa){{ $d->surat->sifat->getLabel() }} · @endif
                            {{ $d->batas_waktu === null ? 'Tanpa batas waktu' : 'Batas waktu '.$d->batas_waktu->translatedFormat('j F Y') }}
                        </p>
                        @if ($d->surat->ringkasan)<p>{{ $d->surat->ringkasan }}</p>@endif
                        @foreach ($d->turunan as $t)
                            <p>Diteruskan ke <strong>{{ $t->kepada?->name ?? '–' }}</strong> <x-nq.status :jenis="$t->status === StatusLayanan::Selesai ? 'ok' : 'warn'">{{ $t->status->getLabel() }}</x-nq.status>@if ($t->catatan_tindak)<br>{{ $t->catatan_tindak }}@endif</p>
                        @endforeach
                        @if ($d->catatan_tindak)<p><strong>Tindak lanjut Anda:</strong> {{ $d->catatan_tindak }}</p>@endif
                        <div class="nq-surat-tombol">
                            @if ($d->surat->berkas)
                                <x-filament::button tag="a" size="sm" color="gray" :href="route('filament.admin.surat.masuk', $d->surat_masuk_id)" target="_blank">Buka surat</x-filament::button>
                            @endif
                            @if (! $selesai)
                                {{ ($this->teruskanAction)(['id' => $d->id]) }}
                                {{ ($this->selesaiAction)(['id' => $d->id]) }}
                            @endif
                        </div>
                    </div>
                </details>
            @empty
                <x-nq.empty-state judul="Belum ada disposisi">Surat yang didisposisikan kepada Anda akan tampil di sini.</x-nq.empty-state>
            @endforelse
        </section>

        <section class="nq-org-bagian" aria-label="Surat amanah saya" data-nq-tur="surat-spa">
            <h2>Surat amanah (SPA) saya</h2>
            @forelse ($spa as $s)
                <a class="nq-org-kartu nq-org-sop" wire:key="spa-{{ $s->id }}" href="{{ route('filament.admin.surat.resmi', $s->id) }}" target="_blank">
                    <span><span class="nq-org-jabatan">{{ $s->data['isi']['penerima']['amanah'] ?? $s->perihal }}</span> <span class="nq-ku-dampak-catatan"><span class="nq-kode">{{ $s->nomor }}</span> · {{ $s->tanggal->translatedFormat('j F Y') }}</span></span>
                    <x-nq.status jenis="ok">Sah, buka PDF</x-nq.status>
                </a>
            @empty
                <x-nq.empty-state judul="Belum ada SPA">Surat Pemberian Amanah Anda tampil di sini setelah disahkan.</x-nq.empty-state>
            @endforelse
        </section>
    </div>
</x-filament-panels::page>
