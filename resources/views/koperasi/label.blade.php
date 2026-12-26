@php
    use App\Accounting\Rupiah;
    use App\Support\Koperasi\Code128;
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Label barcode</title>
    <x-nq.ikon-tab />
    <style>
        /* A4, 3 × 8 label 70 × 37 mm (label stiker umum tanpa tepi). */
        @page { size: A4; margin: 0; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: "Plus Jakarta Sans", Arial, sans-serif; color: #000; background: #fff; }
        .lembar { display: grid; grid-template-columns: repeat(3, 70mm); grid-auto-rows: 37mm; width: 210mm; }
        .label { padding: 3mm 4mm; overflow: hidden; text-align: center; break-inside: avoid; }
        .nama { font-size: 10pt; font-weight: 700; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .harga { font-size: 11pt; font-weight: 700; font-variant-numeric: tabular-nums; }
        svg { display: block; width: 62mm; height: 14mm; margin: 1mm auto 0; }
        .kode { font: 8pt ui-monospace, Consolas, monospace; letter-spacing: 0.05em; }
        .galat { font-size: 8pt; margin-top: 3mm; }
        .alat { padding: 12px; }
        button { min-height: 44px; padding: 0 20px; font: inherit; font-weight: 700; }
        @media print { .alat { display: none; } }
    </style>
</head>
<body>
    <div class="alat"><button type="button" onclick="window.print()">Cetak label</button></div>
    <div class="lembar">
        @foreach ($produk as $p)
            @php($kode = $p->barcode ?? $p->kode)
            @php($svg = Code128::svg($kode))
            @for ($i = 0; $i < $salinan; $i++)
                <div class="label">
                    <div class="nama">{{ $p->nama }}</div>
                    <div class="harga">{{ Rupiah::format($p->harga_jual) }}</div>
                    @if ($svg){!! $svg !!}<div class="kode">{{ $kode }}</div>@else<div class="galat">Kode {{ $kode }} memuat huruf yang tidak bisa dijadikan barcode.</div>@endif
                </div>
            @endfor
        @endforeach
    </div>
</body>
</html>
