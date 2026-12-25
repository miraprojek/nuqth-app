{{-- Kartu program 203:268 (beranda, galeri, serupa). $k dari BerandaPublik; $i urutan stagger; $malas = semua foto dimuat saat didekati. --}}
@php($kategori = \App\Enums\KategoriGaleri::tryFrom($k['kategori']) ?? \App\Enums\KategoriGaleri::Kegiatan)
<li data-nq-kartu-muncul style="--i: {{ $i % 8 }}">
    <a href="{{ route('publik.program', $k['slug']) }}" class="nq-kartu" style="--warna: {{ $k['warna'] }}"
        data-nq-terbang data-judul="{{ $k['judul'] }}" data-sub="{{ $k['subjudul'] }}" data-kategori="{{ $k['kategori_label'] }}"
        data-warna="{{ $k['warna'] }}" data-foto-detail="{{ $k['detail'] }}">
        <img class="nq-kartu-foto" src="{{ $k['kartu'] }}" srcset="{{ $k['kartu'] }} 406w, {{ $k['kartu2x'] }} 812w"
            sizes="(max-width: 1000px) 50vw, 25vw" width="406" height="536" alt="{{ $k['alt'] }}" loading="{{ $i < 4 && ! ($malas ?? false) ? 'eager' : 'lazy' }}" decoding="async">
        <span class="nq-kartu-lencana"><x-nq.ikon :nama="$kategori->ikon()" />{{ $k['kategori_label'] }}</span>
        <span class="nq-kartu-teks">
            <span class="nq-kartu-judul">{{ $k['judul_singkat'] }}</span>
            @if (filled($k['subjudul']))
                <span class="nq-kartu-sub">{{ $k['subjudul'] }}</span>
            @endif
        </span>
    </a>
    <button type="button" class="nq-kartu-simpan" data-nq-simpan="{{ $k['slug'] }}" aria-pressed="false" aria-label="Simpan {{ $k['judul_singkat'] }}">
        <span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M7 4h10a1 1 0 0 1 1 1v15l-6-4-6 4V5a1 1 0 0 1 1-1Z" /></svg></span>
    </button>
</li>
