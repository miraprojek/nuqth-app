{{-- Ikon tab browser: logo pondok atau ikon NUQTH (D-253). Wajib di setiap layout ber-<head> selain PDF. --}}
@php($ikon = \App\Support\Publik\IkonTab::data())
<link rel="icon" @if ($ikon['type']) type="{{ $ikon['type'] }}" @endif href="{{ $ikon['url'] }}">
<link rel="apple-touch-icon" href="{{ $ikon['apple'] }}">
