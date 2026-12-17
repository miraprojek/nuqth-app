{{-- Lembar bawah "Bantuan" portal (Fase 12, D-130): Tanya Pemandu · Mulai Tur · Tiket bantuan. Dialog vanilla
     (resources/js/portal-ai.js): Esc menutup, fokus terjaga, fokus kembali ke tombol Bantuan. Bukan widget melayang. --}}
<div class="nq-lembar" data-nq-bantuan hidden>
    <div class="nq-lembar-latar" data-nq-lembar-tutup></div>
    <section class="nq-lembar-panel" role="dialog" aria-modal="true" aria-labelledby="nq-bantuan-judul" tabindex="-1" data-nq-lembar-panel>
        <div class="nq-lembar-pegangan" aria-hidden="true"></div>
        <header class="nq-lembar-kepala">
            <h2 id="nq-bantuan-judul">Bantuan</h2>
            <button type="button" class="nq-lembar-x" data-nq-lembar-tutup aria-label="Tutup bantuan">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>
            </button>
        </header>
        <div class="nq-panduan-tab" role="tablist" aria-label="Bagian bantuan">
            <button type="button" role="tab" aria-selected="true" aria-controls="nq-bantuan-pemandu" data-nq-lembar-tab="pemandu"><span class="nq-panduan-tab-ai" aria-hidden="true">✦</span> Tanya Pemandu</button>
            <button type="button" role="tab" aria-selected="false" aria-controls="nq-bantuan-tur" data-nq-lembar-tab="tur" tabindex="-1">Mulai Tur</button>
            <button type="button" role="tab" aria-selected="false" aria-controls="nq-bantuan-tiket" data-nq-lembar-tab="tiket" tabindex="-1">Tiket bantuan</button>
        </div>

        <div class="nq-lembar-isi nq-pemandu" id="nq-bantuan-pemandu" role="tabpanel" data-nq-lembar-isi="pemandu" data-nq-pemandu>
            <p>Tanyakan cara memakai portal. Pemandu hanya menunjukkan menu milik akun Anda dan tidak menjalankan tindakan.</p>
            <ol class="nq-pemandu-log" data-nq-pemandu-log aria-live="polite"></ol>
            <div class="nq-pemandu-saran" aria-label="Contoh pertanyaan">
                @foreach ($konteks->isWali() ? ['Bagaimana mengajukan izin pulang?', 'Di mana mengunggah bukti transfer?'] : ['Di mana jadwal pelajaranku?', 'Bagaimana memakai AI Tutor?'] as $s)
                    <button type="button" data-nq-pemandu-saran>{{ $s }}</button>
                @endforeach
            </div>
            @if (app(\App\Integrations\Ai\AiGateway::class)->fiturAktif('pemandu'))
                <form class="nq-pemandu-form" data-nq-pemandu-form data-url="{{ route('portal.pemandu') }}" data-konteks="{{ \Illuminate\Support\Facades\Crypt::encryptString(trim($__env->yieldContent('title', 'Portal'))) }}">
                    <label for="nq-bantuan-tanya" class="sr-only">Pertanyaan untuk Pemandu</label>
                    <textarea id="nq-bantuan-tanya" name="pertanyaan" rows="2" maxlength="500" dir="auto" placeholder="Mis. di mana melihat nilai rapor?"></textarea>
                    <button type="submit" class="nq-pemandu-kirim">Tanya</button>
                </form>
            @else
                <x-nq.status jenis="netral">Pemandu dinonaktifkan pondok</x-nq.status>
            @endif
        </div>

        <div class="nq-lembar-isi nq-tur-daftar" id="nq-bantuan-tur" role="tabpanel" data-nq-lembar-isi="tur" hidden>
            @forelse (\App\Support\Tur\RegistriTur::untuk($konteks->user, 'portal') as $kunci => $sk)
                <div class="nq-tur-baris">
                    <div><strong>{{ $sk['judul'] }}</strong><span class="nq-p-redup">{{ $sk['ringkas'] }} · <span class="nq-angka">{{ count($sk['langkah']) }}</span> langkah</span></div>
                    <button type="button" class="nq-tur-mulai" data-nq-tur-mulai="{{ $kunci }}">Mulai Tur Interaktif</button>
                </div>
            @empty
                <x-nq.empty-state>Belum ada tur untuk akun ini.</x-nq.empty-state>
            @endforelse
        </div>

        <div class="nq-lembar-isi" id="nq-bantuan-tiket" role="tabpanel" data-nq-lembar-isi="tiket" hidden>
            <p>Pertanyaan belum terjawab? Kirim tiket ke petugas pondok. Jawaban muncul di halaman Pesan.</p>
            <a class="nq-tur-mulai" href="{{ route('portal.pesan') }}#tiket">Buka formulir tiket</a>
        </div>
    </section>
</div>
