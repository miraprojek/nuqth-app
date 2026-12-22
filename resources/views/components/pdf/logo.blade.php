{{-- Logo bulat lembaga (data URI, proporsi dijaga); monogram bila logo belum diatur. --}}
@props(['src' => null, 'nama' => '', 'mm' => 18])
@php
    $src ??= \App\Support\Dokumen\MonogramPdf::dataUri($nama);
    [$w, $h] = @getimagesizefromstring((string) base64_decode(\Illuminate\Support\Str::after($src, 'base64,'))) ?: [1, 1];
    $skala = $mm / max($w, $h);
@endphp
<img src="{{ $src }}" alt="Logo" style="width: {{ round($w * $skala, 1) }}mm; height: {{ round($h * $skala, 1) }}mm; @if ($w === $h) border-radius: {{ $mm / 2 }}mm; @endif">
