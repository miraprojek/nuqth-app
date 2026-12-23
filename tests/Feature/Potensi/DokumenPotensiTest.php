<?php

use App\Actions\Potensi\Cetak\CetakPotensiKelas;
use App\Actions\Potensi\Grouping\SimpanGroupingPotensi;
use App\Enums\StatusCetak;
use App\Jobs\CetakPotensiKelasJob;
use App\Models\PotensiCetak;
use App\Models\PotensiGrouping;
use App\Models\PotensiHasil;
use App\Support\Dokumen\DokumenPotensi;
use App\Support\Potensi\EksporPotensi;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    $this->unit = unit();
    $this->kelas = kelasUji($this->unit);
    $this->sesi = sesiKmUji($this->unit, [$this->kelas]);
    $this->bk = pengguna('konselor', [$this->unit]);
});

/** @return list<PotensiHasil> */
function isiKelas(int $n): array
{
    $t = test();

    return array_map(function (int $i) use ($t): PotensiHasil {
        $s = santriUji($t->unit, $t->kelas, ['nama' => sprintf('Muhammad Zaid Al Farisi Nomor %02d', $i), 'nis' => (string) (3000 + $i), 'jk' => $i % 2 ? 'L' : 'P']);

        return isiKmUji($t->sesi, $s, ['B' => $i % 11, 'L' => 10 - $i % 5, 'G' => 3, 'K' => 8, 'M' => $i % 4, 'R' => 9, 'I' => 7, 'N' => 5]);
    }, range(1, $n));
}

it('merender laporan individu paling banyak 3 halaman, juga saat ada pembanding', function () {
    $h = isiKelas(6)[5];
    isiKmUji(sesiKmUji($this->unit, [$this->kelas], instrumen: 'KM_ORTU'), $h->santri, ['L' => 9, 'R' => 8]);
    $pdf = app(DokumenPotensi::class)->individu($h);

    expect(halamanPdf($pdf))->toBeGreaterThanOrEqual(2)->toBeLessThanOrEqual(3);
});

it('merender rekap, konsep, angket, dan kartu, dengan 403 di luar kelasnya', function () {
    isiKelas(3);
    $wali = ustadzUji($this->unit);
    $wali->user->assignRole('wali_kelas');
    $this->kelas->update(['wali_kelas_id' => $wali->id]);
    $lain = ustadzUji($this->unit);
    $lain->user->assignRole('wali_kelas');

    foreach (['rekap' => 1, 'konsep' => 4, 'angket' => 2, 'kartu' => 1] as $jenis => $maks) {
        $r = $this->actingAs($wali->user)->get(route('filament.admin.potensi.kelas', [$this->sesi->id, $this->kelas->id, $jenis]))->assertOk();
        expect(halamanPdf($r->getContent()))->toBeGreaterThanOrEqual(1)->toBeLessThanOrEqual($maks + 1, $jenis);
        $this->actingAs($lain->user)->get(route('filament.admin.potensi.kelas', [$this->sesi->id, $this->kelas->id, $jenis]))->assertForbidden();
    }

    $h = PotensiHasil::query()->withoutGlobalScopes()->first();
    $this->actingAs($wali->user)->get(route('filament.admin.potensi.individu', $h->id))->assertOk();
    $this->actingAs($lain->user)->get(route('filament.admin.potensi.individu', $h->id))->assertForbidden();
});

it('tidak mencetak dimensi butir di angket kertas', function () {
    $html = view('dokumen.potensi.angket', ['sesi' => $this->sesi, 'instrumen' => $this->sesi->instrumen, 'kop' => ['unit' => 'U', 'yayasan' => 'Y', 'npsn' => null, 'alamat' => '', 'kontak' => ''],
        'butir' => $this->sesi->instrumen->butirPakai()->map(fn ($b): array => ['teks' => $b->teks, 'opsi' => []])->all(), 'pilihan' => ['Ya', 'Tidak'], 'pondok' => [], 'fontArab' => ['regular' => '', 'bold' => '']])->render();

    expect($html)->toContain('Terkadang tanpa sadar')->not->toContain('KM-0')->not->toContain('Naturalis')->not->toContain('Interpersonal');
});

it('mengantre cetak massal di atas 10 santri', function () {
    Queue::fake();
    isiKelas(11);
    $id = jalankan(CetakPotensiKelas::class, $this->bk, ['sesi_id' => $this->sesi->id, 'kelas_id' => $this->kelas->id])->data['potensi_cetak_id'];
    Queue::assertPushed(CetakPotensiKelasJob::class);
    expect(PotensiCetak::query()->withoutGlobalScopes()->find($id)->status)->toBe(StatusCetak::Antre);
    $this->actingAs($this->bk)->get(route('filament.admin.potensi.massal', $id))->assertNotFound();
});

it('langsung membuat laporan sekelas bila sedikit', function () {
    isiKelas(3);
    $id = jalankan(CetakPotensiKelas::class, $this->bk, ['sesi_id' => $this->sesi->id, 'kelas_id' => $this->kelas->id])->data['potensi_cetak_id'];
    $c = PotensiCetak::query()->withoutGlobalScopes()->find($id);

    expect($c->galat)->toBeNull()->and($c->status)->toBe(StatusCetak::Selesai)->and($c->jumlah)->toBe(3);
    $r = $this->actingAs($this->bk)->get(route('filament.admin.potensi.massal', $id))->assertOk();
    expect(halamanPdf($r->getContent()))->toBeLessThanOrEqual(9);
});

it('mengekspor rekap dan kelompok lewat SelAman, dan ringkasan WhatsApp tanpa NIS atau skor', function () {
    $s = isiKelas(4)[0]->santri;
    $s->update(['nama' => '=HYPERLINK("http://jahat")']);
    $csv = file_get_contents(EksporPotensi::rekap($this->sesi, [$this->kelas->id], 'csv'));
    expect($csv)->toContain("'=HYPERLINK")->not->toContain(',"=HYPERLINK');

    $id = jalankan(SimpanGroupingPotensi::class, $this->bk, ['sesi_id' => $this->sesi->id, 'kelas_id' => $this->kelas->id, 'nama' => 'Kelompok IPA', 'metode' => 'HETEROGEN', 'jumlah' => 2, 'seed' => 7])->data['grouping_id'];
    $g = PotensiGrouping::query()->withoutGlobalScopes()->findOrFail($id);
    expect(EksporPotensi::whatsapp($g))->toContain('*Kelompok IPA*')->not->toContain('3001')->not->toContain('%');
    $this->actingAs($this->bk)->get(route('filament.admin.potensi.grouping', [$id, 'xlsx']))->assertOk();
    $this->actingAs(pengguna('konselor', [unit('SMA', 'sma')]))->get(route('filament.admin.potensi.grouping', [$id, 'csv']))->assertForbidden();
});
