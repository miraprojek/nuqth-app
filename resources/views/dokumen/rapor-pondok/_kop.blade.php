{{-- Kop Buku Rapor Pondok: nama Arab, nama Latin (Inggris untuk versi EN), NPSN, alamat, kontak. --}}
@php($L = $b['lembaga'])
<div class="kop-rp">
    @if ($bismillah ?? false)
        <div class="ar" lang="ar" dir="rtl">{{ \App\Support\Dokumen\ArabPdf::tampil('بسم الله الرحمن الرحيم') }}</div>
    @endif
    @if ($L['nama_arab'])
        <div class="ar" lang="ar" dir="rtl" style="font-weight: {{ ($arabTebal ?? false) ? 'bold' : 'normal' }}">{{ \App\Support\Dokumen\ArabPdf::tampil($L['nama_arab']) }}</div>
    @endif
    <div class="nama">{{ ($bahasa ?? 'id') === 'en' ? ($L['nama_inggris'] ?: $L['nama']) : $L['nama'] }}</div>
    <div class="ket">
        @if ($L['npsn']) NPSN/NSM: {{ $L['npsn'] }}<br> @endif
        {{ $L['alamat'] }}<br>
        @if ($L['telepon']) Telp. {{ $L['telepon'] }} @endif @if ($L['email']) | {{ $L['email'] }} @endif
    </div>
</div>
