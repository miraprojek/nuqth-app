{{-- Kop Buku Rapor Pondok: nama Arab + Latin (Inggris untuk versi EN). --}}
@php($L = $b['lembaga'])
<x-pdf.kop :logo="$pondok['logo'] ?? null" :nama="($bahasa ?? 'id') === 'en' ? ($L['nama_inggris'] ?: $L['nama']) : $L['nama']" :arab="$L['nama_arab']" :npsn="$L['npsn']"
    :alamat="$L['alamat']" :kontak="$L['kontak'] ?? ''" :bismillah="$bismillah ?? false" />
