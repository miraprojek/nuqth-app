{{-- Identitas ringkas dua kolom di bawah judul. $kiri/$kanan: list [label, nilai]; lebar kolom dikunci agar tidak bergeser. --}}
@props(['kiri', 'kanan'])
<table class="identitas">
    @foreach ($kiri as $i => $r)
        <tr>
            <td class="l">{{ $r[0] }}</td><td class="t">:</td><td class="v">{{ $r[1] ?: '–' }}</td>
            <td class="l">{{ $kanan[$i][0] ?? '' }}</td><td class="t">{{ isset($kanan[$i]) ? ':' : '' }}</td><td class="v2">{{ isset($kanan[$i]) ? ($kanan[$i][1] ?: '–') : '' }}</td>
        </tr>
    @endforeach
</table>
