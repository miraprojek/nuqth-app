<x-pdf.ttd :kolom="[
    ['atas' => 'Mengetahui,', 'jabatan' => ($rencana->penyetuju === null ? 'Bidang Kurikulum' : 'Penyetuju').',', 'nama' => $rencana->penyetuju?->name,
        'nomor' => $rencana->status === \App\Enums\StatusRencanaAjar::Disetujui ? 'Disetujui '.$rencana->diputuskan_pada?->translatedFormat('j F Y') : null],
    ['atas' => $kop['kota'], 'jabatan' => istilah('ustadz').' pengampu,', 'nama' => $rencana->penyusun?->nama()],
]" />
