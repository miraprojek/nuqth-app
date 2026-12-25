<?php

use Illuminate\Routing\Route as Rute;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/*
 * Sapuan seluruh rute (ASVS V4.1.1, V11.1.4). Rute baru otomatis dianggap tertutup: bila memang publik,
 * daftarkan di RUTE_PUBLIK beserta alasannya, dan pasang throttle bila rutenya menulis.
 */

/** URI publik (pola Str::is) => alasan. */
const RUTE_PUBLIK = [
    '/' => 'Beranda publik', 'berita' => 'Portal publik', 'berita/*' => 'Portal publik', 'program/*' => 'Portal publik', 'galeri' => 'Portal publik',
    'privasi' => 'Kebijakan privasi', 'hapus-data' => 'Panduan penghapusan data',
    'daftar' => 'Formulir SPMB', 'daftar/*' => 'SPMB: nomor + tanggal lahir, atau URL bertanda tangan',
    'e-voting' => 'Kode pemilih', 'e-voting/*' => 'Kode pemilih', 'lapor-aman' => 'Laporan perundungan anonim', 'lapor-aman/*' => 'Laporan perundungan anonim',
    'lapor/{*' => 'QR lapor kerusakan', 'survei-aman' => 'Kode survei', 'survei-aman/*' => 'Kode survei', 'tracer/*' => 'Token alumni',
    'sandi/atur/*' => 'Token atur sandi', 'verifikasi/*' => 'Verifikasi dokumen ber-QR', 'layar/lisan/*' => 'Token layar tunggu tanpa identitas',
    'kiosk' => 'Aktivasi perangkat', 'kiosk/aktivasi/*' => 'Kode aktivasi perangkat', 'buku-tamu/kiosk' => 'Aktivasi perangkat', 'layar-bel' => 'Aktivasi perangkat',
    'cbt' => 'Token ujian peserta', 'cbt/*' => 'Sesi ujian peserta atau URL bertanda tangan',
    'spmb/berkas/*' => 'URL bertanda tangan, lalu izin dan unit di controller',
    'masuk/*' => 'Halaman masuk', 'portal/masuk' => 'Pengalihan ke halaman masuk', 'portal/keluar' => 'Keluar', 'portal/luring' => 'Halaman luring PWA',
    'admin/login' => 'Halaman masuk', 'admin/password-reset/*' => 'Lupa sandi',
    'docs/api' => 'Izin diperiksa controller', 'docs/api/*' => 'Izin diperiksa controller',
    'webhook/pembayaran/*' => 'Tanda tangan gateway', 'livewire-*' => 'Mesin Livewire: snapshot ber-checksum, tiap komponen memeriksa izin',
    'storage/*' => 'URL bertanda tangan', 'mcp' => 'GET dan DELETE hanya menjawab 405', 'sanctum/csrf-cookie' => 'Cookie CSRF', 'up' => 'Pemeriksaan hidup',
];

/** Rute tulis publik tanpa throttle => alasan. */
const TULIS_TANPA_THROTTLE = [
    'livewire-*/update' => 'Satu kelas CBT memakai satu alamat IP; pembatas ada di komponen masuk, bukan di rute.',
    'storage/*' => 'Tanda tangan URL diperiksa sebelum menulis.',
    'mcp' => 'DELETE hanya menjawab 405.',
];

/** @param  array<string, string>  $daftar */
function cocokUri(Rute $r, array $daftar): bool
{
    foreach (array_keys($daftar) as $pola) {
        if (Str::is($pola, $r->uri())) {
            return true;
        }
    }

    return false;
}

function rutePublik(Rute $r): bool
{
    return cocokUri($r, RUTE_PUBLIK) && ! ($r->uri() === 'mcp' && in_array('POST', $r->methods(), true));
}

it('menolak tamu di semua rute yang tidak terdaftar publik', function () {
    $lolos = [];
    $diperiksa = 0;

    foreach (Route::getRoutes() as $r) {
        if (rutePublik($r)) {
            continue;
        }

        $metode = $r->methods()[0];
        // Parameter berdaftar pilihan memakai pilihan pertama; pola huruf memakai `x`; sisanya ID 1, yang tidak ada di basis data tes.
        $uri = '/'.preg_replace_callback('/\{(\w+)[^}]*\}/', fn (array $m): string => preg_match('/^[\w-]+(\|[\w-]+)+$/', $r->wheres[$m[1]] ?? '') === 1 ? explode('|', $r->wheres[$m[1]])[0] : (($r->wheres[$m[1]] ?? '') === '[a-z-]+' ? 'x' : '1'), $r->uri());
        // Alamat IP berbeda per rute supaya throttle tidak menutupi hasilnya.
        $respons = $this->call($metode, $uri, server: ['HTTP_ACCEPT' => 'text/html', 'REMOTE_ADDR' => '10.0.'.intdiv($diperiksa, 250).'.'.($diperiksa % 250 + 1)]);
        $status = $respons->getStatusCode();
        $keMasuk = $status === 302 && str_contains((string) $respons->headers->get('Location'), '/admin/login');

        if (! $keMasuk && ! in_array($status, [401, 403], true)) {
            $lolos[] = "{$metode} {$r->uri()} → {$status}";
        }

        $diperiksa++;
    }

    expect($lolos)->toBe([])->and($diperiksa)->toBeGreaterThan(350);
});

it('membatasi laju semua rute publik yang menulis', function () {
    $tanpa = collect(Route::getRoutes())
        ->filter(fn (Rute $r): bool => rutePublik($r) && array_intersect($r->methods(), ['POST', 'PUT', 'PATCH', 'DELETE']) !== [] && ! cocokUri($r, TULIS_TANPA_THROTTLE))
        ->reject(fn (Rute $r): bool => collect($r->gatherMiddleware())->contains(fn (mixed $m): bool => is_string($m) && (str_starts_with($m, 'throttle:') || str_contains($m, 'ThrottleRequests'))))
        ->map(fn (Rute $r): string => implode('|', $r->methods()).' '.$r->uri())->values()->all();

    expect($tanpa)->toBe([]);
});

it('menahan percobaan keluar yang berulang', function () {
    foreach (range(1, 30) as $i) {
        $this->post(route('portal.keluar'))->assertRedirect();
    }

    $this->post(route('portal.keluar'))->assertTooManyRequests();
});

it('hanya menerima POST di /mcp', function () {
    foreach (['GET', 'DELETE'] as $metode) {
        $this->call($metode, '/mcp')->assertStatus(405)->assertHeader('Allow', 'POST');
    }

    $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->assertUnauthorized();
});

it('menolak baca dan tulis /storage tanpa tanda tangan', function () {
    Storage::disk('local')->put('uji-sapuan/rahasia.txt', 'rahasia');

    try {
        $this->get('/storage/uji-sapuan/rahasia.txt')->assertForbidden();
        $this->call('PUT', '/storage/uji-sapuan/tulis.txt', content: 'x')->assertForbidden();
        // Tautan baca yang sah tidak bisa dipakai untuk menulis.
        $baca = Storage::disk('local')->temporaryUrl('uji-sapuan/rahasia.txt', now()->addMinute());
        $this->call('PUT', $baca, content: 'x')->assertForbidden();
        expect(Storage::disk('local')->exists('uji-sapuan/tulis.txt'))->toBeFalse()->and(Storage::disk('local')->get('uji-sapuan/rahasia.txt'))->toBe('rahasia');
    } finally {
        Storage::disk('local')->deleteDirectory('uji-sapuan');
    }
});
