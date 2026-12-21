<x-filament-panels::page>
    <div class="nq-akd nq-uj">
        <section class="nq-akd-lembar" aria-label="Naskah soal saya" data-nq-tur="naskah-saya">
            <div class="nq-akd-bilah"><strong>Mapel yang Anda ampu</strong><span class="nq-ringkas-ket">Kirim berkas sebelum tenggat. Berkas hanya bisa dibuka lewat tautan sementara.</span></div>
            @if ($jadwal->isEmpty())
                <x-nq.empty-state ikon="centang" judul="Tidak ada naskah yang perlu disusun">Naskah muncul di sini setelah panitia menyusun jadwal ujian tulis.</x-nq.empty-state>
            @else
                @include('filament.pages.ujian._naskah-daftar', ['jadwal' => $jadwal, 'tampilEvent' => true])
            @endif
        </section>
    </div>
</x-filament-panels::page>
