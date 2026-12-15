@extends('layouts.public')

@section('title', 'Lapor Aman')

@section('content')
    <div class="mx-auto max-w-xl">
        <h1 class="text-2xl font-bold text-ink">Lapor Aman</h1>
        <p class="mt-2 text-ink-muted">Program Pondok Aman &amp; Nyaman. Laporkan perundungan yang kamu alami atau lihat. Kamu boleh melapor <strong>tanpa nama</strong> — identitas dan alamat perangkatmu tidak disimpan.</p>

        @if (session('kode_lacak'))
            <div class="mt-6 rounded-xl border border-ok bg-white p-5" role="status">
                <p class="font-semibold text-ok">✓ Laporan diterima. Terima kasih sudah berani melapor.</p>
                <p class="mt-2 text-sm text-ink-muted">Simpan kode lacak ini untuk melihat tanggapan pondok:</p>
                <p class="mt-2 font-mono text-2xl font-bold tracking-wider text-ink">{{ session('kode_lacak') }}</p>
            </div>
        @endif

        @if ($errors->any())
            <div class="mt-6 rounded-xl border border-danger bg-white p-4 text-sm text-danger" role="alert">
                ✗ {{ $errors->first() }}
            </div>
        @endif

        <form method="post" action="{{ route('bsan.kirim') }}" class="mt-6 space-y-5 rounded-xl border border-garis bg-white p-5">
            @csrf
            <fieldset>
                <legend class="text-sm font-semibold text-ink">Cara melapor</legend>
                <div class="mt-2 grid gap-2">
                    @foreach ($mode as $m)
                        <label class="flex min-h-11 items-start gap-3 rounded-lg border border-garis p-3">
                            <input type="radio" name="mode" value="{{ $m->value }}" class="mt-1" @checked(old('mode', 'anonim') === $m->value)>
                            <span><span class="font-medium">{{ $m->getLabel() }}</span>
                                <span class="block text-sm text-ink-muted">{{ match ($m->value) { 'anonim' => 'Tanpa nama dan kontak.', 'rahasia' => 'Namamu tidak dibuka ke teman atau terlapor.', default => 'Namamu dapat digunakan untuk tindak lanjut.' } }}</span></span>
                        </label>
                    @endforeach
                </div>
            </fieldset>

            <div class="grid gap-4 sm:grid-cols-2"><p class="text-sm text-ink-muted sm:col-span-2">Isi nama hanya bila memilih Rahasia atau Dengan identitas. Untuk Anonim, isian ini diabaikan.</p>
                <label class="block text-sm"><span class="font-semibold">Namamu</span>
                    <input type="text" name="pelapor_nama" value="{{ old('pelapor_nama') }}" maxlength="100" class="mt-1 min-h-11 w-full rounded-lg border border-garis px-3">
                </label>
                <label class="block text-sm"><span class="font-semibold">Kontak (opsional)</span>
                    <input type="text" name="pelapor_kontak" value="{{ old('pelapor_kontak') }}" maxlength="100" class="mt-1 min-h-11 w-full rounded-lg border border-garis px-3">
                </label>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                @if (count($unit) > 1)
                    <label class="block text-sm"><span class="font-semibold">Unit</span>
                        <select name="unit_id" class="mt-1 min-h-11 w-full rounded-lg border border-garis px-3">
                            <option value="">— tidak tahu —</option>
                            @foreach ($unit as $id => $nama)<option value="{{ $id }}" @selected((string) old('unit_id') === (string) $id)>{{ $nama }}</option>@endforeach
                        </select>
                    </label>
                @endif
                <label class="block text-sm"><span class="font-semibold">Jenis perundungan</span>
                    <select name="jenis" required class="mt-1 min-h-11 w-full rounded-lg border border-garis px-3">
                        @foreach ($jenis as $j)<option value="{{ $j->value }}" @selected(old('jenis') === $j->value)>{{ $j->getLabel() }}</option>@endforeach
                    </select>
                </label>
                <label class="block text-sm"><span class="font-semibold">Tanggal kejadian</span>
                    <input type="date" name="tanggal_kejadian" value="{{ old('tanggal_kejadian') }}" max="{{ today()->toDateString() }}" class="mt-1 min-h-11 w-full rounded-lg border border-garis px-3">
                </label>
                <label class="block text-sm"><span class="font-semibold">Lokasi</span>
                    <input type="text" name="lokasi" value="{{ old('lokasi') }}" maxlength="150" placeholder="Kamar, kelas, kantin…" class="mt-1 min-h-11 w-full rounded-lg border border-garis px-3">
                </label>
            </div>
            <label class="block text-sm"><span class="font-semibold">Siapa yang menjadi korban?</span>
                <input type="text" name="korban" value="{{ old('korban') }}" required minlength="2" maxlength="500" placeholder="Boleh “saya sendiri”" class="mt-1 min-h-11 w-full rounded-lg border border-garis px-3">
            </label>
            <label class="block text-sm"><span class="font-semibold">Siapa pelakunya? (opsional)</span>
                <input type="text" name="terlapor" value="{{ old('terlapor') }}" maxlength="500" class="mt-1 min-h-11 w-full rounded-lg border border-garis px-3">
            </label>
            <label class="block text-sm"><span class="font-semibold">Ceritakan apa yang terjadi</span>
                <textarea name="isi_laporan" required minlength="10" maxlength="5000" rows="5" class="mt-1 w-full rounded-lg border border-garis px-3 py-2">{{ old('isi_laporan') }}</textarea>
            </label>
            <button type="submit" class="inline-flex min-h-11 items-center rounded-lg bg-primary px-5 font-semibold text-white hover:bg-primary-hover">Kirim laporan</button>
        </form>

        <form method="get" action="{{ route('bsan.cek') }}" class="mt-6 flex flex-wrap items-end gap-3 rounded-xl border border-garis bg-white p-5">
            <label class="block flex-1 text-sm"><span class="font-semibold">Sudah melapor? Cek tanggapan</span>
                <input type="text" name="kode" placeholder="AMN-XXXXXXXX" maxlength="12" class="mt-1 min-h-11 w-full rounded-lg border border-garis px-3 font-mono uppercase">
            </label>
            <button type="submit" class="inline-flex min-h-11 items-center rounded-lg border border-primary px-5 font-semibold text-primary">Cek</button>
        </form>
    </div>
@endsection
