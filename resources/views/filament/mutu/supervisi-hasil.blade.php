{{-- Rincian hasil supervisi: skor tiap butir (tabular), nilai berbobot + kategori bersimbol & teks. --}}
@php $k = $s->nilai === null ? null : \App\Enums\KategoriMutu::dariSkor((float) $s->nilai); @endphp
<div class="nq nq-dasbor">
    <div class="nq-skor">
        <div class="nq-skor-kiri">
            <span class="nq-skor-label">Nilai supervisi</span>
            <span class="nq-skor-angka nq-angka">{{ number_format((float) $s->nilai, 1, ',', '.') }}</span>
            @if ($k)<div><x-nq.status :jenis="$k->jenis()">{{ $k->getLabel() }}</x-nq.status></div>@endif
        </div>
        <div class="nq-skor-kanan"><span class="nq-skor-meta">{{ $s->instrumen->nama }} · {{ $s->tanggal->translatedFormat('j F Y') }}</span></div>
    </div>
    <table class="nq-tabel">
        <thead><tr><th>Butir</th><th class="text-end">Bobot</th><th class="text-end">Skor</th></tr></thead>
        <tbody>
            @foreach ((array) $s->instrumen->butir as $b)
                <tr>
                    <td>{{ $b['kode'] }}. {{ $b['aspek'] }}</td>
                    <td class="nq-angka text-end">{{ $b['bobot'] }}</td>
                    <td class="nq-angka text-end">{{ $skala[$s->skor[$b['kode']] ?? 0] ?? '—' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    @if ($s->catatan)<p><strong>Catatan:</strong> {{ $s->catatan }}</p>@endif
    @if ($s->tindak_lanjut)<p><strong>Tindak lanjut:</strong> {{ $s->tindak_lanjut }}</p>@endif
</div>
