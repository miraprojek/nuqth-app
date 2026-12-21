<?php

use App\Actions\Akademik\Ujian\BuatSoal;
use App\Actions\Akademik\Ujian\BuatUjian;
use App\Actions\Akademik\Ujian\TerbitkanUjian;
use App\Livewire\Cbt\Kerjakan;
use App\Livewire\Cbt\Masuk;
use App\Models\Jawaban;
use App\Models\Soal;
use App\Models\Ujian;
use App\Models\UjianPeserta;
use Livewire\Livewire;

/** Regresi: id kolom kanan soal menjodohkan dulu sama dengan id opsi yang benar, jadi kunci terbaca di browser. */
it('soal menjodohkan mengirim kode acak, bukan id kunci, dan jawaban tetap dinilai benar', function () {
    hariUji();
    $k = kelasNilai(1);
    $u = $k['ustadz']->user;
    $soal = Soal::query()->findOrFail(jalankan(BuatSoal::class, $u, ['mapel_id' => $k['mk']->mapel_id, 'jenis' => 'menjodohkan', 'pertanyaan' => 'Jodohkan.',
        'opsi' => array_map(fn (int $i): array => ['teks' => "Kiri {$i}", 'pasangan' => "Kanan {$i}"], range(1, 6))])->data['id']);
    $id = jalankan(BuatUjian::class, $u, ['mapel_id' => $k['mk']->mapel_id, 'judul' => 'Kuis jodoh', 'jenis' => 'kuis', 'mode' => 'cbt', 'durasi_menit' => 30,
        'kelas_ids' => [$k['kelas']->id], 'soal' => [['soal_id' => $soal->id, 'bobot' => 6]]])->data['id'];
    jalankan(TerbitkanUjian::class, $u, ['ujian_id' => $id]);
    $p = UjianPeserta::query()->with('santri')->firstOrFail();

    Livewire::test(Masuk::class)->set('nis', $p->santri->nis)->set('kode_akses', $p->kode_akses)
        ->set('token', Ujian::query()->findOrFail($id)->token)->call('masuk')->assertRedirect(route('cbt.ujian'));

    $layar = Livewire::test(Kerjakan::class)->instance();
    $tampil = $layar->soal()[0];
    $idAsli = $soal->opsi->pluck('id')->all();

    expect(array_column($tampil['pasangan'], 'id'))->toBe(range(1, 6))
        ->and(array_column($tampil['opsi'], 'id'))->toEqualCanonicalizing($idAsli);

    // Santri memilih berdasarkan teks: "Kiri n" → "Kanan n".
    $jawab = [];
    foreach ($soal->opsi as $o) {
        $jawab[$o->id] = collect($tampil['pasangan'])->firstWhere('html', (string) $o->pasangan)['id'];
    }
    expect($layar->simpan($soal->id, $jawab)['ok'])->toBeTrue();

    $tersimpan = Jawaban::query()->sole()->jawaban;
    expect($tersimpan)->toEqual(array_combine($idAsli, $idAsli));

    // Muat ulang: jawaban awal kembali sebagai kode, bukan id kunci.
    expect(Livewire::test(Kerjakan::class)->get('jawabanAwal')[(string) $soal->id])->toEqual($jawab);
});
