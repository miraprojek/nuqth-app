<?php

use App\Actions\Sistem\KirimContohNotifikasi;
use App\Actions\Sistem\SimpanPerangkatWa;
use App\Actions\Sistem\UbahPengaturan;
use App\Enums\KanalNotifikasi;
use App\Enums\StatusOutbox;
use App\Models\NotifikasiJenis;
use App\Models\NotifikasiOutbox;
use App\Support\Notifikasi\JenisBawaan;
use App\Support\Notifikasi\Notifikasi;
use App\Support\Notifikasi\Penerima;
use App\Support\Notifikasi\PengirimOutbox;
use Database\Seeders\NotifikasiBawaanSeeder;
use Illuminate\Database\Eloquent\Builder;

beforeEach(function () {
    $this->seed(NotifikasiBawaanSeeder::class);
    $this->admin = admin();
    jalankan(SimpanPerangkatWa::class, $this->admin, ['nama' => 'WA Broadcast', 'peran' => 'broadcast', 'driver' => 'log', 'urutan' => 1, 'batas_per_menit' => 600, 'aktif' => true]);
    jalankan(SimpanPerangkatWa::class, $this->admin, ['nama' => 'WA OTP', 'peran' => 'otp', 'driver' => 'log', 'urutan' => 1, 'batas_per_menit' => 600, 'aktif' => true]);
});

/** @return Builder<NotifikasiOutbox> */
function outboxWa(): Builder
{
    return NotifikasiOutbox::query()->where('kanal', KanalNotifikasi::WhatsApp->value);
}

it('ProductionSeeder memasang 18 jenis notifikasi bawaan secara idempoten', function () {
    expect(JenisBawaan::kode())->toHaveCount(18);

    $this->seed(NotifikasiBawaanSeeder::class);

    expect(NotifikasiJenis::query()->count())->toBe(18)
        ->and(NotifikasiJenis::query()->where('kode', 'uks_kunjungan')->value('templat'))->toContain('{nama_santri}');
});

it('mengirim contoh ke-18 jenis lewat Mode Uji ke nomor uji, dibatasi 3 contoh per jenis per hari', function () {
    hariUji('2026-12-14 09:00:00');
    jalankan(UbahPengaturan::class, $this->admin, ['values' => ['notifikasi' => ['wa_mode_uji' => true, 'wa_nomor_uji' => '6281200000001', 'wa_contoh_per_hari' => 3]]]);

    foreach (JenisBawaan::kode() as $kode) {
        $r = jalankan(KirimContohNotifikasi::class, $this->admin, ['kode' => $kode, 'nomor' => '6285700000099']);
        expect($r->data['antre'])->toBeGreaterThan(0, $kode);
    }

    // Semua 18 jenis terkirim ke nomor uji (bukan nomor asli), ditandai [UJI], nomor asli dimasking.
    expect(outboxWa()->where('status', StatusOutbox::Terkirim->value)->distinct()->count('jenis'))->toBe(18)
        ->and(outboxWa()->where('mode_uji', true)->count())->toBe(18)
        ->and(outboxWa()->where('tujuan', '!=', '6281200000001')->count())->toBe(0)
        ->and(outboxWa()->where('isi', 'not like', '[UJI]%')->count())->toBe(0)
        ->and(outboxWa()->value('tujuan_asli'))->not->toContain('6285700000099');

    // Contoh ke-2 & ke-3 hari ini masih boleh, ke-4 dilewati.
    foreach (range(2, 4) as $ke) {
        jalankan(KirimContohNotifikasi::class, $this->admin, ['kode' => 'pengumuman', 'nomor' => '6285700000099']);
    }
    $pengumuman = outboxWa()->where('jenis', 'pengumuman')->orderBy('id')->get();
    expect($pengumuman->pluck('status')->map->value->all())->toBe(['terkirim', 'terkirim', 'terkirim', 'dilewati'])
        ->and($pengumuman->last()->error)->toContain('Batas 3 contoh');

    // Hari berikutnya kuota kembali.
    hariUji('2026-12-15 09:00:00');
    jalankan(KirimContohNotifikasi::class, $this->admin, ['kode' => 'pengumuman', 'nomor' => '6285700000099']);
    expect(outboxWa()->where('jenis', 'pengumuman')->latest('id')->value('status'))->toBe(StatusOutbox::Terkirim);
});

it('menahan WA biasa selama jam tenang 21.00–05.00, tetapi prioritas tinggi UKS tetap dikirim', function () {
    hariUji('2026-12-14 22:30:00');
    $wali = Penerima::nomor('6281300000002', 'Bapak Ahmad');
    $notif = app(Notifikasi::class);

    $notif->kirim('pengumuman', [$wali], ['judul' => 'Libur', 'isi' => 'Libur besok.']);
    $notif->kirim('uks_kunjungan', [$wali], ['nama_santri' => 'Fatih', 'kondisi' => 'dirujuk ke rumah sakit', 'waktu' => '14/12/2026 22.30', 'keterangan' => 'Mohon segera menghubungi petugas UKS.'],
        ['prioritas' => 'tinggi']);

    $biasa = outboxWa()->where('jenis', 'pengumuman')->firstOrFail();
    $uks = outboxWa()->where('jenis', 'uks_kunjungan')->firstOrFail();

    expect($biasa->status)->toBe(StatusOutbox::Menunggu)
        ->and($biasa->ditunda_jam_tenang)->toBeTrue()
        ->and($biasa->jadwal_kirim->format('Y-m-d H:i'))->toBe('2026-12-15 05:00')
        ->and($uks->status)->toBe(StatusOutbox::Terkirim)
        ->and($uks->ditunda_jam_tenang)->toBeFalse();

    // Masih jam tenang pukul 04.59 → belum dikirim; pukul 05.00 → terkirim.
    hariUji('2026-12-15 04:59:00');
    app(PengirimOutbox::class)->proses();
    expect($biasa->fresh()->status)->toBe(StatusOutbox::Menunggu);

    hariUji('2026-12-15 05:00:00');
    app(PengirimOutbox::class)->proses();
    expect($biasa->fresh()->status)->toBe(StatusOutbox::Terkirim);
});

it('tidak mengirim dua kali untuk kunci peristiwa yang sama', function () {
    hariUji('2026-12-14 09:00:00');
    $wali = Penerima::nomor('6281300000002', 'Bapak Ahmad');

    foreach ([1, 2] as $_) {
        app(Notifikasi::class)->kirim('pembayaran_diterima', [$wali], ['nama_santri' => 'Fatih', 'jumlah' => 'Rp 100.000', 'tanggal' => '14/12/2026', 'nomor' => 'KW-1'], ['kunci' => 'bayar:1']);
    }

    expect(outboxWa()->where('jenis', 'pembayaran_diterima')->count())->toBe(1);
});
