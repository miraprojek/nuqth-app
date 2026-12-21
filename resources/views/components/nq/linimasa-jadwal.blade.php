{{-- Jadwal kronologis per hari. $jadwal = keluaran JadwalGabungan; $semuaTerbuka = desktop admin. --}}
@props(['jadwal', 'semuaTerbuka' => false])
@php($hariIni = (int) now()->isoWeekday())
<div {{ $attributes->class(['nq-linimasa']) }}>
    @foreach ($jadwal as $hari => $baris)
        <details class="nq-linimasa-hari" @if ($semuaTerbuka || $hari === $hariIni || ($loop->first && ! isset($jadwal[$hariIni]))) open @endif>
            <summary>{{ \App\Enums\Hari::from($hari)->getLabel() }} @if ($hari === $hariIni) <x-nq.status jenis="zamrud">Hari ini</x-nq.status> @endif</summary>
            <ol>
                @foreach ($baris as $b)
                    <li>
                        <span class="nq-linimasa-jam">{{ $b['mulai'] }}<small>{{ $b['selesai'] }}</small></span>
                        <div class="nq-linimasa-isi">
                            <strong>{{ $b['mapel'] }}</strong>
                            <span class="nq-linimasa-lencana"><x-nq.rumpun :nilai="$b['rumpun']" /> {{ $b['rombel'] }}</span>
                            <span>{{ $b['pengajar'] ?? 'Pengajar belum diatur' }}@if ($b['ruang']) · Ruang <span class="nq-kode">{{ $b['ruang'] }}</span>@endif</span>
                        </div>
                    </li>
                @endforeach
            </ol>
        </details>
    @endforeach
</div>
