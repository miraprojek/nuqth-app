{{-- Status EWS: ikon teks + label (tidak hanya warna). --}}
@php $ikon = ['merah' => '▲ Merah', 'kuning' => '● Kuning', 'hijau' => '✓ Hijau'][$status] ?? $status; @endphp
<span class="st-{{ $status }}">{{ $ikon }}</span>
