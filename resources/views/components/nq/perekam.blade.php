@props(['berkas', 'durasi', 'simpan' => null, 'label' => 'Rekaman setoran'])
@php $batas = \App\Support\Tahfidz\BerkasAudio::batas(); @endphp
{{-- `berkas` dan `durasi` = nama properti Livewire. `simpan` = metode yang dipanggil tombol Simpan; kosong bila ikut formulir. --}}
<div wire:ignore {{ $attributes->class('nq-rekam') }} role="group" aria-label="{{ $label }}"
    x-data="nqPerekam({ berkas: @js($berkas), durasi: @js($durasi), maksDetik: {{ $batas['rekam'] }}, maksDetikBerkas: {{ $batas['detik'] }}, maksByte: {{ $batas['byte'] }}, bitrate: {{ \App\Support\Tahfidz\BerkasAudio::BITRATE }} })">
    <div class="nq-rekam-baris" x-show="tahap === 'siap'">
        <button type="button" class="nq-rekam-btn nq-rekam-utama" x-on:click="mulai()" x-show="didukung"><span class="nq-rekam-titik" aria-hidden="true"></span>Rekam</button>
        <button type="button" class="nq-rekam-btn" x-on:click="$refs.pilih.click()">Unggah berkas suara</button>
        <span class="nq-rekam-ket">Maks. {{ intdiv($batas['rekam'], 60) }}{{ $batas['rekam'] % 60 ? ':'.sprintf('%02d', $batas['rekam'] % 60) : '' }} menit, {{ \App\Support\Format\AngkaId::nilai($batas['byte'] / 1048576, 0) }} MB</span>
    </div>
    <input type="file" x-ref="pilih" class="nq-rekam-sr" tabindex="-1" aria-hidden="true" accept="audio/*,.mp3,.m4a,.ogg,.webm,.wav" x-on:change="pilihBerkas($event)">
    <div class="nq-rekam-baris" x-show="tahap === 'rekam' || tahap === 'jeda'" x-cloak>
        <span class="nq-rekam-status"><span class="nq-rekam-titik" :class="{ 'nq-hidup': tahap === 'rekam' }" aria-hidden="true"></span><span x-text="tahap === 'rekam' ? 'Merekam' : 'Dijeda'"></span></span>
        <strong class="nq-angka nq-rekam-waktu" x-text="waktu(detik)"></strong>
        <span class="nq-rekam-level" aria-hidden="true"><i x-ref="level"></i></span>
        <button type="button" class="nq-rekam-btn" x-on:click="jedaLanjut()" x-text="tahap === 'rekam' ? 'Jeda' : 'Lanjut'"></button>
        <button type="button" class="nq-rekam-btn nq-rekam-utama" x-on:click="berhenti()">Stop</button>
    </div>
    <p class="nq-rekam-ingat" role="status" x-show="ingat !== ''" x-text="ingat" x-cloak></p>
    <div class="nq-rekam-baris" x-show="tahap === 'hasil'" x-cloak>
        <audio controls controlsList="nodownload" x-ref="putar" aria-label="Pratinjau {{ mb_strtolower($label) }}"></audio>
        <span class="nq-rekam-ket" role="status" x-text="unggah === null ? (terunggah ? 'Siap disimpan' : '') : 'Mengunggah ' + unggah + '%'"></span>
        <button type="button" class="nq-rekam-btn" x-on:click="ulang()">Rekam ulang</button>
        @if ($simpan)<button type="button" class="nq-rekam-btn nq-rekam-utama" x-bind:disabled="! terunggah" wire:click="{{ $simpan }}" wire:loading.attr="disabled" wire:target="{{ $simpan }}">Simpan rekaman</button>@endif
    </div>
    <p class="nq-rekam-galat" role="alert" x-show="galat !== ''" x-text="galat" x-cloak></p>
</div>
