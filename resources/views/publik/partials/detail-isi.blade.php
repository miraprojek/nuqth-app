{{-- Isi layar detail program. Dipakai halaman /program/{slug} dan kerangka terbang ($kerangka = true): bagian atas
     (tombol kembali, remah, kotak foto) identik agar foto terbang mendarat tepat di posisi yang sama. --}}
@php
    $kerangka ??= false;
    $kategori = $kerangka ? null : (\App\Enums\KategoriGaleri::tryFrom($d['kategori']) ?? \App\Enums\KategoriGaleri::Kegiatan);
    $foto = $kerangka ? [] : $d['foto'];
    $telepon = \App\Support\Telepon::normalisasi(pengaturan('pondok.telepon'));
@endphp
<div class="nq-detail nq-wadah" data-nq-detail-isi @unless ($kerangka) data-judul-halaman="{{ $d['judul'] }} — {{ config('app.name') }}" @endunless>
    <div class="nq-detail-tutup">
        <a href="{{ route('beranda') }}#program" class="nq-pil nq-pil--garis nq-pil--kecil" data-nq-tutup>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M19 12H5M11 6l-6 6 6 6" /></svg>
            Kembali
        </a>
    </div>
    <ol class="nq-remah" aria-label="Remah roti">
        <li><a href="{{ route('beranda') }}">Beranda</a></li>
        <li><a href="{{ route('beranda') }}#program">Program</a></li>
        <li><span aria-current="page" data-nq-k="judul">{{ $kerangka ? '' : $d['judul'] }}</span></li>
    </ol>

    <div class="nq-detail-grid">
        <div>
            <div class="nq-detail-foto" data-nq-detail-foto @unless ($kerangka) style="--warna: {{ $d['warna'] }}" @endunless>
                <img src="{{ $kerangka ? '' : $d['detail'] }}" alt="{{ $kerangka ? '' : $d['alt'] }}" width="1600" height="1200" decoding="async">
            </div>
            <ul class="nq-detail-jempol" aria-label="Foto lain">
                @if ($kerangka)
                    @for ($i = 0; $i < 3; $i++)
                        <li></li>
                    @endfor
                @else
                    @foreach (array_slice($foto, 0, 3) as $n => $f)
                        <li style="--warna: {{ $f['warna'] }}">
                            <button type="button" data-nq-ganti-foto="{{ $f['detail'] }}" aria-label="Tampilkan foto {{ $n + 1 }}{{ filled($f['keterangan']) ? ': '.$f['keterangan'] : '' }}">
                                <img src="{{ $f['kartu'] }}" alt="" loading="lazy" decoding="async">
                            </button>
                            @if ($n === 2 && count($foto) > 3)
                                <span class="nq-detail-lebih">+{{ count($foto) - 3 }}</span>
                            @endif
                        </li>
                    @endforeach
                @endif
            </ul>
        </div>

        <div class="nq-detail-info" @unless ($kerangka) data-nq-isi-lambat @endunless>
            <span class="nq-detail-lencana">
                @if ($kategori)
                    <x-nq.ikon :nama="$kategori->ikon()" />
                @endif
                <span data-nq-k="kategori">{{ $kerangka ? '' : $d['kategori_label'] }}</span>
            </span>
            <h1 class="nq-judul-editorial" data-nq-k="judul">{{ $kerangka ? '' : $d['judul'] }}</h1>
            <p class="nq-detail-sub" data-nq-k="sub">{{ $kerangka ? '' : $d['subjudul'] }}</p>

            @if ($kerangka)
                <span class="nq-kerangka-garis nq-skeleton"></span>
                <span class="nq-kerangka-garis nq-skeleton"></span>
                <span class="nq-kerangka-garis nq-skeleton" style="width: 70%"></span>
            @else
                @if (filled($d['deskripsi']))
                    <p class="nq-detail-desk">{{ $d['deskripsi'] }}</p>
                @endif

                @if ($d['keunggulan'] !== [])
                    <ul class="nq-unggul-grid" aria-label="Keunggulan">
                        @foreach ($d['keunggulan'] as $u)
                            <li class="nq-unggul">
                                <span class="nq-unggul-ikon"><x-nq.ikon :nama="$u['ikon'] ?? 'centang'" /></span>
                                <h3>{{ $u['judul'] }}</h3>
                                @if (filled($u['teks'] ?? null))
                                    <p>{{ $u['teks'] }}</p>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif

                <div class="nq-detail-cta">
                    <p>Tertarik dengan program ini? Daftarkan putra-putri Anda secara daring atau tanyakan langsung kepada panitia.</p>
                    <div class="nq-detail-cta-aksi">
                        <a href="{{ url('/daftar').($d['spmb_jalur_id'] ? '?jalur='.$d['spmb_jalur_id'] : '') }}" class="nq-pil nq-pil--emas">Daftar SPMB Jalur Ini</a>
                        @if ($telepon)
                            <a href="https://wa.me/{{ ltrim($telepon, '+') }}" class="nq-pil nq-pil--garis" rel="noopener" target="_blank">Hubungi Panitia</a>
                        @else
                            <a href="{{ url('/daftar/status') }}" class="nq-pil nq-pil--garis">Cek Status Pendaftaran</a>
                        @endif
                    </div>
                </div>
            @endif
        </div>
    </div>

    @if (! $kerangka && $d['serupa'] !== [])
        <section class="nq-seksi" aria-labelledby="judul-serupa">
            <div class="nq-seksi-kepala">
                <h2 class="nq-judul-editorial" id="judul-serupa">Program serupa</h2>
                <a href="{{ route('publik.galeri') }}" class="nq-pil nq-pil--garis nq-pil--kecil">Lihat Semua</a>
            </div>
            <ul class="nq-kartu-grid">
                @foreach ($d['serupa'] as $i => $k)
                    @include('publik.partials.kartu', ['k' => $k, 'i' => $i])
                @endforeach
            </ul>
        </section>
    @endif
</div>
