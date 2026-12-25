<?php

use App\Filament\Pages\AbsenKelas;
use App\Filament\Pages\Ringkasan;
use App\Filament\Resources\Pembayaran\PembayaranResource;
use App\Filament\Resources\Penjualan\PenjualanResource;
use App\Filament\Resources\Santri\SantriResource;
use App\Filament\Resources\Tagihan\TagihanResource;
use App\Models\Outlet;
use App\Models\Pembayaran;
use App\Models\Penjualan;
use App\Models\Tagihan;
use App\Models\User;
use App\Models\Wali;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;

/*
 * Penjaga jumlah kueri (D-247): halaman sibuk tidak boleh menambah kueri saat datanya bertambah, dan totalnya dibatasi
 * plafon. Cache memakai basis data seperti di server, jadi pembacaan cache per baris ikut terhitung.
 */

/** Kelas dengan jadwal hari ini, jenis tagihan, dan outlet; penutupnya menambah n santri lengkap dengan transaksinya. */
function pondokAnggaran(): array
{
    hariUji(); // Senin
    config(['cache.default' => 'database']);
    coaUji();
    $unit = unit();
    $kelas = kelasUji($unit);
    $slot = slotUji($kelas, mapelKelasUji($kelas)->mapel, '07:00', '07:40', now()->dayOfWeekIso);
    $jenis = jenisTagihanUji($unit);
    $kas = akunUji('1101')->id;
    $outlet = Outlet::query()->create(['kode' => 'UJI', 'nama' => 'Koperasi Uji', 'tipe' => 'barang', 'akun_kas_id' => $kas]);
    $akunWali = pengguna('wali_santri');
    $wali = Wali::query()->create(['user_id' => $akunWali->id, 'nama' => 'Bapak Uji', 'hubungan' => 'ayah']);
    $urut = 0;

    $tambah = function (int $n) use ($unit, $kelas, $jenis, $kas, $outlet, $wali, &$urut): void {
        foreach (range(1, $n) as $_) {
            $urut++;
            $santri = santriUji($unit, $kelas);
            // Anak wali tetap satu; tagihannya yang bertambah.
            $anak = $wali->santri()->first();
            $anak === null && $wali->santri()->attach($santri->id, ['hubungan' => 'ayah']);
            $dasar = ['unit_id' => $unit->id, 'tanggal' => now()->toDateString()];

            foreach ([$santri->id, $anak->id ?? null] as $i => $id) {
                $id === null || Tagihan::query()->forceCreate([...$dasar, 'nomor' => "INV-{$urut}-{$i}", 'santri_id' => $id, 'tagihan_jenis_id' => $jenis->id,
                    'periode' => "uji-{$urut}-{$i}", 'jumlah' => 500000, 'jatuh_tempo' => now()->addDays(5)->toDateString(), 'dana' => 'tanpa_pembatasan', 'status' => 'belum']);
            }

            Pembayaran::query()->forceCreate([...$dasar, 'nomor' => "KWT-{$urut}", 'santri_id' => $santri->id, 'metode' => 'tunai', 'akun_kas_id' => $kas,
                'jumlah' => 100000, 'jumlah_diterima' => 100000, 'status' => 'diterima']);
            Penjualan::query()->forceCreate(['nomor' => "KOP-{$urut}", 'outlet_id' => $outlet->id, 'santri_id' => $santri->id, 'tanggal' => now()->toDateString(),
                'metode' => 'tunai', 'total' => 5000, 'status' => 'selesai']);
        }
    };

    return ['tambah' => $tambah, 'wali' => $akunWali, 'slot' => $slot];
}

function kueriHalaman(User $user, string $url): int
{
    // Seperti proses baru: tanpa memo permintaan sebelumnya.
    app()->forgetScopedInstances();
    Table::configureUsing(fn (Table $t): Table => $t->paginationPageOptions([50])->defaultPaginationPageOption(50));
    test()->actingAs($user);
    DB::flushQueryLog();
    DB::enableQueryLog();
    test()->get($url)->assertOk();
    DB::disableQueryLog();

    return count(DB::getQueryLog());
}

it('jumlah kueri tetap saat data bertambah dan di bawah plafon', function (string $halaman, int $plafon): void {
    $p = pondokAnggaran();
    $user = $halaman === 'portal' || $halaman === 'portal-tagihan' ? $p['wali'] : admin();
    $url = match ($halaman) {
        'dasbor' => Ringkasan::getUrl(panel: 'admin'),
        'santri' => SantriResource::getUrl(panel: 'admin'),
        'tagihan' => TagihanResource::getUrl(panel: 'admin'),
        'pembayaran' => PembayaranResource::getUrl(panel: 'admin'),
        'penjualan' => PenjualanResource::getUrl(panel: 'admin'),
        'absen-kelas' => AbsenKelas::getUrl(['jadwal' => $p['slot']->id, 'tanggal' => now()->toDateString()], panel: 'admin'),
        'portal' => route('portal'),
        'portal-tagihan' => route('portal.tagihan'),
    };

    $p['tambah'](3);
    kueriHalaman($user, $url); // isi cache pengaturan, izin, dan dasbor
    $sedikit = kueriHalaman($user, $url);
    $p['tambah'](9);
    $banyak = kueriHalaman($user, $url);

    expect($banyak)->toBe($sedikit)->toBeLessThanOrEqual($plafon);
})->with([
    // Angka terukur + 2.
    'dasbor' => ['dasbor', 18],
    'daftar santri' => ['santri', 14],
    'daftar tagihan' => ['tagihan', 14],
    'daftar pembayaran' => ['pembayaran', 12],
    'daftar penjualan' => ['penjualan', 12],
    'absen satu kelas' => ['absen-kelas', 24],
    'beranda portal wali' => ['portal', 19],
    'tagihan portal wali' => ['portal-tagihan', 21],
]);
