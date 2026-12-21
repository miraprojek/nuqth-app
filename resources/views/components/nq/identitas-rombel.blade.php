{{-- Identitas dua rombel santri. $rombel = AnggotaRombel::perTipe($santri). --}}
@props(['rombel'])
<div {{ $attributes->class(['nq-identitas']) }}>
    @foreach (\App\Enums\TipeRombel::cases() as $tipe)
        @php($k = $rombel[$tipe->value] ?? null)
        <div>
            <x-nq.rumpun :nilai="$tipe" />
            @if ($k)
                <strong>{{ $k->nama }}</strong>
                <small>{{ $k->labelTingkat() }} · {{ $k->unit->kode }} · Wali {{ $k->waliKelas?->nama() ?? '—' }}</small>
            @else
                <small>Tidak terdaftar di rombel ini</small>
            @endif
        </div>
    @endforeach
</div>
