@extends('layouts.public')

@section('title', 'Tracer Study Alumni')

@section('content')
    <div class="mx-auto max-w-xl">
        @if (session('selesai'))
            <div class="rounded-xl border border-ok bg-white p-6 text-center" role="status">
                <p class="text-lg font-semibold text-ok">✓ {{ session('selesai') }}</p>
                <p class="mt-2 text-sm text-ink-muted">Tautan ini sudah tidak dapat dipakai lagi. Semoga Allah memberkahi langkah Anda.</p>
            </div>
        @elseif ($alumni === null)
            <x-nq.empty-state judul="Tautan tidak berlaku">Tautan tracer study ini sudah dipakai atau kedaluwarsa. Hubungi pengurus alumni untuk tautan baru.</x-nq.empty-state>
        @else
            <p class="text-sm text-ink-muted">Tracer study alumni</p>
            <h1 class="text-2xl font-bold text-ink">Assalamu'alaikum, {{ $alumni->nama }}</h1>
            <p class="mt-2 text-ink-muted">Angkatan <span class="nq-angka">{{ $alumni->angkatan }}</span>. Jawaban Anda membantu pondok memperbaiki pendidikan. Sekitar 2 menit.</p>

            @if ($errors->any())
                <div class="mt-6 rounded-xl border border-danger bg-white p-4 text-sm text-danger" role="alert">✗ {{ $errors->first() }}</div>
            @endif

            <form method="post" action="{{ route('tracer.kirim', ['token' => $token]) }}" class="mt-6 space-y-5 rounded-xl border border-garis bg-white p-5">
                @csrf
                <label class="block text-sm"><span class="font-semibold">Kegiatan utama saat ini</span>
                    <select name="kegiatan" required class="mt-1 min-h-11 w-full rounded-lg border border-garis px-3">
                        @foreach ($kegiatan as $k)<option value="{{ $k->value }}" @selected(old('kegiatan', $alumni->kegiatan?->value) === $k->value)>{{ $k->getLabel() }}</option>@endforeach
                    </select>
                </label>
                <div class="grid gap-4 sm:grid-cols-2">
                    <label class="block text-sm"><span class="font-semibold">Instansi / kampus / usaha</span>
                        <input type="text" name="instansi" value="{{ old('instansi', $alumni->instansi) }}" maxlength="191" class="mt-1 min-h-11 w-full rounded-lg border border-garis px-3">
                    </label>
                    <label class="block text-sm"><span class="font-semibold">Kota</span>
                        <input type="text" name="kota" value="{{ old('kota', $alumni->kota) }}" maxlength="100" class="mt-1 min-h-11 w-full rounded-lg border border-garis px-3">
                    </label>
                </div>
                @foreach (['relevansi' => 'Seberapa relevan ilmu dari pondok dengan kegiatan Anda sekarang?', 'kepuasan' => 'Seberapa puas Anda dengan pendidikan di pondok?'] as $nama => $tanya)
                    <fieldset>
                        <legend class="text-sm font-semibold">{{ $tanya }}</legend>
                        <div class="mt-2 grid grid-cols-5 gap-2">
                            @for ($i = 1; $i <= 5; $i++)
                                <label class="flex min-h-11 flex-col items-center justify-center rounded-lg border border-garis p-2 text-sm has-[:checked]:border-primary has-[:checked]:bg-primary-soft">
                                    <input type="radio" name="{{ $nama }}" value="{{ $i }}" required class="sr-only" @checked((int) old($nama) === $i)>
                                    <span class="nq-angka text-lg font-semibold">{{ $i }}</span>
                                </label>
                            @endfor
                        </div>
                        <p class="mt-1 flex justify-between text-xs text-ink-muted"><span>1 = sangat rendah</span><span>5 = sangat tinggi</span></p>
                    </fieldset>
                @endforeach
                <label class="block text-sm"><span class="font-semibold">Rentang penghasilan per bulan (opsional)</span>
                    <select name="rentang_penghasilan" class="mt-1 min-h-11 w-full rounded-lg border border-garis px-3">
                        <option value="">— tidak ingin menjawab —</option>
                        @foreach ($penghasilan as $k => $label)<option value="{{ $k }}" @selected(old('rentang_penghasilan') === $k)>{{ $label }}</option>@endforeach
                    </select>
                </label>
                <label class="block text-sm"><span class="font-semibold">Saran untuk pondok (opsional)</span>
                    <textarea name="saran" maxlength="2000" rows="3" class="mt-1 w-full rounded-lg border border-garis px-3 py-2">{{ old('saran') }}</textarea>
                </label>
                <label class="flex min-h-11 items-start gap-3 text-sm">
                    <input type="checkbox" name="tampil_direktori" value="1" class="mt-1" @checked(old('tampil_direktori', $alumni->tampil_direktori))>
                    <span>Tampilkan nama, angkatan, kota &amp; instansi saya di direktori alumni (bisa dicabut kapan saja). Nomor HP dan email tidak pernah ditampilkan.</span>
                </label>
                <button type="submit" class="inline-flex min-h-11 w-full items-center justify-center rounded-lg bg-primary px-5 font-semibold text-white hover:bg-primary-hover sm:w-auto">Kirim jawaban</button>
            </form>
        @endif
    </div>
@endsection
