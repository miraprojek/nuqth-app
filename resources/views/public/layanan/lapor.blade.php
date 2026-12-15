@extends('layouts.public')

@section('title', 'Lapor Kerusakan')

@section('content')
    <div class="mx-auto max-w-xl">
        @if ($ruang === null)
            <x-nq.empty-state judul="Kode ruang tidak dikenal">QR ini tidak terdaftar atau ruangnya sudah tidak digunakan. Laporkan langsung ke petugas sarpras.</x-nq.empty-state>
        @else
            <p class="text-sm text-ink-muted">Lapor kerusakan</p>
            <h1 class="text-2xl font-bold text-ink">{{ $ruang->nama }}</h1>
            <p class="mt-1 text-sm text-ink-muted"><span class="nq-kode">{{ $ruang->kode }}</span>@if ($ruang->gedung) · {{ $ruang->gedung }}@endif @if ($ruang->lantai) · Lantai {{ $ruang->lantai }}@endif</p>

            @if (session('nomor'))
                <div class="mt-6 rounded-xl border border-ok bg-white p-5" role="status">
                    <p class="font-semibold text-ok">✓ Laporan diterima. Terima kasih sudah peduli.</p>
                    <p class="mt-2 text-sm text-ink-muted">Nomor laporan:</p>
                    <p class="mt-1 nq-kode text-xl font-bold text-ink">{{ session('nomor') }}</p>
                </div>
            @endif

            @if ($errors->any())
                <div class="mt-6 rounded-xl border border-danger bg-white p-4 text-sm text-danger" role="alert">✗ {{ $errors->first() }}</div>
            @endif

            <form method="post" action="{{ route('lapor.kirim', ['kode' => $kode]) }}" enctype="multipart/form-data" class="mt-6 space-y-5 rounded-xl border border-garis bg-white p-5">
                @csrf
                <label class="block text-sm"><span class="font-semibold">Apa yang rusak?</span>
                    <input type="text" name="judul" value="{{ old('judul') }}" required minlength="3" maxlength="150" placeholder="Mis. kipas angin mati, keran bocor" class="mt-1 min-h-11 w-full rounded-lg border border-garis px-3">
                </label>
                <label class="block text-sm"><span class="font-semibold">Ceritakan singkat</span>
                    <textarea name="uraian" required minlength="5" maxlength="3000" rows="4" class="mt-1 w-full rounded-lg border border-garis px-3 py-2">{{ old('uraian') }}</textarea>
                </label>
                <label class="block text-sm"><span class="font-semibold">Foto (opsional, maks. 5 MB)</span>
                    <input type="file" name="foto" accept="image/jpeg,image/png,image/webp" capture="environment" class="mt-1 block w-full text-sm">
                </label>

                <fieldset>
                    <legend class="text-sm font-semibold text-ink">Identitas pelapor</legend>
                    <div class="mt-2 grid gap-2">
                        @foreach ($mode as $m)
                            <label class="flex min-h-11 items-start gap-3 rounded-lg border border-garis p-3">
                                <input type="radio" name="mode" value="{{ $m->value }}" class="mt-1" @checked(old('mode', 'anonim') === $m->value)>
                                <span><span class="font-medium">{{ $m->getLabel() }}</span>
                                    <span class="block text-sm text-ink-muted">{{ match ($m->value) { 'anonim' => 'Tanpa nama — tidak ada yang disimpan tentang Anda.', 'rahasia' => 'Nama hanya dilihat petugas sarpras.', default => 'Nama boleh disebut saat tindak lanjut.' } }}</span></span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>
                <div class="grid gap-4 sm:grid-cols-2">
                    <label class="block text-sm"><span class="font-semibold">Nama (bila tidak anonim)</span>
                        <input type="text" name="pelapor_nama" value="{{ old('pelapor_nama') }}" maxlength="100" class="mt-1 min-h-11 w-full rounded-lg border border-garis px-3">
                    </label>
                    <label class="block text-sm"><span class="font-semibold">Kontak (opsional)</span>
                        <input type="text" name="pelapor_kontak" value="{{ old('pelapor_kontak') }}" maxlength="100" class="mt-1 min-h-11 w-full rounded-lg border border-garis px-3">
                    </label>
                </div>
                <button type="submit" class="inline-flex min-h-11 w-full items-center justify-center rounded-lg bg-primary px-5 font-semibold text-white hover:bg-primary-hover sm:w-auto">Kirim laporan</button>
            </form>
        @endif
    </div>
@endsection
