{{-- Teks jawaban/pertanyaan AI Tutor: baris Arab penuh → paragraf <x-nq.arab tag="p">; campuran → potongan inline (D-131). --}}
@foreach (\App\Support\TeksArab::segmen($teks) as $baris)
    @if ($baris['bagian'] === [])
        @continue
    @elseif ($baris['arab'])
        <x-nq.arab tag="p">{{ collect($baris['bagian'])->pluck('teks')->implode(' ') }}</x-nq.arab>
    @else
        <p>@foreach ($baris['bagian'] as $b)@if ($b['arab'])<x-nq.arab>{{ $b['teks'] }}</x-nq.arab>@else{{ $b['teks'] }}@endif @endforeach</p>
    @endif
@endforeach
