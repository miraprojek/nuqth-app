{{-- Daftar label : nilai satu kolom. $baris: list [label, nilai]; baris null dilewati. --}}
<table class="data">
    @foreach (array_filter($baris) as [$l, $n])<tr><td class="l">{{ $l }}</td><td class="t">:</td><td>{{ $n }}</td></tr>@endforeach
</table>
