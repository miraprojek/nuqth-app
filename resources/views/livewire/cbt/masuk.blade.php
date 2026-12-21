<main class="mx-auto flex min-h-screen max-w-md flex-col justify-center px-4 py-10">
    <div class="text-center">
        <p class="text-sm font-medium text-primary">{{ pengaturan('pondok.nama') }}</p>
        <h1 class="mt-1 text-2xl font-bold tracking-tight">Ujian berbasis komputer</h1>
        <p class="mt-1 text-sm text-ink-muted">Masukkan data pada kartu peserta.</p>
    </div>

    <form wire:submit="masuk" class="cbt-kartu mt-6 space-y-4 p-6" autocomplete="off">
        <label class="block">
            <span class="text-sm font-medium">Nomor peserta atau NIS</span>
            <input type="text" wire:model="nis" inputmode="text" class="cbt-input nq-kode" autofocus required maxlength="30" aria-describedby="galat-nis">
        </label>
        <label class="block">
            <span class="text-sm font-medium">Kode akses</span>
            <input type="text" wire:model="kode_akses" class="cbt-input nq-kode uppercase" required maxlength="20">
        </label>
        <label class="block">
            <span class="text-sm font-medium">Token ujian <span class="font-normal text-ink-muted">(isi bila diminta)</span></span>
            <input type="text" wire:model="token" class="cbt-input nq-kode uppercase" maxlength="20">
        </label>

        @if ($errors->any())
            <p id="galat-nis" class="cbt-galat" role="alert">
                <svg viewBox="0 0 20 20" aria-hidden="true"><path fill="currentColor" d="M10 2a8 8 0 1 0 0 16 8 8 0 0 0 0-16Zm-.75 4.5h1.5v5h-1.5v-5Zm0 6.5h1.5v1.5h-1.5V13Z"/></svg>
                {{ $errors->first() }}
            </p>
        @endif

        <button type="submit" class="cbt-tombol cbt-tombol-utama w-full" wire:loading.attr="disabled">
            <span wire:loading.remove wire:target="masuk">Lanjut</span>
            <span wire:loading wire:target="masuk">Memeriksa…</span>
        </button>
    </form>
    <p class="mt-4 text-center text-xs text-ink-muted">Satu peserta hanya bisa aktif di satu perangkat.</p>
</main>
