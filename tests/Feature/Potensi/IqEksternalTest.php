<?php

use App\Actions\Potensi\Iq\BukaIqEksternal;
use App\Actions\Potensi\Iq\ImporIqEksternal;
use App\Actions\Potensi\Iq\VerifikasiIqEksternal;
use App\Agent\Actor;
use App\Filament\Pages\Pembinaan\IqEksternal;
use App\Models\AuditLog;
use App\Models\PotensiIqEksternal;
use App\Support\Impor\BerkasIq;
use App\Support\Potensi\AksesPotensi;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('local');
    $this->unit = unit();
    $this->kelas = kelasUji($this->unit);
    $this->santri = santriAkun($this->unit, $this->kelas, ['nis' => '2026777']);
    $this->bk = pengguna('konselor', [$this->unit]);
    $this->konselor = Actor::fromUser($this->bk);
});

function rahasiaIq(string $isi): void
{
    foreach (['137', 'Klasifikasi Rahasia Uji', 'Aspek Rahasia Uji', 'Rekomendasi Rahasia Uji'] as $r) {
        expect($isi)->not->toContain($r);
    }
}

it('menolak input IQ tanpa persetujuan, mengenkripsi angka dan PDF, dan tidak menulisnya ke audit', function () {
    expect(fn () => iqUji($this->santri, $this->konselor))->toThrow(ValidationException::class, 'persetujuan');
    setujuiUji($this->santri, ['EQ']);
    expect(fn () => iqUji($this->santri, $this->konselor))->toThrow(ValidationException::class, 'persetujuan');

    setujuiUji($this->santri, ['IQ']);
    $id = iqUji($this->santri, $this->konselor);
    $mentah = DB::table('potensi_iq_eksternal')->find($id);
    rahasiaIq(implode('|', [$mentah->skor_iq_enc, $mentah->klasifikasi, $mentah->aspek, $mentah->rekomendasi_psikolog]));
    expect(Crypt::decryptString($mentah->skor_iq_enc))->toBe('137');

    // Arsip terenkripsi; unggahan polos dibuang.
    expect(Storage::disk('local')->files('potensi/iq'))->toBe([$mentah->lampiran_path])->and(Storage::disk('local')->get($mentah->lampiran_path))->not->toContain('laporan-asli-psikolog');
    rahasiaIq((string) json_encode(PotensiIqEksternal::query()->withoutGlobalScopes()->find($id)));
    rahasiaIq(DB::table('audit_logs')->get(['action', 'before', 'after', 'meta'])->toJson());
});

it('membuka angka dan PDF hanya untuk BK, psikolog, dan pimpinan, dan mencatat setiap pembukaan', function () {
    setujuiUji($this->santri);
    $id = iqUji($this->santri, $this->konselor);
    $baca = fn (): int => AuditLog::query()->where('action', 'potensi.iq.view')->count();
    $sebelum = $baca();

    foreach (['konselor', 'psikolog', 'mudir'] as $peran) {
        $u = pengguna($peran, [$this->unit]);
        expect(jalankan(BukaIqEksternal::class, Actor::fromUser($u), ['iq_id' => $id])->data['skor'])->toBe(137);
        $r = $this->actingAs($u)->get(route('filament.admin.potensi.iq', $id))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        expect($r->headers->get('Cache-Control'))->toContain('no-store')->toContain('private')->and($r->getContent())->toContain('laporan-asli-psikolog');
    }

    expect($baca())->toBe($sebelum + 6);
    $wali = ustadzUji($this->unit);
    $wali->user->assignRole('wali_kelas');
    $this->kelas->update(['wali_kelas_id' => $wali->id]);
    $musyrif = pengguna('musyrif', [$this->unit]);

    foreach ([admin(), pengguna('admin_unit', [$this->unit]), $wali->user, $musyrif, pengguna('konselor', [unit('SMA', 'sma')])] as $u) {
        expect(fn () => jalankan(BukaIqEksternal::class, Actor::fromUser($u), ['iq_id' => $id]))->toThrow(AuthorizationException::class);
        $this->actingAs($u)->get(route('filament.admin.potensi.iq', $id))->assertForbidden();
    }

    foreach ([$this->santri->user, waliUji($this->santri)] as $u) {
        $a = $u instanceof Actor ? $u : Actor::fromUser($u);
        expect(fn () => jalankan(BukaIqEksternal::class, $a, ['iq_id' => $id]))->toThrow(AuthorizationException::class)->and(AksesPotensi::bolehIq($a))->toBeFalse();
    }

    expect($baca())->toBe($sebelum + 6);
    rahasiaIq(DB::table('audit_logs')->get(['action', 'before', 'after', 'meta'])->toJson());
});

it('tidak memuat angka IQ di halaman daftar maupun snapshot Livewire, dan menutup halamannya bagi peran lain', function () {
    setujuiUji($this->santri);
    $id = iqUji($this->santri, $this->konselor, ringkasan: null);
    $html = $this->actingAs($this->bk)->get(IqEksternal::getUrl())->assertOk()->assertSee($this->santri->nama)->assertSee('Menunggu BK')->getContent();
    foreach (['Klasifikasi Rahasia Uji', 'Aspek Rahasia Uji', 'Rekomendasi Rahasia Uji'] as $r) {
        expect($html)->not->toContain($r);
    }

    $uji = Livewire::test(IqEksternal::class)->mountAction('lihat', ['iq' => $id])->assertMountedActionModalSee('Klasifikasi Rahasia Uji');
    rahasiaIq((string) json_encode($uji->snapshot['data']));
    expect(AuditLog::query()->where('action', 'potensi.iq.view')->count())->toBeGreaterThan(0);

    foreach (['admin_unit', 'wali_kelas', 'musyrif'] as $peran) {
        $this->actingAs(pengguna($peran, [$this->unit]))->get(IqEksternal::getUrl())->assertForbidden();
    }
});

it('memvalidasi ringkasan wali kelas: menolak angka IQ, menerima bilangan biasa', function (string $teks, bool $lolos) {
    expect(VerifikasiIqEksternal::memuatAngkaIq($teks))->toBe(! $lolos);
})->with([
    ['Cocok mengikuti program 6 tahun.', true],
    ['Dudukkan di 2 baris depan dan beri 15 menit istirahat.', true],
    ['Lahir 2012, sudah hafal 3 juz.', true],
    ['Skornya 118, jadi beri tantangan.', false],
    ['Hasil tesnya 98.', false],
    ['IQ: 7 poin di atas teman.', false],
    ['Nilai 9 pada aspek logika.', false],
    ['Kapasitas 40.', false],
]);

it('hanya konselor yang memverifikasi, dan ringkasan berangka ditolak', function () {
    setujuiUji($this->santri);
    $id = iqUji($this->santri, $this->konselor, ringkasan: null);
    $isi = ['iq_id' => $id, 'ringkasan_untuk_wali_kelas' => 'Ananda cepat memahami pola.'];
    expect(fn () => jalankan(VerifikasiIqEksternal::class, Actor::fromUser(pengguna('psikolog', [$this->unit])), $isi))->toThrow(AuthorizationException::class)
        ->and(fn () => jalankan(VerifikasiIqEksternal::class, $this->konselor, [...$isi, 'ringkasan_untuk_wali_kelas' => 'IQ Ananda 137 poin.']))->toThrow(ValidationException::class);
    jalankan(VerifikasiIqEksternal::class, $this->konselor, $isi);
    expect(PotensiIqEksternal::query()->withoutGlobalScopes()->find($id)->diverifikasi_oleh)->toBe($this->bk->id);
});

it('mengimpor CSV biro, melaporkan baris bermasalah, dan tidak menyimpan apa pun saat periksa', function () {
    setujuiUji($this->santri, ['IQ']);
    $tanpaIzin = santriUji($this->unit, $this->kelas, ['nis' => '2026778']);
    $csv = (string) tempnam(sys_get_temp_dir(), 'iq');
    file_put_contents($csv, "NIS,TANGGAL_TES,ALAT_TES,SKOR,KLASIFIKASI,PSIKOLOG,BERKAS\n2026777,2026-08-01,CFIT 3A,137,Uji,Psikolog Uji,Ahmad.pdf\n{$tanpaIzin->nis},2026-08-01,CFIT 3A,110,Uji,Psikolog Uji,b.pdf\n9999,2026-08-01,CFIT 3A,110,Uji,Psikolog Uji,b.pdf\n2026777,2026-08-02,CFIT 3A,300,Uji,Psikolog Uji,ahmad.pdf\n");
    $baris = BerkasIq::baca($csv, 'biro.csv');
    unlink($csv);
    $unggah = function (): array {
        foreach (['a', 'b'] as $n) {
            Storage::disk('local')->put("potensi/iq-unggahan/{$n}.pdf", "%PDF-1.4\n%uji\n%%EOF");
        }

        return ['ahmad.pdf' => 'potensi/iq-unggahan/a.pdf', 'b.pdf' => 'potensi/iq-unggahan/b.pdf'];
    };
    $input = ['unit_id' => $this->unit->id, 'baris_iq' => $baris, 'lampiran' => $unggah()];

    jalankan(ImporIqEksternal::class, $this->konselor, $input, true);
    expect(PotensiIqEksternal::query()->withoutGlobalScopes()->count())->toBe(0)->and(Storage::disk('local')->files('potensi/iq'))->toBe([]);

    $r = jalankan(ImporIqEksternal::class, $this->konselor, $input)->data;
    expect($r['disimpan'])->toBe(1)->and(array_column($r['laporan'], 'status'))->toBe(['valid', 'galat', 'galat', 'galat'])
        ->and($r['laporan'][1]['pesan'])->toContain('persetujuan')->and($r['laporan'][3]['pesan'])->not->toContain('300');
    rahasiaIq(DB::table('audit_logs')->get(['before', 'after', 'meta'])->toJson());
    expect(fn () => BerkasIq::baca(__FILE__, 'x.pdf'))->toThrow(ValidationException::class);
});
