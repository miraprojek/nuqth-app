<table class="ttd">
    <tr>
        <td>Mengetahui,<br>{{ $rencana->penyetuju === null ? 'Bidang Kurikulum' : 'Penyetuju' }}<div class="ruang"></div><strong>{{ $rencana->penyetuju?->name ?? '(....................)' }}</strong>
            @if ($rencana->status === \App\Enums\StatusRencanaAjar::Disetujui)<div class="kecil">Disetujui {{ $rencana->diputuskan_pada?->translatedFormat('j F Y') }}</div>@endif</td>
        <td>{{ $pondok['kota'] }}<br>{{ istilah('ustadz') }} pengampu<div class="ruang"></div><strong>{{ $rencana->penyusun?->nama() ?? '(....................)' }}</strong></td>
    </tr>
</table>
