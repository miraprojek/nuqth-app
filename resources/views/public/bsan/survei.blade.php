@extends('layouts.public')

@section('title', 'Survei Rasa Aman')

@section('content')
    <div class="mx-auto max-w-2xl">
        <h1 class="text-2xl font-bold text-ink">{{ $survei?->judul ?? 'Survei Rasa Aman' }}</h1>
        <p class="mt-2 text-ink-muted">Jawab dengan jujur. Survei ini <strong>tanpa nama</strong>; jawabanmu hanya dihitung bersama jawaban teman-teman lain.</p>

        @if (session('terkirim'))
            <div class="mt-6 rounded-xl border border-ok bg-white p-5 font-semibold text-ok" role="status">✓ Terima kasih! Jawabanmu sudah tersimpan tanpa nama.</div>
        @elseif ($survei === null)
            <form method="get" action="{{ route('bsan.survei') }}" class="mt-6 flex flex-wrap items-end gap-3 rounded-xl border border-garis bg-white p-5"
                  onsubmit="event.preventDefault(); window.location = '{{ url('/survei-aman') }}/' + encodeURIComponent(this.kode.value.trim().toUpperCase());">
                <label class="block flex-1 text-sm"><span class="font-semibold">Kode survei (8 huruf)</span>
                    <input type="text" name="kode" required maxlength="8" class="mt-1 min-h-11 w-full rounded-lg border border-garis px-3 font-mono uppercase" value="{{ $kode }}">
                </label>
                <button type="submit" class="inline-flex min-h-11 items-center rounded-lg bg-primary px-5 font-semibold text-white">Mulai</button>
            </form>
            @if ($kode !== '')<p class="mt-3 text-sm text-danger">✗ Kode survei tidak ditemukan.</p>@endif
        @elseif (! $terbuka)
            <div class="mt-6 rounded-xl border border-garis bg-white p-5" role="status">Survei ini sedang tidak dibuka.</div>
        @else
            @if ($errors->any())
                <div class="mt-6 rounded-xl border border-danger bg-white p-4 text-sm text-danger" role="alert">✗ {{ $errors->first() }}</div>
            @endif
            <form method="post" action="{{ route('bsan.isi-survei', ['kode' => $survei->kode]) }}" class="mt-6 space-y-4">
                @csrf
                <div class="grid gap-4 rounded-xl border border-garis bg-white p-5 sm:grid-cols-2">
                    @if ($kelas !== [])
                        <label class="block text-sm"><span class="font-semibold">Kelas (opsional)</span>
                            <select name="kelas_id" class="mt-1 min-h-11 w-full rounded-lg border border-garis px-3">
                                <option value="">—</option>
                                @foreach ($kelas as $id => $nama)<option value="{{ $id }}">{{ $nama }}</option>@endforeach
                            </select>
                        </label>
                    @endif
                    <label class="block text-sm"><span class="font-semibold">Putra/putri (opsional)</span>
                        <select name="jk" class="mt-1 min-h-11 w-full rounded-lg border border-garis px-3">
                            <option value="">—</option><option value="L">Putra</option><option value="P">Putri</option>
                        </select>
                    </label>
                </div>
                @foreach ($butir as $k => $pernyataan)
                    <fieldset class="rounded-xl border border-garis bg-white p-4">
                        <legend class="float-left w-full font-medium">{{ $loop->iteration }}. {{ $pernyataan }}</legend>
                        <div class="clear-both grid grid-cols-2 gap-2 pt-3 sm:grid-cols-4">
                            @foreach ($skala as $n => $label)
                                <label class="flex min-h-11 items-center gap-2 rounded-lg border border-garis px-3 text-sm has-[:checked]:border-primary has-[:checked]:bg-primary-soft">
                                    <input type="radio" name="jawaban[{{ $k }}]" value="{{ $n }}" required @checked((int) old("jawaban.$k") === $n)> {{ $label }}
                                </label>
                            @endforeach
                        </div>
                    </fieldset>
                @endforeach
                <button type="submit" class="inline-flex min-h-11 items-center rounded-lg bg-primary px-5 font-semibold text-white hover:bg-primary-hover">Kirim jawaban</button>
            </form>
            <p class="mt-6 text-sm text-ink-muted">Jika kamu sedang dirundung, kamu juga bisa <a class="text-primary underline" href="{{ route('bsan.lapor') }}">melapor tanpa nama</a>.</p>
        @endif
    </div>
@endsection
