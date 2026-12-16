{{-- Isi dokumen resmi (teks); berkas asli tersimpan di disk privat. --}}
<div class="nq nq-dasbor">
    <dl class="nq-bidang-rinci" style="border-top: 0; padding-top: 0">
        <div><dt>Jenis</dt><dd>{{ \App\Mutu\Bidang::JENIS_DOKUMEN[$d->jenis] ?? $d->jenis }}</dd></div>
        @if ($d->nomor)<div><dt>Nomor</dt><dd class="nq-kode">{{ $d->nomor }}</dd></div>@endif
        @if ($d->tanggal)<div><dt>Tanggal</dt><dd>{{ $d->tanggal->translatedFormat('j F Y') }}</dd></div>@endif
        @if ($d->kata_kunci)<div><dt>Kata kunci</dt><dd>{{ $d->kata_kunci }}</dd></div>@endif
        <div><dt>Berkas</dt><dd>{{ $d->berkas ? 'Tersimpan di arsip privat' : 'Tidak ada berkas' }}</dd></div>
    </dl>
    @if ($d->isi_teks)
        <div style="white-space: pre-line">{{ $d->isi_teks }}</div>
    @else
        <x-nq.empty-state judul="Belum ada ringkasan isi">Tambahkan ringkasan isi agar dokumen ini mudah ditemukan lewat pencarian.</x-nq.empty-state>
    @endif
</div>
