<?php

use App\Actions\Asrama\BuatGedungAsrama;
use App\Actions\Asrama\BuatKamar;
use App\Actions\Asrama\CatatPresensiAsrama;
use App\Actions\Asrama\TempatkanKamar;
use App\Actions\Santri\Kesiswaan\AturAnggotaEkskul;
use App\Actions\Santri\Kesiswaan\BuatEkskul;
use App\Actions\Santri\Kesiswaan\IsiKebiasaanHarian;
use App\Actions\Santri\Kesiswaan\NilaiEkskul;
use App\Actions\Uks\CatatKunjunganUks;
use App\Actions\Uks\CatatPemeriksaanUks;
use App\Actions\Uks\SelesaikanKunjunganUks;
use App\Enums\Kebiasaan;
use App\Models\AuditLog;
use App\Models\EkskulAnggota;
use App\Models\KamarPenghuni;
use App\Models\KebiasaanHarian;
use App\Models\PresensiAsrama;
use App\Models\UksKunjungan;
use App\Models\UksPemeriksaan;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

beforeEach(fn () => hariUji());

it('asrama: penempatan memindahkan santri dari kamar lama dan menolak kamar penuh', function () {
    $unit = unit();
    $kelas = kelasUji($unit);
    [$a, $b, $c] = [santriUji($unit, $kelas), santriUji($unit, $kelas), santriUji($unit, $kelas)];
    $gedung = (int) jalankan(BuatGedungAsrama::class, admin(), ['unit_id' => $unit->id, 'nama' => 'Al-Fatih', 'jk' => 'L'])->data['id'];
    $k1 = (int) jalankan(BuatKamar::class, admin(), ['asrama_gedung_id' => $gedung, 'nama' => 'A1', 'kapasitas' => 2])->data['id'];
    $k2 = (int) jalankan(BuatKamar::class, admin(), ['asrama_gedung_id' => $gedung, 'nama' => 'A2', 'kapasitas' => 4])->data['id'];

    jalankan(TempatkanKamar::class, admin(), ['kamar_id' => $k1, 'santri_ids' => [$a->id, $b->id]]);
    expect(fn () => jalankan(TempatkanKamar::class, admin(), ['kamar_id' => $k1, 'santri_ids' => [$c->id]]))->toThrow(ValidationException::class);

    jalankan(TempatkanKamar::class, admin(), ['kamar_id' => $k2, 'santri_ids' => [$a->id]]);
    expect(KamarPenghuni::query()->where('santri_id', $a->id)->whereNull('selesai')->value('kamar_id'))->toBe($k2)
        ->and(KamarPenghuni::query()->where('santri_id', $a->id)->whereNotNull('selesai')->count())->toBe(1);

    // Presensi subuh: simpan ulang memperbarui baris yang sama.
    $input = ['kamar_id' => $k1, 'tanggal' => '2026-12-14', 'sesi' => 'subuh', 'entri' => [['santri_id' => $b->id, 'status' => 'alpa']]];
    jalankan(CatatPresensiAsrama::class, admin(), $input);
    jalankan(CatatPresensiAsrama::class, admin(), [...$input, 'entri' => [['santri_id' => $b->id, 'status' => 'hadir']]]);
    expect(PresensiAsrama::query()->where('santri_id', $b->id)->sole()->status->value)->toBe('hadir');
});

it('UKS: dijemput wali & dirujuk RS ditandai prioritas; data medis terenkripsi dan tersamar di audit', function () {
    $unit = unit();
    $santri = santriUji($unit, kelasUji($unit));
    $petugas = pengguna('petugas_uks', [$unit]);

    $biasa = jalankan(CatatKunjunganUks::class, $petugas, ['santri_id' => $santri->id, 'keluhan' => 'Sakit kepala ringan', 'kondisi_pulang' => 'kembali_kelas']);
    $jemput = jalankan(CatatKunjunganUks::class, $petugas, ['santri_id' => $santri->id, 'keluhan' => 'Demam tinggi menggigil', 'suhu' => 39.2, 'kondisi_pulang' => 'dijemput_wali']);
    $rawat = jalankan(CatatKunjunganUks::class, $petugas, ['santri_id' => $santri->id, 'keluhan' => 'Luka robek di tangan']);

    expect($biasa->data['prioritas'])->toBeFalse()
        ->and($jemput->data['prioritas'])->toBeTrue()
        ->and(UksKunjungan::query()->findOrFail($rawat->data['id'])->kondisi_pulang)->toBeNull();

    expect(fn () => jalankan(SelesaikanKunjunganUks::class, $petugas, ['id' => $rawat->data['id'], 'kondisi_pulang' => 'dirujuk_rs']))
        ->toThrow(ValidationException::class);
    jalankan(SelesaikanKunjunganUks::class, $petugas, ['id' => $rawat->data['id'], 'kondisi_pulang' => 'dirujuk_rs', 'rujukan_ke' => 'RSUD Kota']);
    expect(UksKunjungan::query()->findOrFail($rawat->data['id'])->prioritas)->toBeTrue();

    expect((string) DB::table('uks_kunjungan')->where('id', $jemput->data['id'])->value('keluhan'))->not->toContain('Demam')
        ->and(json_encode(AuditLog::query()->where('action', 'uks.catat_kunjungan_uks')->get()->map->only(['before', 'after'])->all()))->not->toContain('Demam tinggi');

    $periksa = jalankan(CatatPemeriksaanUks::class, $petugas, ['santri_id' => $santri->id, 'tanggal' => '2026-12-14', 'tinggi_cm' => 150, 'berat_kg' => 45, 'gigi' => 'baik', 'mata' => 'normal']);
    expect(UksPemeriksaan::query()->findOrFail($periksa->subject?->getKey())->imt)->toEqual(20.0);

    // Wali kelas tidak boleh mencatat kunjungan UKS.
    expect(fn () => jalankan(CatatKunjunganUks::class, pengguna('wali_kelas', [$unit]), ['santri_id' => $santri->id, 'keluhan' => 'Pusing']))
        ->toThrow(AuthorizationException::class);
});

it('kesiswaan: jurnal 7 kebiasaan per hari (simpan ulang = perbarui) dan nilai ekskul', function () {
    $unit = unit();
    $kelas = kelasUji($unit);
    [$a, $b] = [santriUji($unit, $kelas), santriUji($unit, $kelas)];
    $semua = array_fill_keys(array_map(fn (Kebiasaan $k): string => $k->value, Kebiasaan::cases()), true);

    jalankan(IsiKebiasaanHarian::class, admin(), ['tanggal' => '2026-12-14', 'sumber' => 'wali_kelas', 'entri' => [
        ['santri_id' => $a->id, ...$semua], ['santri_id' => $b->id, ...$semua, 'tidur_cepat' => false],
    ]]);
    jalankan(IsiKebiasaanHarian::class, admin(), ['tanggal' => '2026-12-14', 'sumber' => 'wali_kelas', 'entri' => [
        ['santri_id' => $b->id, ...$semua],
    ]]);

    expect(KebiasaanHarian::query()->count())->toBe(2)
        ->and((bool) KebiasaanHarian::query()->where('santri_id', $b->id)->value('tidur_cepat'))->toBeTrue();

    $ekskul = (int) jalankan(BuatEkskul::class, admin(), ['unit_id' => $unit->id, 'nama' => 'Pramuka', 'bidang' => 'kepemimpinan'])->data['id'];
    jalankan(AturAnggotaEkskul::class, admin(), ['ekskul_id' => $ekskul, 'santri_ids' => [$a->id, $b->id]]);
    jalankan(NilaiEkskul::class, admin(), ['ekskul_id' => $ekskul, 'semester' => 'ganjil', 'entri' => [['santri_id' => $a->id, 'nilai' => 'A'], ['santri_id' => $b->id, 'nilai' => 'B']]]);

    expect(EkskulAnggota::query()->where('ekskul_id', $ekskul)->orderBy('santri_id')->pluck('nilai_ganjil')->all())->toBe(['A', 'B']);
});
