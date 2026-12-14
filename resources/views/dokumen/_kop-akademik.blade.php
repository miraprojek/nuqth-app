<table class="kop">
    <tr>
        <td class="kop-logo">
            @if ($pondok['logo'])
                <img src="{{ $pondok['logo'] }}" alt="">
            @endif
        </td>
        <td class="kop-teks">
            @if ($pondok['yayasan'])
                <div class="kop-yayasan">{{ $pondok['yayasan'] }}</div>
            @endif
            <div class="kop-nama">{{ $pondok['nama'] }}</div>
            @isset($unitNama)
                <div class="kop-yayasan">{{ $unitNama }}</div>
            @endisset
            <div class="kop-alamat">
                {{ $pondok['alamat'] }}
                @if ($pondok['telepon']) · Telp. {{ $pondok['telepon'] }} @endif
                @if ($pondok['email']) · {{ $pondok['email'] }} @endif
            </div>
        </td>
        <td class="kop-logo"></td>
    </tr>
</table>
<div class="garis-emas"></div>
