{{-- Tanda tangan Orang Tua · Wali Kelas (+ Mudir). $bahasa: id|en; versi Arab memakai blok sendiri di pas-ar. --}}
@php
    $en = ($bahasa ?? 'id') === 'en';
@endphp
<table class="ttd-rp">
    <tr>
        <td><br>{{ $en ? 'Parent / Guardian' : ($labelOrtu ?? 'Orang Tua / Wali') }}<div class="ruang"></div><span class="tebal-garis">...................................</span></td>
        <td>{{ $en ? $b['tanggal']['en'] : $b['tanggal']['id'] }}<br>{{ $en ? 'Homeroom Teacher' : 'Wali Kelas' }}<div class="ruang"></div>
            <span class="tebal-garis">{{ $b['wali_kelas']['nama'] ?? '...................................' }}</span><br>
            @if ($b['wali_kelas']['niy']) NIY. {{ $b['wali_kelas']['niy'] }} @endif
        </td>
    </tr>
    @if ($mudir ?? true)
        <tr>
            @isset($qr)
                <td style="text-align: left; vertical-align: bottom"><x-pdf.qr-verifikasi :kode="$qr['kode']" :url="$qr['url']" :bahasa="$bahasa ?? 'id'" lebar="86mm" /></td>
            @endisset
            <td @unless (isset($qr)) colspan="2" @endunless>{{ $en ? 'Acknowledged by,' : 'Mengetahui,' }}<br>{{ $en ? 'Director' : $b['lembaga']['jabatan'] }}<div class="ruang"></div>
                <span class="tebal-garis">{{ $b['mudir']['nama'] ?? '...................................' }}</span><br>
                @if ($b['mudir']['niy']) NIY. {{ $b['mudir']['niy'] }} @endif
            </td>
        </tr>
    @endif
</table>
