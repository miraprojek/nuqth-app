<?php

use App\Actions\Analitik\CetakLaporanAnalitik;
use App\Actions\Analitik\CetakProfilPerkembangan;
use App\Agent\Actor;
use App\Enums\RumpunMapel;
use App\Enums\Semester;
use App\Enums\TipeRombel;
use App\Filament\Pages\AnalitikHasilBelajar;
use App\Models\AuditLog;
use App\Models\DokumenVerifikasi;
use App\Models\MapelKelas;
use App\Models\Nilai;
use App\Models\Rapor;
use App\Queries\Analitik\AnalitikHasilBelajar as DataAnalitik;
use App\Support\Dokumen\DokumenRapor;
use App\Support\Dokumen\FontArab;
use Illuminate\Auth\Access\AuthorizationException;
use Livewire\Livewire;

/* Tahap 12D-1 (6/8): Laporan Analitik Lembaga (ANL.) & Profil Perkembangan (PRF.). */

/** Rombel 4 TMI A (Sem 7) + riwayat beku Sem 6 di 3 TMI A TA lalu: Ahmad naik (hijau), Budi anjlok & 2 mapel < KKM (merah). */
function analitikUji(): array
{
    hariUji();
    $j = duaJalurUji();
    $kelas = $j['biasa'];
    [$ahmad, $budi] = [santriUji($j['tmi'], $kelas, ['nama' => 'Ahmad']), santriUji($j['tmi'], $kelas, ['nama' => 'Budi'])];
    $komponen = komponenBawaan($j['tmi']->id);

    foreach (['IML' => "Al-Imla'", 'FQH' => 'Al-Fiqh'] as $kode => $nama) {
        $mk = MapelKelas::query()->create(['kelas_id' => $kelas->id, 'mapel_id' => mapelRumpun($j['tmi'], RumpunMapel::KepesantrenanTmi, $kode, ['nama' => $nama])->id, 'jam_per_minggu' => 2]);
        $k = ['santri' => [$ahmad, $budi], 'komponen' => $komponen, 'mk' => $mk];
        isiKhs($k, 0, ['harian' => 90, 'tugas' => 90, 'pts' => 90, 'pas' => 90]);
        isiKhs($k, 1, ['harian' => 55, 'tugas' => 55, 'pts' => 55, 'pas' => 55]);
    }

    $taLalu = taAktif($j['tmi'], '2025/2026', false);
    $lalu = kelasUji($j['tmi'], $taLalu, nama: '3 TMI A', tingkat: 3);

    foreach ([[$ahmad, 85.0], [$budi, 80.0]] as [$s, $rata]) {
        Rapor::query()->create([
            'santri_id' => $s->id, 'kelas_id' => $lalu->id, 'unit_id' => $j['tmi']->id, 'tahun_ajaran_id' => $taLalu->id, 'semester' => 2,
            'template' => 'diniyah', 'status' => 'terbit', 'nomor' => 'R-'.$s->id,
            'data' => ['santri' => ['nis' => $s->nis, 'nama' => $s->nama], 'rata' => $rata, 'kehadiran' => ['sakit' => 0, 'izin' => 0, 'alpa' => 1],
                'mapel' => [['mapel_id' => 1, 'nama' => "Al-Imla'", 'kelompok' => 'diniyah', 'bidang' => null, 'kkm' => 70, 'nilai' => $rata]]],
        ]);
    }

    return ['j' => $j, 'kelas' => $kelas, 'ahmad' => $ahmad, 'budi' => $budi];
}

it('menghitung KPI, tren lintas semester, EWS & 5 besar dari nilai berjalan + rapor beku', function () {
    $u = analitikUji();
    $L = app(DataAnalitik::class)->hitung(TipeRombel::PondokTmi, $u['j']['tmi']->id, $u['kelas']->tahun_ajaran_id, Semester::Ganjil);

    expect($L['kpi']['santri'])->toBe(2)
        ->and($L['kpi']['tuntas_persen'])->toBe(50.0)
        ->and($L['kpi']['ews'])->toBe(['merah' => 1, 'kuning' => 0, 'hijau' => 1])
        ->and($L['tren']['label'])->toBe(['Sem 6', 'Sem 7'])
        ->and($L['tren']['nilai'][0])->toBe(82.5)
        ->and($L['ews'][0])->toMatchArray(['nama' => 'Budi', 'status' => 'merah'])
        ->and($L['ews'][0]['alasan'][0])->toStartWith('Rata-rata turun')
        ->and($L['top'][0]['nama'])->toBe('Ahmad')
        ->and(array_column($L['mapel'], 'bawah'))->toBe([1, 1])
        ->and($L['sementara'])->toBeTrue();
});

it('populasi KPI, histogram, dan EWS sama; santri tanpa nilai hanya jadi catatan', function () {
    $u = analitikUji();
    santriUji($u['j']['tmi'], $u['kelas'], ['nama' => 'Citra']);
    $L = app(DataAnalitik::class)->hitung(TipeRombel::PondokTmi, $u['j']['tmi']->id, $u['kelas']->tahun_ajaran_id, Semester::Ganjil);

    expect($L['kpi']['santri'])->toBe(2)
        ->and($L['kpi']['belum_bernilai'])->toBe(1)
        ->and(count($L['distribusi']))->toBe(2)
        ->and(array_sum($L['kpi']['ews']))->toBe(2);
});

it('mencetak laporan ANL. & profil PRF. ber-QR tanpa membocorkan nilai ke metadata publik', function () {
    $u = analitikUji();
    $anl = jalankan(CetakLaporanAnalitik::class, Actor::system(), ['jalur' => 'pondok_tmi', 'unit_id' => $u['j']['tmi']->id, 'tahun_ajaran_id' => $u['kelas']->tahun_ajaran_id, 'semester' => 1])->data;
    $prf = jalankan(CetakProfilPerkembangan::class, Actor::system(), ['kelas_id' => $u['kelas']->id, 'semester' => 1])->data;

    expect($anl['qr']['kode'])->toStartWith('ANL.2026-1.')
        ->and(collect($prf['profil'])->pluck('qr.kode')->unique())->toHaveCount(2)
        ->and($prf['profil'][1]['semester'][0]['label'])->toBe('Sem 6')
        ->and($prf['profil'][1]['kpi']['ews'])->toBe('merah')
        ->and($prf['profil'][1]['tabel']['kolom'])->toBe(['Sem 6', 'Sem 7']);

    $dok = DokumenVerifikasi::query()->where('jenis_dokumen', 'analitik')->sole();
    expect($dok->subjek_type)->toBe('unit')->and(json_encode($dok->metadata_publik_json))->not->toContain('55', '90');

    $pdf = app(DokumenRapor::class);
    $html = view('dokumen.analitik.laporan', [...$anl, 'pondok' => [], 'fontArab' => FontArab::berkas()])->render().view('dokumen.analitik.profil', [...$prf, 'pondok' => [], 'fontArab' => FontArab::berkas()])->render();
    expect($html)->toContain($anl['qr']['kode'], $prf['profil'][0]['qr']['kode'], 'DATA SEMENTARA', '▲ Merah')
        ->and(substr_count($html, 'class="qr-verif"'))->toBe(3)
        ->and($html)->toContain('nilai mapel ≥ KKM', 'Wali Kelas', 'Orang Tua / Wali')
        ->and(halamanPdf($pdf->analitik($anl)))->toBe(2)
        ->and(halamanPdf($pdf->profil($prf)))->toBe(2);
});

it('membatasi cakupan: wali kelas hanya rombelnya, unduhan admin diaudit no-store, halaman tampil', function () {
    $u = analitikUji();
    $ustadz = pengguna('ustadz', [$u['j']['tmi']]);

    expect(fn () => jalankan(CetakLaporanAnalitik::class, $ustadz, ['jalur' => 'pondok_tmi', 'unit_id' => $u['j']['tmi']->id, 'tahun_ajaran_id' => $u['kelas']->tahun_ajaran_id, 'semester' => 1]))
        ->toThrow(AuthorizationException::class);

    $r = $this->actingAs(admin())->get(route('filament.admin.akademik.analitik', ['jalur' => 'pondok_tmi', 'unit' => $u['j']['tmi']->id, 'ta' => $u['kelas']->tahun_ajaran_id, 'semester' => 1]))
        ->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect($r->headers->get('Cache-Control'))->toContain('no-store')
        ->and(AuditLog::query()->where('action', app(CetakLaporanAnalitik::class)->key())->exists())->toBeTrue();
    $this->get(route('filament.admin.akademik.profil', ['kelas' => $u['kelas']->id, 'semester' => 1, 'santri' => $u['budi']->id]))->assertOk();

    Livewire::test(AnalitikHasilBelajar::class)->assertSee('Peringatan dini')->assertSee('Budi')
        ->set('kelasId', $u['kelas']->id)->set('santriId', $u['budi']->id)->assertSee('Cetak profil santri')->assertSee('Sem 6');
});

it('cache layar lembaga memberi hasil sama dan langsung ikut saat nilai dikoreksi', function () {
    $u = analitikUji();
    $arg = [TipeRombel::PondokTmi, $u['j']['tmi']->id, $u['kelas']->tahun_ajaran_id, Semester::Ganjil];
    $awal = app(DataAnalitik::class)->lembaga(...$arg);

    expect($awal)->toEqual(app(DataAnalitik::class)->hitung(...$arg));

    // Dalam detik yang sama: updated_at tidak berubah, jumlah angka yang membedakan.
    Nilai::query()->where('santri_id', $u['budi']->id)->get()->each(fn (Nilai $n) => $n->update(['angka' => 95]));

    expect(app(DataAnalitik::class)->lembaga(...$arg)['kpi']['tuntas_persen'])->toBe(100.0);
});
