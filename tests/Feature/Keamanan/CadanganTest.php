<?php

use App\Support\Cadangan\AlatMysql;
use App\Support\Cadangan\ArsipCadangan;
use App\Support\Cadangan\CadanganGagal;
use App\Support\Cadangan\SandiBerkas;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;

/*
 * Bolak-balik backup memakai basis data sumber kecil yang dibuat dan dihapus sendiri oleh tes ini,
 * terpisah dari basis data tes, supaya cepat dan tidak menyentuh data lain.
 */
const TEKS_ARAB = 'بِسْمِ ٱللَّٰهِ ٱلرَّحْمَٰنِ ٱلرَّحِيمِ — إِعْدَادُ ٱلتَّدْرِيسِ 🌙';

beforeEach(function () {
    $versi = new Process([AlatMysql::biner('mysqldump'), '--version']);
    if ($versi->run() !== 0) {
        $this->markTestSkipped('mysqldump tidak ditemukan. Isi CADANGAN_FOLDER_BINER.');
    }

    $this->bawaan = config('database.default');
    $this->akhiran = getmypid();
    $this->sumber = "nuqth_uji_cadangan_{$this->akhiran}";
    $this->basisPulih = "nuqth_uji_pulih_{$this->akhiran}";
    $this->akar = storage_path("framework/testing/cadangan uji-{$this->akhiran}"); // berspasi dengan sengaja
    File::deleteDirectory($this->akar);

    $asal = config("database.connections.{$this->bawaan}");
    config(['database.connections.uji_admin' => [...$asal, 'database' => 'information_schema'], 'database.connections.uji_sumber' => [...$asal, 'database' => $this->sumber]]);
    DB::connection('uji_admin')->statement("DROP DATABASE IF EXISTS `{$this->basisPulih}`");
    DB::connection('uji_admin')->statement("DROP DATABASE IF EXISTS `{$this->sumber}`");
    DB::connection('uji_admin')->statement("CREATE DATABASE `{$this->sumber}` CHARACTER SET utf8mb4");
    $db = DB::connection('uji_sumber');
    $db->statement('CREATE TABLE audit_logs LIKE `'.$asal['database'].'`.audit_logs');
    $db->statement('CREATE TABLE teks (id INT PRIMARY KEY AUTO_INCREMENT, isi TEXT, biner VARBINARY(32))');
    $db->statement('CREATE TABLE kosong (id INT PRIMARY KEY)');
    $db->table('teks')->insert([['isi' => TEKS_ARAB, 'biner' => "\x00\xFF\x1A'\\"], ['isi' => encrypt('3201234567890001', false), 'biner' => null]]);
    config(['database.default' => 'uji_sumber']);

    foreach ([
        'privat/foto/santri.jpg' => random_bytes(3000), 'privat/surat/نص.pdf' => '%PDF', 'privat/surat/tmp/tetap-ikut.txt' => 'bersarang', 'publik/berita/a.webp' => 'gambar',
        'privat/.gitignore' => '*', 'privat/tmp/buang.txt' => 'x', 'privat/livewire-tmp/buang.txt' => 'x', 'privat/cadangan-dev/buang.sql' => 'x', 'privat/cadangan/dump-lama.sql' => 'x',
    ] as $nama => $isi) {
        File::ensureDirectoryExists(dirname("{$this->akar}/{$nama}"));
        File::put("{$this->akar}/{$nama}", $isi);
    }

    config(['nuqth_cadangan.folder' => "{$this->akar}/privat/arsip", 'nuqth_cadangan.folder_luar' => null, 'nuqth_cadangan.retensi' => ['harian' => 2, 'mingguan' => 1],
        'nuqth_cadangan.sumber' => ['privat' => "{$this->akar}/privat", 'publik' => "{$this->akar}/publik"]]);
});

afterEach(function () {
    if (! isset($this->sumber)) {
        return;
    }

    config(['database.default' => $this->bawaan]);
    DB::connection('uji_admin')->statement("DROP DATABASE IF EXISTS `{$this->basisPulih}`");
    DB::connection('uji_admin')->statement("DROP DATABASE IF EXISTS `{$this->sumber}`");
    DB::purge('uji_admin');
    DB::purge('uji_sumber');
    File::deleteDirectory($this->akar);
});

function buatArsip(string $jenis = 'harian'): string
{
    test()->travel(1)->minutes();

    return app(ArsipCadangan::class)->buat($jenis)['jalur'];
}

function pulihkanUji(string $arsip, ?string $folder = null): array
{
    return app(ArsipCadangan::class)->pulihkan($arsip, test()->basisPulih, $folder ?? test()->akar.'/pulih');
}

/** Tidak ada satu pun yang tertulis ke target. */
function targetBersih(): bool
{
    $tabel = DB::connection('uji_admin')->selectOne('SELECT COUNT(*) AS n FROM information_schema.tables WHERE table_schema = ?', [test()->basisPulih])->n;

    return (int) $tabel === 0 && ! File::exists(test()->akar.'/pulih');
}

it('mencadangkan dan memulihkan basis data serta berkas tanpa beda satu bita', function () {
    $this->artisan('cadangan:buat')->expectsOutputToContain('Backup harian selesai')->assertExitCode(0);
    $arsip = File::glob("{$this->akar}/privat/arsip/nuqth-harian-*.nqc")[0];

    // Tidak ada sisa zip polos, berkas opsi, atau teks terbaca di arsip.
    expect(collect(File::allFiles("{$this->akar}/privat/arsip", true))->map->getFilename()->sort()->values()->all())->toBe([basename($arsip), basename($arsip).'.sha256'])
        ->and(File::directories("{$this->akar}/privat/arsip"))->toBe([])
        ->and(File::get($arsip))->not->toContain('CREATE TABLE')->not->toContain('santri.jpg');
    expect(DB::table('audit_logs')->where('action', 'sistem.cadangan')->count())->toBe(1);

    $this->artisan('cadangan:pulihkan', ['arsip' => $arsip, '--basis-data' => $this->basisPulih, '--folder' => "{$this->akar}/pulih"])
        ->expectsOutputToContain('Jumlah baris dan SHA-256 cocok')->assertExitCode(0);

    config(['database.connections.uji_target' => [...config('database.connections.uji_sumber'), 'database' => $this->basisPulih]]);
    $baris = DB::connection('uji_target')->table('teks')->orderBy('id')->get();
    DB::purge('uji_target');
    expect($baris[0]->isi)->toBe(TEKS_ARAB)->and($baris[0]->biner)->toBe("\x00\xFF\x1A'\\")->and(decrypt($baris[1]->isi, false))->toBe('3201234567890001');

    $pulih = collect(File::allFiles("{$this->akar}/pulih", true))->mapWithKeys(fn ($f) => [str_replace('\\', '/', $f->getRelativePathname()) => hash_file('sha256', $f->getPathname())])->sortKeys()->all();
    expect(array_keys($pulih))->toEqualCanonicalizing(['privat/foto/santri.jpg', 'privat/surat/نص.pdf', 'privat/surat/tmp/tetap-ikut.txt', 'publik/berita/a.webp']);
    foreach ($pulih as $nama => $hash) {
        expect($hash)->toBe(hash_file('sha256', "{$this->akar}/{$nama}"));
    }
});

it('tidak memasukkan arsip sebelumnya ke arsip berikutnya', function () {
    $pertama = buatArsip();
    pulihkanUji(buatArsip());

    expect(File::exists($pertama))->toBeTrue()->and(File::isDirectory("{$this->akar}/pulih/privat/arsip"))->toBeFalse()->and(File::isDirectory("{$this->akar}/pulih/privat/cadangan"))->toBeFalse();
});

it('menolak arsip yang diubah, terpotong, ditambah, atau berkunci lain sebelum menulis apa pun', function (Closure $rusak, bool $denganChecksum, string $pesan) {
    $arsip = buatArsip();
    $rusak($arsip);
    if (! $denganChecksum) {
        File::delete($arsip.'.sha256'); // penyerang yang mengganti arsip juga bisa mengganti checksum-nya
    }

    expect(fn () => pulihkanUji($arsip))->toThrow(CadanganGagal::class, $pesan)->and(targetBersih())->toBeTrue();
})->with([
    'satu bit, checksum ada' => [function (string $f) {
        $isi = File::get($f);
        $isi[intdiv(strlen($isi), 2)] = chr(ord($isi[intdiv(strlen($isi), 2)]) ^ 1);
        File::put($f, $isi);
    }, true, 'SHA-256 arsip tidak cocok'],
    'satu bit, tanpa checksum' => [function (string $f) {
        $isi = File::get($f);
        $isi[intdiv(strlen($isi), 2)] = chr(ord($isi[intdiv(strlen($isi), 2)]) ^ 1);
        File::put($f, $isi);
    }, false, 'arsip rusak'],
    'terpotong' => [fn (string $f) => File::put($f, substr(File::get($f), 0, -50)), false, 'arsip rusak'],
    'ditambah' => [fn (string $f) => File::append($f, 'ekor'), false, 'arsip rusak'],
    'bukan arsip' => [fn (string $f) => File::put($f, 'PK bukan arsip'), false, 'bukan arsip backup'],
    'kunci lain' => [fn (string $f) => config(['app.key' => 'base64:'.base64_encode(Encrypter::generateKey('AES-256-CBC'))]), true, 'APP_KEY berbeda'],
]);

it('mendeteksi potongan yang hilang atau bertambah pada berkas besar', function () {
    $asal = "{$this->akar}/besar.bin";
    File::put($asal, random_bytes(1 << 20).random_bytes(1 << 20).'sisa');
    SandiBerkas::tutup($asal, "{$asal}.nqc");
    SandiBerkas::bukaSegel("{$asal}.nqc", "{$asal}.buka");
    expect(hash_file('sha256', "{$asal}.buka"))->toBe(hash_file('sha256', $asal));

    $isi = File::get("{$asal}.nqc");
    $kepala = 9 + 24;
    $satu = (1 << 20) + 17;
    foreach (['tanpa potongan akhir' => substr($isi, 0, $kepala + 2 * $satu), 'tertukar' => substr($isi, 0, $kepala).substr($isi, $kepala + $satu, $satu).substr($isi, $kepala, $satu).substr($isi, $kepala + 2 * $satu)] as $nama => $rusak) {
        File::put("{$asal}.rusak", $rusak);
        File::delete("{$asal}.hasil");
        expect(fn () => SandiBerkas::bukaSegel("{$asal}.rusak", "{$asal}.hasil"))->toThrow(CadanganGagal::class);
    }
});

it('membuka arsip lama lewat APP_PREVIOUS_KEYS setelah kunci diganti', function () {
    $arsip = buatArsip();
    config(['app.previous_keys' => [config('app.key')], 'app.key' => 'base64:'.base64_encode(Encrypter::generateKey('AES-256-CBC'))]);

    expect(pulihkanUji($arsip)['berkas'])->toBe(4);
});

it('menolak isi arsip yang jalurnya keluar dari folder tujuan', function () {
    $zip = new ZipArchive;
    $zip->open("{$this->akar}/jahat.zip", ZipArchive::CREATE);
    $isi = ['basis-data.sql' => '-- Dump completed', 'berkas/privat/../../../jahat.php' => 'x'];
    foreach ($isi as $nama => $teks) {
        $zip->addFromString($nama, $teks);
    }
    $zip->addFromString('manifest.json', json_encode(['versi' => 1, 'dibuat' => 'x', 'tabel' => [], 'berkas' => array_map(fn ($t) => ['sha256' => hash('sha256', $t), 'ukuran' => strlen($t)], $isi)]));
    $zip->close();
    SandiBerkas::tutup("{$this->akar}/jahat.zip", "{$this->akar}/jahat.nqc");

    expect(fn () => pulihkanUji("{$this->akar}/jahat.nqc"))->toThrow(CadanganGagal::class, 'Jalur berkas tidak aman')->and(targetBersih())->toBeTrue();
});

it('menolak basis data atau folder tujuan yang tidak kosong', function () {
    $arsip = buatArsip();

    // Folder berisi `.gitignore` saja dianggap kosong.
    File::ensureDirectoryExists("{$this->akar}/isi/privat");
    File::put("{$this->akar}/isi/privat/.gitignore", '*');
    File::put("{$this->akar}/isi/privat/data.txt", 'milik orang');
    expect(fn () => pulihkanUji($arsip, "{$this->akar}/isi"))->toThrow(CadanganGagal::class, 'tidak kosong')->and(targetBersih())->toBeTrue()
        ->and(File::get("{$this->akar}/isi/privat/data.txt"))->toBe('milik orang');

    $this->artisan('cadangan:pulihkan', ['arsip' => $arsip, '--basis-data' => $this->sumber, '--folder' => "{$this->akar}/pulih"])
        ->expectsOutputToContain('tidak kosong')->assertExitCode(1);
    expect(DB::table('teks')->count())->toBe(2)->and(File::exists("{$this->akar}/pulih"))->toBeFalse();

    File::delete("{$this->akar}/isi/privat/data.txt");
    expect(pulihkanUji($arsip, "{$this->akar}/isi")['tabel'])->toBe(3);
});

it('mewajibkan kedua target dan menolak nama basis data yang aneh', function () {
    $this->artisan('cadangan:pulihkan', ['arsip' => 'x.nqc'])->assertExitCode(2);
    $this->artisan('cadangan:pulihkan', ['arsip' => 'x.nqc', '--basis-data' => 'a`; DROP', '--folder' => 'x'])->expectsOutputToContain('Nama basis data')->assertExitCode(1);
});

it('menjalankan retensi per jenis tanpa menyentuh berkas lain, dan menyalin ke folder luar', function () {
    File::ensureDirectoryExists("{$this->akar}/luar");
    File::ensureDirectoryExists("{$this->akar}/privat/arsip");
    config(['nuqth_cadangan.folder_luar' => "{$this->akar}/luar"]);
    foreach (["{$this->akar}/privat/arsip/dump-manual.sql", "{$this->akar}/privat/arsip/nuqth-harian-lama.nqc", "{$this->akar}/luar/nuqth-20200101.nqc"] as $asing) {
        File::put($asing, 'milik pengguna');
    }

    $mingguan = buatArsip('mingguan');
    $arsip = [buatArsip(), buatArsip(), buatArsip()];

    foreach (['privat/arsip', 'luar'] as $folder) {
        expect(File::exists("{$this->akar}/{$folder}/".basename($arsip[0])))->toBeFalse()->and(File::exists("{$this->akar}/{$folder}/".basename($arsip[0]).'.sha256'))->toBeFalse()
            ->and(hash_file('sha256', "{$this->akar}/{$folder}/".basename($arsip[2])))->toBe(hash_file('sha256', $arsip[2]))
            ->and(File::exists("{$this->akar}/{$folder}/".basename($mingguan)))->toBeTrue();
    }
    expect(File::exists("{$this->akar}/privat/arsip/dump-manual.sql"))->toBeTrue()->and(File::exists("{$this->akar}/privat/arsip/nuqth-harian-lama.nqc"))->toBeTrue()->and(File::exists("{$this->akar}/luar/nuqth-20200101.nqc"))->toBeTrue();
});

it('gagal dengan jelas bila folder luar terlepas, tetapi backup lokal tetap ada', function () {
    config(['nuqth_cadangan.folder_luar' => "{$this->akar}/tidak-terpasang"]);

    $this->artisan('cadangan:buat')->expectsOutputToContain('folder luar tidak ditemukan')->assertExitCode(1);
    expect(File::glob("{$this->akar}/privat/arsip/nuqth-harian-*.nqc"))->toHaveCount(1)->and(File::exists("{$this->akar}/tidak-terpasang"))->toBeFalse();
});

it('tidak menaruh sandi basis data di argumen proses atau pesan galat', function () {
    config(['database.connections.uji_sumber.password' => 'sandi-"rahasia\\#1']);
    DB::purge('uji_sumber');
    File::ensureDirectoryExists("{$this->akar}/kerja");

    try {
        (new AlatMysql("{$this->akar}/kerja"))->ekspor("{$this->akar}/kerja/x.sql");
        $this->fail('Sandi salah seharusnya ditolak.');
    } catch (CadanganGagal $e) {
        expect($e->getMessage())->toContain('Access denied')->not->toContain('rahasia');
    }

    expect(File::glob("{$this->akar}/kerja/*.cnf"))->toBe([])
        ->and(File::get(app_path('Support/Cadangan/AlatMysql.php')))->not->toMatch('/--password|MYSQL_PWD|\'-p/');
});

it('menjadwalkan backup harian dan mingguan hanya di production', function () {
    Artisan::call('schedule:list');
    $acara = collect(app(Schedule::class)->events())->filter(fn ($e) => str_contains((string) $e->command, 'cadangan:buat'));

    expect($acara)->toHaveCount(2)->and($acara->every(fn ($e) => $e->runsInEnvironment('production') && ! $e->runsInEnvironment('local')))->toBeTrue();
});
