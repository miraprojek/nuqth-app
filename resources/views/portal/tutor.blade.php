@extends('layouts.portal-akun')

@section('title', 'AI Tutor')

{{-- AI Tutor (Fase 12, D-131): mobile-first 375 px. Teks Arab → <x-nq.arab> (rtl, Amiri, line-height 2.0).
     Riwayat dibaca wali kelas/musyrif (pengawasan penuh, diaudit). Aksen Kuningan hanya dengan tinta --on-gold. --}}
@section('isi')
    <section class="nq-portal-kartu nq-p-lebar nq-tutor" aria-labelledby="judul-tutor" data-nq-tutor>
        <header class="nq-tutor-kepala">
            <span class="nq-p-tutor-ikon" aria-hidden="true">{!! \App\Filament\Support\IkonGaris::svg('ai') !!}</span>
            <div>
                <h1 id="judul-tutor" class="nq-p-judul">AI Tutor</h1>
                <p class="nq-p-redup">Teman belajar dengan pengawasan ustadz. Percakapan dapat dibaca wali kelas &amp; musyrif.</p>
            </div>
            @if ($pemilik && $kuota['sisa'] !== null)
                <span @class(['nq-tutor-kuota nq-angka', 'nq-tutor-kuota-habis' => $kuota['sisa'] === 0]) data-nq-tutor-kuota aria-live="polite">Sisa {{ $kuota['sisa'] }}/{{ $kuota['batas'] }} hari ini</span>
            @endif
        </header>

        @if (! $pemilik)
            <x-nq.status jenis="netral">Khusus akun santri</x-nq.status>
            <p class="nq-p-redup">AI Tutor dipakai langsung oleh santri dari akunnya sendiri. Wali dapat memantau capaian belajar melalui menu Hafalan &amp; Nilai.</p>
        @elseif (! $aktif)
            <x-nq.status jenis="netral">AI Tutor sedang dinonaktifkan pondok</x-nq.status>
        @elseif ($sedangUjian)
            <x-nq.status jenis="warn">Dinonaktifkan selama ujian berlangsung</x-nq.status>
            <p class="nq-p-redup">Selesaikan ujianmu dulu. AI Tutor aktif kembali setelah ujian selesai.</p>
        @else
            <form method="POST" action="{{ route('portal.tutor.tanya') }}" class="nq-tutor-form" data-nq-tutor-form>
                @csrf
                <input type="hidden" name="sesi_id" value="{{ $sesiAktif?->id }}">
                <fieldset class="nq-tutor-mode">
                    <legend class="sr-only">Mode belajar</legend>
                    @foreach (['tanya' => 'Tanya materi', 'latihan' => 'Latihan kilat', 'hafalan' => 'Uji hafalan'] as $nilai => $label)
                        <label><input type="radio" name="mode" value="{{ $nilai }}" @checked(($sesiAktif?->mode ?? 'tanya') === $nilai)><span>{{ $label }}</span></label>
                    @endforeach
                </fieldset>
                <label class="nq-tutor-mapel">
                    <span>Mata pelajaran</span>
                    <select name="mapel_id">
                        <option value="">Umum</option>
                        @foreach ($mapel as $id => $nama)
                            <option value="{{ $id }}" @selected($sesiAktif?->mapel_id === $id)>{{ $nama }}</option>
                        @endforeach
                    </select>
                </label>

                <ol class="nq-tutor-log" data-nq-tutor-log aria-live="polite" aria-label="Percakapan">
                    @forelse ($pesan as $p)
                        <li @class(['nq-tutor-pesan', 'nq-tutor-'.$p->peran, 'nq-tutor-ditandai' => $p->di_luar_koridor])>
                            @include('portal.tutor-teks', ['teks' => $p->isi])
                        </li>
                    @empty
                        <li class="nq-tutor-kosong" data-nq-tutor-kosong>
                            <p>Mulai dengan pertanyaan, misalnya:</p>
                            <p><em>“Jelaskan hukum nun mati bertemu huruf ba.”</em></p>
                            @include('portal.tutor-teks', ['teks' => 'بِسْمِ اللَّهِ الرَّحْمَٰنِ الرَّحِيمِ'])
                        </li>
                    @endforelse
                </ol>

                <div class="nq-tutor-komposer">
                    <label for="nq-tutor-pesan" class="sr-only">Pertanyaanmu</label>
                    <textarea id="nq-tutor-pesan" name="pesan" rows="2" maxlength="1000" dir="auto" required placeholder="Tulis pertanyaanmu…" @disabled($kuota['sisa'] === 0)></textarea>
                    <button type="submit" class="nq-tutor-kirim" @disabled($kuota['sisa'] === 0)>Kirim</button>
                </div>
            </form>
        @endif
    </section>

    @if ($riwayat->isNotEmpty())
        <section class="nq-portal-kartu" aria-labelledby="judul-riwayat-tutor">
            <h2 id="judul-riwayat-tutor" class="nq-p-judul">Riwayat sesi</h2>
            <ul class="nq-tutor-riwayat">
                @foreach ($riwayat as $s)
                    <li>
                        <a href="{{ route('portal.tutor', ['sesi' => $s->id]) }}" @if ($sesiAktif?->id === $s->id) aria-current="true" @endif>
                            <span>{{ $s->judul }}</span>
                            <small class="nq-p-redup">{{ $s->mapel?->nama ?? 'Umum' }} · {{ ['tanya' => 'Tanya', 'latihan' => 'Latihan', 'hafalan' => 'Hafalan'][$s->mode] ?? $s->mode }} · {{ ($s->terakhir_aktif_pada ?? $s->created_at)->translatedFormat('j M') }}</small>
                        </a>
                        @if ($s->ditandai)
                            <x-nq.status jenis="warn">Ditandai</x-nq.status>
                        @endif
                    </li>
                @endforeach
            </ul>
            <a class="nq-p-tautan" href="{{ route('portal.tutor', ['baru' => 1]) }}">+ Sesi baru</a>
        </section>
    @endif
@endsection
