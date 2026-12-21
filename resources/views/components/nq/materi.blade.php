{{-- Materi campuran Arab/Latin (Tahap 12B): baris Arab murni RTL penuh (Amiri, line-height 2), potongan Arab di baris Latin inline. --}}
@props(['teks'])
<div {{ $attributes->class(['nq-materi']) }}>
    @foreach (\App\Support\TeksArab::segmen((string) $teks) as $baris)
        @if ($baris['arab'])
            <x-nq.arab tag="p">{{ implode(' ', array_column($baris['bagian'], 'teks')) }}</x-nq.arab>
        @elseif ($baris['bagian'] !== [])
            <p>@foreach ($baris['bagian'] as $b)@if ($b['arab'])<x-nq.arab>{{ $b['teks'] }}</x-nq.arab>@else{{ $b['teks'] }}@endif @endforeach</p>
        @endif
    @endforeach
</div>
