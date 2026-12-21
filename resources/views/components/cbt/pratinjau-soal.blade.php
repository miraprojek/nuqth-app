{{-- Soal CBT beserta kuncinya untuk guru. JANGAN dipakai di layar peserta. --}}
@props(['soal'])
@php
    $t = fn (?string $html) => \App\Support\Cbt\HtmlSoal::tampil($html, $soal->arah_teks);
    $opsi = (array) $soal->opsi_json;
    $kunci = (array) $soal->kunci_json;
@endphp
<div class="nq-uj-isi">
    <div class="nq-soal-html">{{ $t($soal->pertanyaan) }}</div>

    @switch($soal->jenis)
        @case(\App\Enums\JenisSoal::Pg)
        @case(\App\Enums\JenisSoal::PgKompleks)
            <ul class="nq-uj-opsi">
                @foreach ($opsi as $o)
                    @php $benar = in_array($o['k'], $kunci, true); @endphp
                    <li @class(['nq-uj-benar' => $benar])><b>{{ $o['k'] }}</b><div class="nq-soal-html">{{ $t($o['t']) }}</div>@if ($benar)<x-nq.status jenis="ok">Kunci</x-nq.status>@endif</li>
                @endforeach
            </ul>
            @break
        @case(\App\Enums\JenisSoal::Bs)
            <ul class="nq-uj-opsi">
                @foreach ($opsi as $o)
                    <li><b class="nq-angka">{{ $o['k'] }}</b><div class="nq-soal-html">{{ $t($o['t']) }}</div><x-nq.status :jenis="$kunci[$o['k']] === 'B' ? 'ok' : 'danger'">{{ $kunci[$o['k']] === 'B' ? 'Benar' : 'Salah' }}</x-nq.status></li>
                @endforeach
            </ul>
            @break
        @case(\App\Enums\JenisSoal::Menjodohkan)
            @php $kanan = collect($opsi['kanan'])->keyBy('k'); @endphp
            <ul class="nq-uj-opsi">
                @foreach ($opsi['kiri'] as $o)
                    <li class="nq-uj-pasang"><div class="nq-soal-html">{{ $t($o['t']) }}</div><span aria-label="berpasangan dengan">↔</span><div class="nq-soal-html">{{ $t($kanan[$kunci[$o['k']]]['t'] ?? '') }}</div></li>
                @endforeach
                @foreach ($kanan->except(array_values($kunci)) as $o)
                    <li class="nq-uj-pasang"><x-nq.status jenis="netral">Pengecoh</x-nq.status><span></span><div class="nq-soal-html">{{ $t($o['t']) }}</div></li>
                @endforeach
            </ul>
            @break
        @default
            @if (($kunci['rubrik'] ?? '') !== '')
                <div class="nq-uj-catatan"><b>Rubrik</b><div class="nq-soal-html">{{ $t($kunci['rubrik']) }}</div></div>
            @endif
            @if (($kunci['kata_kunci'] ?? []) !== [])
                <div class="nq-uj-catatan"><b>Kata kunci</b><div class="nq-uj-lencana">
                    @foreach ($kunci['kata_kunci'] as $k)
                        <span class="nq-uj-kata"><bdi>{{ implode(' / ', $k['k']) }}</bdi> <small class="nq-angka">×{{ (float) $k['b'] }}</small></span>
                    @endforeach
                </div></div>
            @endif
    @endswitch

    @if ($soal->pembahasan)
        <details class="nq-uj-catatan"><summary>Pembahasan</summary><div class="nq-soal-html">{{ $t($soal->pembahasan) }}</div></details>
    @endif
</div>
