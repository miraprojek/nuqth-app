{{-- Satu baris capaian: silabus & pertemuan, angka selalu tertulis di samping batang (App\Queries\Kurikulum\CapaianKurikulum). --}}
@props(['baris'])
<li {{ $attributes->class(['nq-capaian-baris']) }}>
    <div class="nq-capaian-nama">
        <strong>{{ $baris['label'] }}</strong>
        @if ($baris['ket'])<span>{{ $baris['ket'] }}</span>@endif
    </div>
    @foreach ([['Silabus', $baris['persen_butir'], $baris['tuntas'], $baris['butir'], 'butir', 'ok'], ['Pertemuan', $baris['persen_pertemuan'], $baris['terlaksana'], $baris['target'], 'pertemuan', 'netral']] as [$judul, $persen, $capai, $dari, $satuan, $jenis])
        <div class="nq-capaian-ukur">
            <span>{{ $judul }}</span>
            <x-nq.progres :nilai="$persen ?? 0" :jenis="$jenis" :label="$judul.' '.$baris['label']" />
            <strong class="nq-angka">{{ $persen === null ? '—' : $persen.'%' }}</strong>
            <small class="nq-angka">{{ $dari === 0 ? ($satuan === 'butir' ? 'Silabus belum diisi' : 'Target belum diatur') : number_format($capai, 0, ',', '.').'/'.number_format($dari, 0, ',', '.').' '.$satuan }}</small>
        </div>
    @endforeach
</li>
