{{-- Isi percakapan AI Tutor (baca-saja, diaudit oleh BukaRiwayatTutor). Segmen Arab → rtl/Amiri via portal.tutor-teks. --}}
<div class="nq-tutor nq-tutor-panel">
    @if ($sesi->ditandai)
        <x-nq.status jenis="warn">Ditandai: {{ $sesi->alasan_ditandai }}</x-nq.status>
    @endif
    <ol class="nq-tutor-log" aria-label="Percakapan">
        @forelse ($pesan as $p)
            <li @class(['nq-tutor-pesan', 'nq-tutor-'.$p['peran'], 'nq-tutor-ditandai' => $p['di_luar_koridor']])>
                <small class="nq-tutor-waktu nq-angka">{{ $p['peran'] === 'santri' ? istilah('santri') : 'AI Tutor' }} · {{ $p['waktu'] }}</small>
                @include('portal.tutor-teks', ['teks' => $p['isi']])
            </li>
        @empty
            <li><x-nq.empty-state judul="Belum ada pesan" /></li>
        @endforelse
    </ol>
</div>
