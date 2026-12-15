{{-- Rekap hasil survei per pertanyaan. Survei anonim tidak pernah menampilkan nama responden. --}}
@php
    $jawaban = \App\Models\SurveiJawaban::query()->whereIn('survei_respon_id', $s->respon()->select('id'))->get()->groupBy('survei_pertanyaan_id');
    $total = $s->respon()->count();
@endphp
<div class="space-y-5 text-sm">
    <p>Total respon: <strong class="nq-angka">{{ $total }}</strong></p>
    @foreach ($s->pertanyaan->sortBy('urutan') as $p)
        @php($nilai = ($jawaban[$p->id] ?? collect())->pluck('nilai'))
        <div class="rounded-xl border border-gray-200 p-3">
            <p class="font-semibold">{{ $loop->iteration }}. {{ $p->teks }}</p>
            @if (in_array($p->jenis, ['pilihan', 'ganda'], true))
                @php($hitung = $nilai->flatMap(fn ($v) => $p->jenis === 'ganda' ? (array) json_decode($v, true) : [$v])->countBy())
                <ul class="mt-2 space-y-1">
                    @foreach ((array) $p->opsi as $o)
                        @php($n = (int) ($hitung[$o] ?? 0))
                        <li class="flex items-center gap-2">
                            <span class="w-40 truncate">{{ $o }}</span>
                            <span class="h-2 flex-1 rounded bg-gray-100"><span class="block h-2 rounded" style="background: var(--nuqth-primary); width: {{ $total > 0 ? round($n / $total * 100) : 0 }}%"></span></span>
                            <span class="nq-angka w-10 text-right">{{ $n }}</span>
                        </li>
                    @endforeach
                </ul>
            @elseif ($p->jenis === 'skala')
                <p class="mt-1">Rata-rata: <strong class="nq-angka">{{ $nilai->isEmpty() ? '—' : number_format($nilai->avg(), 2, ',', '.') }}</strong> dari 5 · <span class="nq-angka">{{ $nilai->count() }}</span> jawaban</p>
            @else
                <ul class="mt-2 max-h-48 list-disc space-y-1 overflow-auto pl-5">
                    @forelse ($nilai->take(50) as $v)<li>{{ $v }}</li>@empty<li class="text-gray-500">Belum ada jawaban.</li>@endforelse
                </ul>
            @endif
        </div>
    @endforeach
</div>
