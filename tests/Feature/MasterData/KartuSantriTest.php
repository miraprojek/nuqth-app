<?php

use App\Models\AuditLog;
use App\Models\Santri;
use App\Support\Dokumen\DataKartuSantri;
use App\Support\Dokumen\DokumenSantri;
use App\Support\Settings;
use Illuminate\Database\Eloquent\Collection;

/** Kartu Santri CR80 portrait dan lembar A4 bolak-balik (D-231). */
function santriKartuUji(int $n, array $isi = []): Collection
{
    $unit = unit('SMP', 'smp');
    $kelas = kelasUji($unit);

    return Santri::query()->whereKey(collect(range(1, $n))->map(fn (): int => santriUji($unit, $kelas, $isi)->id))->orderBy('id')->get();
}

function htmlKartuSantri(Collection $santri, string $view = 'dokumen.kartu-santri'): string
{
    return view($view, app(DokumenSantri::class)->dataKartu($santri))->render();
}

it('mencetak kartu satuan CR80 portrait dan lembar A4 dengan jumlah halaman pas', function () {
    $santri = santriKartuUji(10);
    $kartu = app(DokumenSantri::class);
    $satuan = $kartu->kartu($santri->take(1));
    preg_match('#/MediaBox \[([\d. ]+)\]#', $satuan, $m);
    [, , $lebar, $tinggi] = array_map(floatval(...), explode(' ', $m[1]));

    expect(halamanPdf($satuan))->toBe(2)
        ->and($lebar)->toEqualWithDelta(153.07, .1)->and($tinggi)->toEqualWithDelta(242.65, .1)
        ->and(halamanPdf($kartu->kartu($santri->take(9), true)))->toBe(2)
        ->and(halamanPdf($kartu->kartu($santri, true)))->toBe(4);
});

it('mencerminkan kolom sisi belakang supaya jatuh di balik sisi depannya', function () {
    expect(DataKartuSantri::slot(['a', 'b', 'c', 'd'], false))->toBe([0 => 'a', 1 => 'b', 2 => 'c', 3 => 'd'])
        ->and(DataKartuSantri::slot(['a', 'b', 'c', 'd'], true))->toBe([2 => 'a', 1 => 'b', 0 => 'c', 5 => 'd']);
});

it('memuat NIS, QR, dan barcode tanpa data sensitif', function () {
    $santri = santriKartuUji(1, ['nama' => 'Ahmad Kartu', 'nisn' => '0123456789', 'nik' => '3271010101010001', 'tempat_lahir' => 'Bogorkota', 'tanggal_lahir' => '2011-05-17']);
    $data = app(DokumenSantri::class)->dataKartu($santri)['kartu'][0];
    $teks = strip_tags(preg_replace('#<style.*?</style>#s', '', htmlKartuSantri($santri)));

    expect($teks)->toContain('Ahmad Kartu')->toContain((string) $santri[0]->nis)
        ->not->toContain('0123456789')->not->toContain('3271010101010001')->not->toContain('Bogorkota')->not->toContain('17 Mei 2011')
        ->not->toMatch('/\bPIN\b|\bNIK\b|\bNISN\b|saldo/i')
        ->and($data['qr'])->toBe(app(DokumenSantri::class)->qr($santri[0]->isiQr(), 320))
        ->and($data['barcode'])->toStartWith('data:image/svg+xml;base64,')
        ->and(htmlKartuSantri($santri))->toContain($data['qr'])->toContain($data['barcode']);
});

it('menampilkan janji yang muat dan kembali ke ketentuan bila terlalu panjang', function () {
    $santri = santriKartuUji(1);
    $pendek = 'Kami berjanji menjaga adab dan nama baik pondok.';
    app(Settings::class)->set('pondok.janji_santri', $pendek);
    expect(htmlKartuSantri($santri))->toContain($pendek)->not->toContain('Tidak boleh dipinjamkan');

    app(Settings::class)->set('pondok.janji_santri', str_repeat('Janji panjang ', 20));
    expect(htmlKartuSantri($santri))->not->toContain('Janji panjang')->toContain('Tidak boleh dipinjamkan');
});

it('tetap dua halaman untuk nama 150 huruf tanpa foto', function () {
    $santri = santriKartuUji(1, ['nama' => trim(substr(str_repeat('Muhammad Abdurrahman ', 8), 0, 150))]);

    expect(halamanPdf(app(DokumenSantri::class)->kartu($santri)))->toBe(2)
        ->and(halamanPdf(app(DokumenSantri::class)->kartu($santri, true)))->toBe(2);
});

it('membuka lembar A4 lewat parameter rute yang sama dan tetap diaudit', function () {
    $santri = santriKartuUji(1)[0];
    $this->actingAs(admin());
    $isi = (string) $this->get(route('filament.admin.cetak.kartu-santri', ['santri' => $santri->id, 'lembar' => 'a4']))->assertOk()->getContent();

    expect($isi)->toMatch('#/MediaBox \[0\.0+ 0\.0+ 595#')
        ->and(AuditLog::query()->where('action', 'dokumen.catat_cetak_dokumen')->count())->toBe(1);
});
