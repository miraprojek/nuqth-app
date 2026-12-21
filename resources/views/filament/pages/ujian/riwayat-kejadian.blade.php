@if ($kejadian->isEmpty())
    <p class="nq-ringkas-ket">Belum ada kejadian.</p>
@else
    <ul class="nq-uj-riwayat">
        @foreach ($kejadian as $k)
            <li><time class="nq-angka">{{ $k->pada->format('H.i.s') }}</time><span>{{ $k->label() }}@if ($k->keterangan) <small>({{ $k->keterangan }})</small>@endif</span></li>
        @endforeach
    </ul>
@endif
