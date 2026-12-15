{{-- Rekap agregat tracer study (tanpa identitas per responden). --}}
@php
    $total = $respon->count();
    $kegiatan = $respon->countBy(fn ($r) => $r->kegiatan->getLabel());
    $penghasilan = $respon->whereNotNull('rentang_penghasilan')->countBy('rentang_penghasilan');
    $label = \App\Actions\Komunikasi\Alumni\IsiTracer::PENGHASILAN;
@endphp
@if ($total === 0)
    <x-nq.empty-state judul="Belum ada respon tracer">Kirim tautan tracer ke alumni per angkatan atau pilih beberapa alumni.</x-nq.empty-state>
@else
    <div class="space-y-5 text-sm">
        <div class="grid grid-cols-3 gap-3">
            <div class="rounded-xl border border-gray-200 p-3"><p class="text-gray-500">Respon</p><p class="nq-angka text-xl font-semibold">{{ $total }}</p></div>
            <div class="rounded-xl border border-gray-200 p-3"><p class="text-gray-500">Relevansi ilmu</p><p class="nq-angka text-xl font-semibold">{{ number_format((float) $respon->avg('relevansi'), 1, ',', '.') }} <span class="text-sm text-gray-500">/ 5</span></p></div>
            <div class="rounded-xl border border-gray-200 p-3"><p class="text-gray-500">Kepuasan</p><p class="nq-angka text-xl font-semibold">{{ number_format((float) $respon->avg('kepuasan'), 1, ',', '.') }} <span class="text-sm text-gray-500">/ 5</span></p></div>
        </div>
        @foreach (['Kegiatan alumni' => [$kegiatan, null], 'Rentang penghasilan' => [$penghasilan, $label]] as $judul => [$data, $peta])
            <div>
                <p class="mb-2 font-semibold">{{ $judul }}</p>
                <ul class="space-y-1">
                    @forelse ($data->sortDesc() as $k => $n)
                        <li class="flex items-center gap-2">
                            <span class="w-44 truncate">{{ $peta[$k] ?? $k }}</span>
                            <span class="h-2 flex-1 rounded bg-gray-100"><span class="block h-2 rounded" style="background: var(--nuqth-primary); width: {{ round($n / $total * 100) }}%"></span></span>
                            <span class="nq-angka w-16 text-right">{{ $n }} ({{ round($n / $total * 100) }}%)</span>
                        </li>
                    @empty
                        <li class="text-gray-500">Belum ada data.</li>
                    @endforelse
                </ul>
            </div>
        @endforeach
    </div>
@endif
