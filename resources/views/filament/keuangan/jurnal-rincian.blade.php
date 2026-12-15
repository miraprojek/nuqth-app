{{-- Rincian baris jurnal (hanya baca). $jurnal: Jurnal dengan baris.akun --}}
@php use App\Accounting\Rupiah; @endphp
<div class="nq-ku-dampak">
    <dl class="nq-ku-dampak-daftar">
        <div><dt>Nomor</dt><dd class="nq-kode">{{ $jurnal->nomor }}</dd></div>
        <div><dt>Tanggal</dt><dd>{{ $jurnal->tanggal->translatedFormat('j F Y') }}</dd></div>
        <div><dt>Sumber</dt><dd>{{ $jurnal->sumber->getLabel() }}</dd></div>
        <div><dt>Dibuat</dt><dd>{{ $jurnal->pembuat?->name ?? 'Sistem' }} · {{ $jurnal->kanal }}</dd></div>
    </dl>
    @if ($jurnal->status === 'void')
        <x-nq.status jenis="danger">Dibatalkan — dibalik oleh {{ $jurnal->pembalik?->nomor }}</x-nq.status>
    @endif
    @if ($jurnal->asal)
        <x-nq.status jenis="info">Jurnal pembalik untuk {{ $jurnal->asal->nomor }}</x-nq.status>
    @endif
    <div class="nq-pb-tabel-wadah">
        <table class="nq-pb-tabel">
            <thead><tr><th>Akun</th><th>Dana</th><th class="nq-pb-num">Debit</th><th class="nq-pb-num">Kredit</th></tr></thead>
            <tbody>
                @foreach ($jurnal->baris as $b)
                    <tr>
                        <td><span class="nq-kode">{{ $b->akun?->kode }}</span> {{ $b->akun?->nama }}@if ($b->keterangan)<span class="nq-pb-sub">{{ $b->keterangan }}</span>@endif</td>
                        <td>{{ $b->dana->getLabel() }}</td>
                        <td class="nq-pb-num">{{ $b->debit > 0 ? Rupiah::format($b->debit) : '' }}</td>
                        <td class="nq-pb-num">{{ $b->kredit > 0 ? Rupiah::format($b->kredit) : '' }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr><td colspan="2"><strong>Total</strong></td>
                    <td class="nq-pb-num"><strong>{{ Rupiah::format((int) $jurnal->baris->sum('debit')) }}</strong></td>
                    <td class="nq-pb-num"><strong>{{ Rupiah::format((int) $jurnal->baris->sum('kredit')) }}</strong></td></tr>
            </tfoot>
        </table>
    </div>
    <p class="nq-ku-dampak-catatan">{{ $jurnal->keterangan }}</p>
</div>
