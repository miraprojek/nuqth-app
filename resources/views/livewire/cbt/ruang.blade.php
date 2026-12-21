<div>
@switch($tahap)
    @case('pilih')
        <main class="cbt-tengah">
            <div class="cbt-kartu cbt-panel">
                <h1 class="text-xl font-bold">Ujian Anda</h1>
                <ul class="cbt-daftar">
                    @foreach ($daftar as $u)
                        <li>
                            <div>
                                <strong>{{ $u['judul'] }}</strong>
                                <p class="text-sm text-ink-muted">{{ $u['mapel'] }} · <span class="nq-angka">{{ $u['waktu'] }}</span></p>
                                <x-nq.status :jenis="$u['lencana']">{{ $u['keadaan'] }}</x-nq.status>
                            </div>
                            <a class="cbt-tombol" href="{{ route('cbt.ruang', ['peserta' => $u['id']]) }}">{{ $u['aksi'] }}</a>
                        </li>
                    @endforeach
                </ul>
                <button type="button" wire:click="keluar" class="cbt-tombol w-full">Keluar</button>
            </div>
        </main>
        @break

    @case('siap')
        @php $nanti = $sesi !== null && now()->lt($sesi['mulai']); @endphp
        <main class="cbt-tengah" @if ($nanti) wire:poll.20s @endif>
            <div class="cbt-kartu cbt-panel" x-data>
                <p class="text-sm font-medium text-primary">{{ $ujian->event->nama ?? pengaturan('pondok.nama') }}</p>
                <h1 class="mt-1 text-xl font-bold">{{ $ujian->judul }}</h1>
                <p class="text-sm text-ink-muted">{{ $ujian->mapel->nama }}</p>

                <dl class="cbt-rincian">
                    <div><dt>Nama</dt><dd>{{ $p->santri->nama }}</dd></div>
                    <div><dt>{{ $p->pesertaEvent ? 'Nomor peserta' : 'NIS' }}</dt><dd class="nq-kode">{{ $p->pesertaEvent->no_peserta ?? $p->santri->nis }}</dd></div>
                    <div><dt>Rombel · ruang</dt><dd>{{ $p->kelas->nama }} · {{ $p->ruang->nama ?? '—' }}</dd></div>
                    <div><dt>Sesi</dt><dd class="nq-angka">{{ $sesi === null ? 'Belum ditentukan' : 'Sesi '.$sesi['ke'].' · '.$sesi['mulai']->translatedFormat('d M H.i').'–'.$sesi['selesai']->format('H.i') }}</dd></div>
                    <div><dt>Durasi</dt><dd class="nq-angka">{{ $ujian->durasi_menit }} menit</dd></div>
                </dl>

                <ul class="cbt-aturan">
                    <li>Jangan berpindah tab, aplikasi, atau keluar dari layar penuh. Lebih dari <strong class="nq-angka">{{ $ujian->max_pelanggaran }}</strong> kali, jawaban dikumpulkan paksa.</li>
                    <li>Jawaban tersimpan di perangkat dan dikirim berkala. Bila jaringan putus, tetap kerjakan.</li>
                    <li>Hanya satu perangkat yang aktif. Pindah perangkat membutuhkan token terbaru.</li>
                </ul>

                <form wire:submit="mulai" x-on:submit="document.fullscreenEnabled && document.documentElement.requestFullscreen().catch(() => {})" class="mt-5 space-y-3" autocomplete="off">
                    @if ($ujian->pakai_token)
                        <label class="block">
                            <span class="text-sm font-medium">Token dari pengawas</span>
                            <input type="text" wire:model="token" class="cbt-input cbt-token nq-kode" maxlength="6" autocapitalize="characters" spellcheck="false" aria-describedby="galat-token">
                        </label>
                    @endif
                    @error('token')
                        <p id="galat-token" class="cbt-galat" role="alert">
                            <svg viewBox="0 0 20 20" aria-hidden="true"><path fill="currentColor" d="M10 2a8 8 0 1 0 0 16 8 8 0 0 0 0-16Zm-.75 4.5h1.5v5h-1.5v-5Zm0 6.5h1.5v1.5h-1.5V13Z"/></svg>
                            {{ $message }}
                        </p>
                    @enderror
                    <button type="submit" class="cbt-tombol cbt-tombol-utama w-full" wire:loading.attr="disabled" @disabled($nanti)>
                        <span wire:loading.remove wire:target="mulai">{{ $nanti ? 'Dibuka '.$sesi['mulai']->translatedFormat('l H.i') : ($p->status === \App\Enums\StatusPeserta::Mengerjakan ? 'Lanjutkan di perangkat ini' : 'Mulai mengerjakan') }}</span>
                        <span wire:loading wire:target="mulai">Menyiapkan soal…</span>
                    </button>
                    <button type="button" wire:click="keluar" class="cbt-tombol w-full">Bukan saya / keluar</button>
                </form>
            </div>
        </main>
        @break

    @case('selesai')
        <main class="cbt-tengah text-center">
            <div class="cbt-kartu cbt-panel cbt-selesai">
                @if ($p->status === \App\Enums\StatusPeserta::Dikick)
                    <h1 class="text-xl font-bold">Jawaban dikumpulkan paksa</h1>
                    <p class="mt-2"><x-nq.status jenis="danger">Batas pelanggaran terlampaui</x-nq.status></p>
                    <p class="mt-3 text-sm text-ink-muted">Jawaban yang sudah tersimpan tetap dinilai. Hubungi pengawas bila ada keberatan.</p>
                @else
                    <div class="cbt-selesai-lencana" aria-hidden="true"><svg viewBox="0 0 48 48"><path d="M14 25 l7 7 l14 -15" /></svg></div>
                    <h1 class="mt-4 text-xl font-bold">Jawaban sudah terkumpul</h1>
                @endif
                <p class="mt-1 text-sm text-ink-muted">{{ $ujian->judul }} · {{ $ujian->mapel->nama }}</p>
                <p class="mt-1 text-sm text-ink-muted"><span class="nq-angka">{{ $p->jumlah_terjawab }}</span> dari <span class="nq-angka">{{ count($p->urutan_soal_json ?? []) }}</span> soal terjawab · <span class="nq-angka">{{ $p->selesai_pada?->translatedFormat('d M Y H.i') }}</span></p>

                @if ($p->perlu_koreksi)
                    <p class="mt-4 text-sm text-ink-muted">Nilai akhir menunggu koreksi jawaban uraian.</p>
                @elseif ($ujian->tampilkan_nilai && $p->nilai !== null)
                    <p class="mt-5 text-sm text-ink-muted">Nilai</p>
                    <p class="nq-angka text-5xl font-bold text-primary">{{ \App\Support\Cbt\SkorCbt::tampil($p->nilai) }}</p>
                @endif
                <div class="mt-6 flex flex-wrap justify-center gap-3">
                    @if ($ujian->izinkan_cetak)
                        <button type="button" wire:click="unduhBukti" class="cbt-tombol" wire:loading.attr="disabled">Unduh bukti selesai</button>
                    @endif
                    <button type="button" wire:click="keluar" class="cbt-tombol">Keluar</button>
                </div>
            </div>
        </main>
        @break

    @case('kerja')
        @include('livewire.cbt.ruang-kerja')
        @break
@endswitch
</div>
