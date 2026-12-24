<?php

use App\Actions\Surat\AturNomorAwal;
use App\Actions\Surat\SimpanProfilSurat;
use App\Enums\JenisSurat;
use App\Support\Surat\PenomoranSurat;
use App\Support\Surat\ProfilSurat;
use App\Support\Surat\TanggalSurat;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    hariUji('2026-07-06 08:00:00');
    $this->smp = unit('SMP', 'smp');
    $this->smk = unit('SMK', 'smk');
    $this->sekretaris = pengguna('kesekretariatan');
});

it('memberi nomor terpisah per penerbit, jenis, dan tahun', function (): void {
    $nomor = fn (?int $unit, JenisSurat $j, string $t = '2026-07-06'): string => PenomoranSurat::berikut(ProfilSurat::untuk($unit), $j, Carbon::parse($t))['nomor'];
    jalankan(AturNomorAwal::class, $this->sekretaris, ['jenis' => 'sk_pengurus', 'tahun' => 2026, 'terakhir' => 15]);

    expect($nomor(null, JenisSurat::SkPengurus))->toBe('016/SK-01/PPTDA/VII/2026')
        ->and($nomor(null, JenisSurat::Spa))->toBe('001/SPA-01/PPTDA/VII/2026')
        ->and($nomor($this->smp->id, JenisSurat::Tugas))->toBe('001/ST-01/SMP/VII/2026')
        ->and($nomor($this->smk->id, JenisSurat::Tugas))->toBe('001/ST-01/SMK/VII/2026')
        ->and($nomor($this->smp->id, JenisSurat::Tugas))->toBe('002/ST-01/SMP/VII/2026')
        ->and($nomor(null, JenisSurat::SkPengurus, '2027-01-02'))->toBe('001/SK-01/PPTDA/I/2027');
});

it('menolak kode lembaga milik penerbit lain, kode jenis kembar, dan pola tanpa kode lembaga', function (): void {
    $simpan = fn (array $i) => jalankan(SimpanProfilSurat::class, $this->sekretaris, ['unit_id' => $this->smp->id, 'kode_surat_lembaga' => 'SMPDN', 'lembaga' => 'SMP Uji', ...$i]);

    expect($simpan([])->isOk())->toBeTrue()
        ->and(fn () => $simpan(['kode_surat_lembaga' => 'pptda']))->toThrow(ValidationException::class, 'sudah dipakai penerbit lain')
        ->and(fn () => $simpan(['kode_surat_lembaga' => 'SMK']))->toThrow(ValidationException::class, 'sudah dipakai penerbit lain')
        ->and(fn () => $simpan(['kode_jenis' => ['tugas' => 'SK-01']]))->toThrow(ValidationException::class, 'kode yang berbeda')
        ->and(fn () => $simpan(['pola_nomor' => '{urut:3}/{kode_jenis}/{tahun}']))->toThrow(ValidationException::class, '{kode_lembaga}');
});

it('membatasi profil ke unit sendiri', function (): void {
    $admin = pengguna('admin_unit', [$this->smp]);
    $isi = ['kode_surat_lembaga' => 'SMPX', 'lembaga' => 'SMP Uji'];

    expect(jalankan(SimpanProfilSurat::class, $admin, ['unit_id' => $this->smp->id, ...$isi])->isOk())->toBeTrue()
        ->and(fn () => jalankan(SimpanProfilSurat::class, $admin, ['unit_id' => $this->smk->id, ...$isi]))->toThrow(AuthorizationException::class)
        ->and(fn () => jalankan(SimpanProfilSurat::class, $admin, $isi))->toThrow(AuthorizationException::class)
        ->and(fn () => jalankan(AturNomorAwal::class, $admin, ['jenis' => 'tugas', 'tahun' => 2026, 'terakhir' => 3]))->toThrow(AuthorizationException::class);
});

it('menyimpan logo per unit dengan nama sidik isinya dan menolak SVG', function (): void {
    Storage::fake('local');
    $isi = ['kode_surat_lembaga' => 'SMPDN', 'lembaga' => 'SMP Uji', 'unit_id' => $this->smp->id];
    Storage::disk('local')->put('surat-logo/unggah.png', logoUji('A'));
    Storage::disk('local')->put('surat-logo/jahat.png', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
    jalankan(SimpanProfilSurat::class, $this->sekretaris, [...$isi, 'logo_path' => 'surat-logo/unggah.png']);

    expect(ProfilSurat::untuk($this->smp->id)['logo'])->toBe('surat-logo/'.hash('sha256', logoUji('A')).'.png')
        ->and(ProfilSurat::untuk($this->smk->id)['logo'])->toBeNull()
        ->and(fn () => jalankan(SimpanProfilSurat::class, $this->sekretaris, [...$isi, 'logo_path' => 'surat-logo/jahat.png']))->toThrow(ValidationException::class);
});

it('menulis tanggal ganda sesuai dokumen contoh dengan koreksi bawaan satu hari', function (): void {
    expect(TanggalSurat::teks('2026-06-30', null))->toBe('30 Juni 2026 M / 15 Muharram 1448 H')
        ->and(TanggalSurat::teks('2026-07-06', null))->toBe('6 Juli 2026 M / 21 Muharram 1448 H')
        ->and(TanggalSurat::teks('2026-07-20', null))->toBe('20 Juli 2026 M / 5 Safar 1448 H')
        ->and(TanggalSurat::teks('2026-07-06', 0))->toBe('6 Juli 2026 M / 20 Muharram 1448 H');
});

it('tidak mengulang kata yang sama di antara jabatan dan lembaga', function (): void {
    expect(ProfilSurat::sebutan('Pimpinan Pondok', 'Pondok Pesantren Uji'))->toBe('Pimpinan Pondok Pesantren Uji')
        ->and(ProfilSurat::sebutan('Kepala Sekolah', 'SMP Uji'))->toBe('Kepala Sekolah SMP Uji');
});
