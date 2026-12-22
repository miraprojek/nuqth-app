{{-- Daftar data bernomor untuk halaman identitas. $baris: list [label, nilai]. --}}
<table class="daftar">
    @foreach ($baris as $i => $r)
        <tr><td class="no">{{ $i + 1 }}.</td><td class="l">{{ $r[0] }}</td><td class="t">:</td><td>{{ $r[1] ?: '–' }}</td></tr>
    @endforeach
</table>
