@extends('layouts.public')

@section('title', 'E-Voting')

@section('content')
    <div class="mx-auto max-w-xl">
        @if (session('selesai'))
            <div class="rounded-xl border border-ok bg-white p-6 text-center" role="status">
                <p class="text-lg font-semibold text-ok">✓ {{ session('selesai') }}</p>
                <p class="mt-2 text-sm text-ink-muted">Pilihan Anda rahasia — tidak ada yang bisa mengetahui siapa memilih siapa, termasuk panitia.</p>
            </div>
        @endif

        @if ($errors->any())
            <div class="mb-6 rounded-xl border border-danger bg-white p-4 text-sm text-danger" role="alert">✗ {{ $errors->first() }}</div>
        @endif

        @if ($tahap === 'kode')
            <h1 class="text-2xl font-bold text-ink">Bilik suara</h1>
            <p class="mt-2 text-ink-muted">Masukkan kode pemilih yang tertera pada kartu Anda. Satu kode hanya untuk satu suara.</p>
            <form method="post" action="{{ route('evoting.cek') }}" class="mt-6 flex flex-wrap items-end gap-3 rounded-xl border border-garis bg-white p-5">
                @csrf
                <label class="block flex-1 text-sm"><span class="font-semibold">Kode pemilih</span>
                    <input type="text" name="kode" required maxlength="12" autocomplete="off" autocapitalize="characters" class="mt-1 min-h-11 w-full rounded-lg border border-garis px-3 font-mono text-lg uppercase tracking-widest">
                </label>
                <button type="submit" class="inline-flex min-h-11 items-center rounded-lg bg-primary px-5 font-semibold text-white hover:bg-primary-hover">Lanjut</button>
            </form>
        @else
            <p class="text-sm text-ink-muted">Surat suara</p>
            <h1 class="text-2xl font-bold text-ink">{{ $e->judul }}</h1>
            @if ($e->deskripsi)<p class="mt-2 text-ink-muted">{{ $e->deskripsi }}</p>@endif
            <form method="post" action="{{ route('evoting.pilih') }}" class="mt-6 space-y-3"
                  x-data="{ pilih: null }" x-on:submit="if (! confirm('Kirim pilihan? Suara tidak dapat diubah.')) $event.preventDefault()">
                @csrf
                <input type="hidden" name="evoting_id" value="{{ $e->id }}">
                <input type="hidden" name="kode" value="{{ $kode }}">
                @foreach ($e->kandidat as $k)
                    <label class="flex min-h-11 cursor-pointer items-start gap-4 rounded-xl border border-garis bg-white p-4 has-[:checked]:border-primary has-[:checked]:bg-primary-soft">
                        <input type="radio" name="evoting_kandidat_id" value="{{ $k->id }}" required class="mt-1.5">
                        <span class="nq-angka flex size-10 shrink-0 items-center justify-center rounded-full bg-primary text-lg font-bold text-white">{{ $k->nomor_urut }}</span>
                        <span><span class="block font-semibold text-ink">{{ $k->nama }}</span>
                            @if ($k->visi_misi)<span class="mt-1 block whitespace-pre-line text-sm text-ink-muted">{{ $k->visi_misi }}</span>@endif</span>
                    </label>
                @endforeach
                <button type="submit" class="inline-flex min-h-11 w-full items-center justify-center rounded-lg bg-primary px-5 font-semibold text-white hover:bg-primary-hover">Kirim pilihan</button>
            </form>
        @endif
    </div>
@endsection
