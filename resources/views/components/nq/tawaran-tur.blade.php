{{-- Tawaran "Mulai Tur Interaktif?" pertama kali (Fase 12, D-129). Hilang setelah tur selesai/dilewati, "Nanti" = sesi ini. --}}
@props(['skenario', 'judul' => 'Tur Interaktif'])
<section class="nq-tur-tawaran" x-data="{ tampil: true }" x-show="tampil" x-on:nq-tur-selesai.document="tampil = false"
    aria-labelledby="nq-tawaran-judul" data-testid="tawaran-tur">
    <strong id="nq-tawaran-judul">Baru di sini? Mulai Tur Interaktif</strong>
    <p>Kenali layar ini dalam kurang dari satu menit: {{ rtrim($judul, '.') }}. Bisa dihentikan kapan saja dengan Esc.</p>
    <div class="nq-tur-tawaran-aksi">
        <button type="button" class="nq-tur-mulai" data-nq-tur-mulai="{{ $skenario }}">Mulai tur</button>
        <form method="POST" action="{{ route('tur.nanti') }}">
            @csrf
            <input type="hidden" name="skenario" value="{{ $skenario }}">
            <button type="submit" class="nq-tur-tombol">Nanti</button>
        </form>
        <form method="POST" action="{{ route('tur.progres') }}">
            @csrf
            <input type="hidden" name="skenario" value="{{ $skenario }}">
            <input type="hidden" name="status" value="dilewati">
            <input type="hidden" name="langkah" value="1">
            <button type="submit" class="nq-tur-tombol nq-tur-lewati">Jangan tampilkan lagi</button>
        </form>
    </div>
</section>
