@php($p = $pratinjau())
<div class="nq-surat-kop" aria-label="Pratinjau kop surat">
    <div class="nq-surat-kop-baris">
        @if ($p['kiri'])<img src="{{ $p['kiri'] }}" alt="Logo kiri">@else<span class="nq-surat-kop-kosong">Logo</span>@endif
        <div>
            <small>{{ $p['kop']['yayasan'] }}</small>
            <strong>{{ $p['kop']['lembaga'] }}</strong>
            @if ($p['kop']['subjudul'])<small>{{ $p['kop']['subjudul'] }}</small>@endif
            @if ($p['kop']['identitas_izin'])<small>{{ $p['kop']['identitas_izin'] }}</small>@endif
            <small>{{ implode(' · ', array_filter([$p['kop']['alamat'], $p['kop']['kontak']])) }}</small>
        </div>
        @if ($p['kanan'])<img src="{{ $p['kanan'] }}" alt="Logo kanan">@else<span></span>@endif
    </div>
    <p>Contoh nomor Surat Tugas: <span class="nq-kode">{{ $p['nomor'] }}</span></p>
</div>
