<?php

use App\Actions\Tahfidz\AturAnggotaHalaqah;
use App\Actions\Tahfidz\AturTargetTahfidz;
use App\Actions\Tahfidz\BatalkanSetoran;
use App\Actions\Tahfidz\BuatHalaqah;
use App\Actions\Tahfidz\CatatSetoranHafalan;
use App\Actions\Tahfidz\CatatUjianTasmi;
use App\Models\AuditLog;
use App\Models\Kelas;
use App\Models\Pegawai;
use App\Models\Santri;
use App\Models\SetoranHafalan;
use App\Models\TahfidzCapaian;
use App\Models\Unit;
use App\Queries\Pembinaan\ProgresTahfidz;
use App\Support\Tahfidz\Mushaf;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

beforeEach(fn () => hariUji());

/** @return array{unit: Unit, kelas: Kelas, santri: list<Santri>, ustadz: Pegawai, halaqah: int} */
function halaqahUji(int $jumlah = 2): array
{
    $unit = unit();
    $kelas = kelasUji($unit, nama: '1A', tingkat: 1);
    $santri = [];

    for ($i = 0; $i < $jumlah; $i++) {
        $santri[] = santriUji($unit, $kelas);
    }

    $ustadz = ustadzUji($unit);
    $halaqah = (int) jalankan(BuatHalaqah::class, admin(), [
        'unit_id' => $unit->id, 'nama' => 'Halaqah Uji', 'jenis' => 'tahfidz', 'pembimbing_id' => $ustadz->id,
    ])->data['id'];
    jalankan(AturAnggotaHalaqah::class, admin(), ['halaqah_id' => $halaqah, 'santri_ids' => array_map(fn ($s) => $s->id, $santri)]);

    return compact('unit', 'kelas', 'santri', 'ustadz', 'halaqah');
}

/** @return array<string, int> */
function entriSetoran(int $santriId, int $awal, int $akhir, int $kelancaran = 85, int $tajwid = 80): array
{
    [$sa, $aa] = Mushaf::posisi($awal);
    [$sb, $ab] = Mushaf::posisi($akhir);

    return ['santri_id' => $santriId, 'surah_awal' => $sa, 'ayat_awal' => $aa, 'surah_akhir' => $sb, 'ayat_akhir' => $ab, 'nilai_kelancaran' => $kelancaran, 'nilai_tajwid' => $tajwid];
}

it('ziyadah lulus menambah capaian 30 juz; murajaah & tidak lulus tidak', function () {
    $h = halaqahUji();
    [$a, $b] = $h['santri'];
    [$awal30, $akhir30] = Mushaf::rentangJuz(30);
    $ustadz = $h['ustadz']->user;

    $hasil = jalankan(CatatSetoranHafalan::class, $ustadz, [
        'tanggal' => '2026-12-14', 'jenis' => 'ziyadah', 'halaqah_id' => $h['halaqah'],
        'entri' => [entriSetoran($a->id, $awal30, $akhir30), entriSetoran($b->id, $awal30, $awal30 + 9, 50, 50)],
    ]);

    expect($hasil->isOk())->toBeTrue();

    $capA = TahfidzCapaian::query()->where('santri_id', $a->id)->sole();
    expect($capA->juz_penuh)->toBe(1)
        ->and($capA->per_juz[29])->toBe(Mushaf::ayatDalamJuz(30))
        ->and(SetoranHafalan::query()->where('santri_id', $b->id)->sole()->predikat)->toBe('Rasib')
        ->and(TahfidzCapaian::query()->where('santri_id', $b->id)->value('ayat_hafal') ?? 0)->toBe(0);

    jalankan(CatatSetoranHafalan::class, $ustadz, [
        'tanggal' => '2026-12-14', 'jenis' => 'murajaah', 'halaqah_id' => $h['halaqah'],
        'entri' => [entriSetoran($b->id, 1, 7)],
    ]);

    expect(TahfidzCapaian::query()->where('santri_id', $b->id)->value('ayat_hafal') ?? 0)->toBe(0)
        ->and(AuditLog::query()->where('action', 'tahfidz.catat_setoran_hafalan')->count())->toBe(2);

    // Peta progres menampilkan 30 sel per santri.
    $rinci = app(ProgresTahfidz::class)->rinci($a);
    expect($rinci['per_juz'])->toHaveCount(30)->and($rinci['juz_penuh'])->toBe(1);
});

it('menolak rentang ayat yang tidak ada di mushaf atau terbalik', function () {
    $h = halaqahUji(1);
    $s = $h['santri'][0];

    expect(fn () => jalankan(CatatSetoranHafalan::class, $h['ustadz']->user, [
        'tanggal' => '2026-12-14', 'jenis' => 'ziyadah', 'halaqah_id' => $h['halaqah'],
        'entri' => [['santri_id' => $s->id, 'surah_awal' => 1, 'ayat_awal' => 1, 'surah_akhir' => 1, 'ayat_akhir' => 8, 'nilai_kelancaran' => 80, 'nilai_tajwid' => 80]],
    ]))->toThrow(ValidationException::class, 'Surah 1 hanya 7 ayat.');

    expect(fn () => jalankan(CatatSetoranHafalan::class, $h['ustadz']->user, [
        'tanggal' => '2026-12-14', 'jenis' => 'ziyadah', 'halaqah_id' => $h['halaqah'],
        'entri' => [['santri_id' => $s->id, 'surah_awal' => 2, 'ayat_awal' => 10, 'surah_akhir' => 2, 'ayat_akhir' => 5, 'nilai_kelancaran' => 80, 'nilai_tajwid' => 80]],
    ]))->toThrow(ValidationException::class);

    expect(fn () => jalankan(CatatSetoranHafalan::class, $h['ustadz']->user, [
        'tanggal' => '2026-12-15', 'jenis' => 'ziyadah', 'halaqah_id' => $h['halaqah'],
        'entri' => [entriSetoran($s->id, 1, 7)],
    ]))->toThrow(ValidationException::class);

    expect(SetoranHafalan::query()->count())->toBe(0);
});

it('pembimbing hanya boleh mencatat setoran anggota halaqahnya', function () {
    $h = halaqahUji(1);
    $lain = santriUji($h['unit'], $h['kelas']);

    expect(fn () => jalankan(CatatSetoranHafalan::class, $h['ustadz']->user, [
        'tanggal' => '2026-12-14', 'jenis' => 'ziyadah', 'entri' => [entriSetoran($lain->id, 1, 7)],
    ]))->toThrow(AuthorizationException::class);
});

it('membatalkan setoran menghitung ulang capaian', function () {
    $h = halaqahUji(1);
    $s = $h['santri'][0];
    [$awal30, $akhir30] = Mushaf::rentangJuz(30);

    jalankan(CatatSetoranHafalan::class, $h['ustadz']->user, [
        'tanggal' => '2026-12-14', 'jenis' => 'ziyadah', 'halaqah_id' => $h['halaqah'], 'entri' => [entriSetoran($s->id, $awal30, $akhir30)],
    ]);
    $setoran = SetoranHafalan::query()->sole();

    jalankan(BatalkanSetoran::class, admin(), ['id' => $setoran->id, 'alasan' => 'Salah input santri']);

    expect(TahfidzCapaian::query()->where('santri_id', $s->id)->value('juz_penuh'))->toBe(0)
        ->and(SetoranHafalan::query()->count())->toBe(0)
        ->and(SetoranHafalan::withTrashed()->count())->toBe(1);
});

it('target per kelas dan ujian tasmi tersimpan', function () {
    $h = halaqahUji(2);

    $hasil = jalankan(AturTargetTahfidz::class, admin(), [
        'kelas_id' => $h['kelas']->id, 'juz' => [30, 29], 'mulai' => '2026-07-13', 'target_selesai' => '2027-06-20',
    ]);
    expect($hasil->isOk())->toBeTrue();

    $tasmi = jalankan(CatatUjianTasmi::class, $h['ustadz']->user, [
        'santri_id' => $h['santri'][0]->id, 'juz' => 30, 'tanggal' => '2026-12-14',
        'nilai_kelancaran' => 90, 'nilai_tajwid' => 88, 'nilai_fashahah' => 92,
    ]);
    expect($tasmi->isOk())->toBeTrue();
});
