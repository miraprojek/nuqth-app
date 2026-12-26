@php
    use App\Accounting\Rupiah;
    /** @var \App\Models\Penjualan $p */
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Struk {{ $p->nomor }}</title>
    <x-nq.ikon-tab />
    <style>
        @page { size: 80mm auto; margin: 0; }
        * { box-sizing: border-box; }
        body { margin: 0 auto; width: 80mm; padding: 4mm; font: 12px/1.45 ui-monospace, Consolas, "Courier New", monospace; color: #000; background: #fff; }
        h1 { margin: 0; font-size: 14px; text-align: center; }
        p { margin: 0; }
        .t { text-align: center; }
        hr { border: 0; border-top: 1px dashed #000; margin: 2.5mm 0; }
        table { width: 100%; border-collapse: collapse; }
        td { padding: 0.4mm 0; vertical-align: top; }
        .n { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
        .total td { font-weight: 700; font-size: 14px; padding-top: 1.5mm; }
        .batal { margin: 2mm 0; padding: 1mm; border: 2px solid #000; text-align: center; font-weight: 700; }
        button { display: block; width: 100%; min-height: 44px; margin-top: 5mm; font: inherit; font-weight: 700; }
        @media print { button { display: none; } }
    </style>
</head>
<body>
    <h1>{{ pengaturan('pondok.nama', config('app.name')) }}</h1>
    <p class="t">{{ $p->outlet?->nama }}</p>
    <hr>
    <p>{{ $p->nomor }}</p>
    <p>{{ $p->created_at?->format('d/m/Y H.i') }} · Kasir {{ $p->kasir?->name ?? '—' }}</p>
    @if ($p->santri)<p>{{ $p->santri->nama }}@if ($p->santri->nis) ({{ $p->santri->nis }})@endif</p>@endif
    @if ($p->pegawai)<p>{{ $p->pegawai->nama() }}</p>@endif
    @if ($p->status === \App\Enums\StatusDokumen::Batal)<p class="batal">DIBATALKAN</p>@endif
    <hr>
    <table>
        @foreach ($p->item as $i)
            <tr><td colspan="2">{{ $i->nama }}</td></tr>
            <tr><td>{{ $i->qty }} × {{ Rupiah::format($i->harga) }}</td><td class="n">{{ Rupiah::format($i->subtotal) }}</td></tr>
        @endforeach
    </table>
    <hr>
    <table>
        <tr class="total"><td>Total</td><td class="n">{{ Rupiah::format($p->total) }}</td></tr>
        @if ($p->metode === 'tunai')
            <tr><td>Tunai</td><td class="n">{{ Rupiah::format($p->uang_diterima) }}</td></tr>
            <tr><td>Kembali</td><td class="n">{{ Rupiah::format($p->uang_diterima - $p->total) }}</td></tr>
        @else
            <tr><td colspan="2">Dibayar dengan {{ \App\Models\Penjualan::labelMetode($p->metode) }}</td></tr>
        @endif
    </table>
    <hr>
    <p class="t">Terima kasih. Simpan struk ini.</p>
    <button type="button" onclick="window.print()">Cetak struk</button>
</body>
</html>
