<?php

use App\Actions\Santri\MutasiSantri;
use App\Models\AuditLog;
use App\Models\MutasiSantri as Mutasi;
use App\Support\Dokumen\DokumenSantri;

function siapPdf(): array
{
    $unit = unit('SMP', 'smp');
    $kelas = kelasUji($unit);
    $santri = santriUji($unit, $kelas, ['nama' => 'Ahmad Kartu', 'nisn' => '0123456789']);

    return [$unit, $kelas, $santri];
}

it('mencetak kartu santri CR80 depan-belakang sebagai PDF dan mencatatnya di audit', function () {
    [, , $santri] = siapPdf();
    $this->actingAs(admin());

    $respons = $this->get(route('filament.admin.cetak.kartu-santri', ['santri' => $santri->id]));

    $respons->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect(substr((string) $respons->getContent(), 0, 4))->toBe('%PDF')
        ->and(preg_match_all('#/Type\s*/Page\b(?!s)#', (string) $respons->getContent()))->toBe(2); // tepat depan + belakang

    $audit = AuditLog::query()->where('action', 'dokumen.catat_cetak_dokumen')->sole();
    expect($audit->after['jenis'])->toBe('kartu_santri')
        ->and($audit->subject_id)->toBe($santri->id);
});

it('mencetak kartu satu kelas, buku induk, dan surat mutasi', function () {
    [$unit, $kelas, $santri] = siapPdf();
    santriUji($unit, $kelas);
    $admin = admin();
    $this->actingAs($admin);

    $kartuKelas = $this->get(route('filament.admin.cetak.kartu-santri', ['kelas' => $kelas->id]));
    expect(substr((string) $kartuKelas->getContent(), 0, 4))->toBe('%PDF')
        ->and(preg_match_all('#/Type\s*/Page\b(?!s)#', (string) $kartuKelas->getContent()))->toBe(4);

    $induk = $this->get(route('filament.admin.cetak.buku-induk', ['santri' => $santri->id]));
    $induk->assertOk()->assertHeader('Content-Type', 'application/pdf');

    jalankan(MutasiSantri::class, $admin, ['santri_id' => $santri->id, 'jenis' => 'keluar', 'tanggal' => now()->toDateString(), 'alasan' => 'Pindah domisili']);
    $surat = $this->get(route('filament.admin.cetak.surat-mutasi', ['mutasi' => Mutasi::query()->sole()->id]));
    $surat->assertOk();
    expect(substr((string) $surat->getContent(), 0, 4))->toBe('%PDF');
});

it('menolak cetak bagi peran tanpa izin santri.cetak dan santri di luar cakupan', function () {
    [$unit, , $santri] = siapPdf();
    $lain = unit('SMK', 'smk');
    $santriLain = santriUji($lain);

    $this->actingAs(pengguna('wakil_humas', [$unit], ['app_authentication_secret' => 'JBSWY3DPEHPK3PXP']));
    $this->get(route('filament.admin.cetak.kartu-santri', ['santri' => $santri->id]))->assertForbidden();

    $this->actingAs(pengguna('wakil_kesiswaan', [$unit], ['app_authentication_secret' => 'JBSWY3DPEHPK3PXP']));
    $this->get(route('filament.admin.cetak.kartu-santri', ['santri' => $santri->id]))->assertOk();
    $this->get(route('filament.admin.cetak.kartu-santri', ['santri' => $santriLain->id]))->assertNotFound();
});

it('isi QR kartu adalah UUID santri, bukan data pribadi', function () {
    [, , $santri] = siapPdf();

    expect($santri->isiQr())->toBe('NUQTH:S:'.$santri->uuid)
        ->and(app(DokumenSantri::class)->qr($santri->isiQr()))->toStartWith('data:image/svg+xml;base64,');
});
