{{-- Tanda tangan penerbit di sisi kanan; $qr null = tanpa strip QR. --}}
<div class="utuh">
    <table class="kanan"><tr>
        <td class="kiri"></td>
        <td><x-pdf.ttd :kolom="[['atas' => $atas, 'jabatan' => $d['penandatangan']['jabatan'].',', 'nama' => $d['penandatangan']['nama'], 'nomor' => $d['penandatangan']['nomor']]]" /></td>
    </tr></table>
    @if ($qr)<x-pdf.qr-verifikasi :kode="$qr['kode']" :url="$qr['url']" />@endif
</div>
