{{-- Rincian PO koperasi + riwayat penerimaan (Tahap 12F-1). $po: App\Models\KoperasiPo --}}
@php
    use App\Accounting\Rupiah;
@endphp
<div class="nq-ku-dampak">
    <dl class="nq-ku-dampak-daftar">
        <div><dt>Vendor</dt><dd>{{ $po->vendor->nama }}</dd></div>
        <div><dt>Outlet</dt><dd>{{ $po->outlet->nama }}</dd></div>
        <div><dt>Diajukan oleh</dt><dd>{{ $po->pengaju?->name ?? '—' }}</dd></div>
        <div><dt>Disetujui oleh</dt><dd>{{ $po->penyetuju?->name ?? '—' }}</dd></div>
        @if ($po->catatan)<div><dt>Catatan</dt><dd>{{ $po->catatan }}</dd></div>@endif
    </dl>
    <div style="overflow-x:auto">
        <table class="nq-pb-tabel">
            <thead><tr><th>Barang</th><th class="nq-pb-num">Pesan</th><th class="nq-pb-num">Datang</th><th class="nq-pb-num">Harga</th><th class="nq-pb-num">Subtotal</th></tr></thead>
            <tbody>
                @foreach ($po->item as $i)
                    <tr><td>{{ $i->nama }}</td><td class="nq-pb-num">{{ $i->qty_pesan }}</td><td class="nq-pb-num">{{ $i->qty_terima }}</td><td class="nq-pb-num">{{ Rupiah::format($i->harga) }}</td><td class="nq-pb-num">{{ Rupiah::format($i->qty_pesan * $i->harga) }}</td></tr>
                @endforeach
            </tbody>
            <tfoot><tr><td colspan="4"><strong>Total</strong></td><td class="nq-pb-num"><strong>{{ Rupiah::format($po->total) }}</strong></td></tr></tfoot>
        </table>
    </div>
    @if ($po->terima->isNotEmpty())
        <div style="overflow-x:auto">
            <table class="nq-pb-tabel">
                <thead><tr><th>Penerimaan</th><th>Tanggal</th><th>Faktur</th><th>Bayar</th><th class="nq-pb-num">Nilai</th><th>Status</th></tr></thead>
                <tbody>
                    @foreach ($po->terima as $t)
                        <tr><td class="nq-kode">{{ $t->nomor }}</td><td>{{ $t->tanggal->format('d/m/Y') }}</td><td>{{ $t->no_faktur ?? '—' }}</td><td>{{ $t->utang ? 'Utang '.$t->utang->nomor : 'Kas/bank' }}</td><td class="nq-pb-num">{{ Rupiah::format($t->total) }}</td>
                            <td><x-nq.status :jenis="$t->status === \App\Enums\StatusKoperasi::Batal ? 'netral' : 'ok'">{{ $t->status === \App\Enums\StatusKoperasi::Batal ? 'Dibatalkan' : 'Diterima' }}</x-nq.status></td></tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
