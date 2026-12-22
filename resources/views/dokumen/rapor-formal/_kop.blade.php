{{-- Kop sekolah rapor formal. --}}
@php $sk = $b['sekolah']; @endphp
<div class="kop-rp">
    <div class="nama">{{ mb_strtoupper($sk['nama']) }}</div>
    <div class="ket">
        {{ collect([$sk['alamat'], $sk['desa'], $sk['kecamatan'], $sk['kabupaten'], $sk['provinsi'], $sk['kode_pos']])->filter()->implode(', ') }}<br>
        {{ collect([$sk['telepon'] ? 'Telp. '.$sk['telepon'] : null, $sk['email'], $sk['website']])->filter()->implode(' · ') }}
        @if ($sk['npsn']) <br>NPSN {{ $sk['npsn'] }} @endif
    </div>
</div>
