{{-- Teks bebas Arab/Latin untuk dompdf: baris Arab dibentuk & rata kanan (ArabPdf, D-057). $teks, $maks = karakter Arab per baris. --}}
@foreach (\App\Support\TeksArab::segmen((string) $teks) as $baris)
    @if ($baris['arab'])
        <div class="ar-kecil kanan">{!! \App\Support\Dokumen\ArabPdf::tampil(implode(' ', array_column($baris['bagian'], 'teks')), $maks ?? 90) !!}</div>
    @elseif ($baris['bagian'] !== [])
        <div>@foreach ($baris['bagian'] as $b)@if ($b['arab'])<span class="ar-kecil">{!! \App\Support\Dokumen\ArabPdf::tampil($b['teks']) !!}</span>@else{{ $b['teks'] }}@endif @endforeach</div>
    @endif
@endforeach
