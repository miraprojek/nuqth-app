{{-- Gaya PDF analitik & profil (Tahap 12D-1), di atas gaya bersama rapor. --}}
@include('dokumen._layout-gaya')
<style>
    .lencana { font-size: 7.4pt; font-weight: bold; }
    .lencana.sementara { background: #C9A227; color: #0E1A16; }
    .lencana.final { background: #EBF3F0; color: #0B5D4B; }
    span.lencana { padding: .6mm 2mm; white-space: nowrap; }
    table.kpi { width: 100%; border-collapse: collapse; margin: 1.5mm 0 2mm; }
    table.kpi td { border: .6pt solid #CBD5D1; background: #F8FAF9; padding: 1.4mm 2.4mm; width: 25%; height: 13mm; vertical-align: top; line-height: 1.05; }
    table.kpi .l { color: #5A6863; font-size: 7pt; white-space: nowrap; }
    table.kpi .v { font-size: 14pt; font-weight: bold; font-variant-numeric: tabular-nums; }
    table.panel { width: 100%; border-collapse: collapse; margin-bottom: 2mm; page-break-inside: avoid; }
    table.panel td { width: 50%; border: .6pt solid #CBD5D1; padding: 1.4mm; vertical-align: top; text-align: center; }
    .jp { font-size: 8.5pt; font-weight: bold; color: #0B5D4B; text-align: left; margin-bottom: .8mm; }
    table.nilai td.r { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
    table.nilai td.alasan { font-size: 7.2pt; }
    table.nilai td.nw { white-space: nowrap; }
    .st-merah { color: #B91C1C; font-weight: bold; }
    .st-kuning { color: #161A19; font-weight: bold; }
    .st-hijau { color: #0B5D4B; font-weight: bold; }
    .catatan { color: #5A6863; font-size: 7pt; line-height: 1.15; margin: 1mm 0 1.6mm; }
    .halaman-baru { page-break-before: always; }
</style>
