<?php

use App\Accounting\Rupiah;
use App\Filament\Resources\WaDevice\WaDeviceResource;
use App\Filament\Resources\WebhookLangganan\WebhookLanggananResource;
use App\Models\WaDevice;
use App\Models\WebhookLangganan;
use App\Support\Telepon;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\View\ComponentAttributeBag;

/* Bukti butir lokal docs/RELEASE.md bagian B dan F. */

/** Rasio kontras WCAG 2.1 dua warna HEX. */
function rasioKontras(string $a, string $b): float
{
    $terang = function (string $hex): float {
        [$r, $g, $b] = array_map(function (string $h): float {
            $c = hexdec($h) / 255;

            return $c <= 0.04045 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        }, str_split(ltrim($hex, '#'), 2));

        return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
    };
    $l = [$terang($a), $terang($b)];

    return (max($l) + 0.05) / (min($l) + 0.05);
}

it('pasangan warna teks dan latar di tokens.css memenuhi kontras 4,5:1', function (string $teks, string $latar) {
    // Token aplikasi merujuk warna induk --nq-pb-* (D-252): var() diikuti satu tingkat.
    preg_match_all('/^\s*(--[a-z0-9-]+):\s*(#[0-9A-Fa-f]{6}|var\((--[a-z0-9-]+)\));/m', File::get(resource_path('css/tokens.css')), $m);
    $nilai = array_combine($m[1], $m[2]);
    $token = array_map(fn (string $n, string $rujukan): string => $rujukan === '' ? $n : $nilai[$rujukan], $nilai, $m[3]);
    $token = array_combine($m[1], $token);

    expect(rasioKontras($token[$teks], $token[$latar]))->toBeGreaterThanOrEqual(4.5);
})->with([
    ['--nuqth-ink', '--nuqth-canvas'], ['--nuqth-ink', '--nuqth-surface'], ['--nuqth-ink', '--nuqth-surface-2'],
    ['--nuqth-ink-muted', '--nuqth-canvas'], ['--nuqth-ink-muted', '--nuqth-surface'], ['--nuqth-ink-muted', '--nuqth-surface-2'],
    ['--on-obsidian', '--nq-obsidian'], ['--on-primary', '--nuqth-primary'], ['--on-primary', '--nuqth-primary-hover'],
    ['--nuqth-primary', '--nuqth-primary-soft'], ['--on-cerah', '--nq-zamrud-cerah'], ['--on-gold', '--nuqth-gold'],
    ['--on-gold', '--nuqth-gold-warm'], ['--nuqth-gold-ink', '--nuqth-gold-soft'], ['--nq-sc-ink', '--nq-sc-bg'],
    ['--nq-sc-muted', '--nq-sc-bg'], ['--nq-sc-muted', '--nq-sc-surface'], ['--nq-header-hp-redup', '--nuqth-primary'],
    ['--on-ok', '--status-ok'], ['--on-warn', '--status-warn'], ['--on-danger', '--status-danger'], ['--on-info', '--status-info'],
    ['--status-ok-ink', '--status-ok-bg'], ['--status-warn-ink', '--status-warn-bg'],
    ['--status-danger-ink', '--status-danger-bg'], ['--status-info-ink', '--status-info-bg'],
    // D-252: tab aktif nav bawah HP dan teks di tiap titik gradien resmi.
    ['--nq-sc-primary', '--nq-nav-aktif'], ['--nq-sc-primary', '--nq-sc-bg'], ['--on-primary', '--nq-sc-bg'], ['--nuqth-primary', '--nuqth-canvas'],
]);

it('teks Arab selalu ditandai lang="ar" dan rtl di layar, dan dokumen berbahasa Arab memakai rtl', function () {
    $lolos = [];

    foreach (File::allFiles(resource_path('views')) as $f) {
        $isi = preg_replace('/\{\{--.*?--\}\}/s', '', $f->getContents());
        $dokumen = str_starts_with($f->getRelativePathname(), 'dokumen') || str_contains($f->getRelativePathname(), 'pdf');

        if (preg_match('/\p{Arabic}{2,}/u', $isi) !== 1) {
            continue;
        }

        // PDF menyusun teks Arab lewat ArabPdf atau atribut rtl; komponen <x-pdf.sampul> memasangnya sendiri.
        if ($dokumen) {
            preg_match('/dir="rtl"|ArabPdf|judulArab=/', $isi) === 1 || $lolos[] = $f->getRelativePathname();

            continue;
        }

        foreach (explode("\n", $isi) as $baris) {
            if (preg_match('/\p{Arabic}{2,}/u', $baris) === 1 && preg_match('/lang="ar"|x-nq\.arab|portal\.tutor-teks/', $baris) !== 1) {
                $lolos[] = $f->getRelativePathname();
            }
        }
    }

    expect($lolos)->toBe([])
        ->and(view('components.nq.arab', ['tag' => 'span', 'slot' => 'نص', 'attributes' => new ComponentAttributeBag])->render())
        ->toContain('dir="rtl"', 'lang="ar"');
});

it('sasaran sentuh utama setidaknya 44 px di HP', function () {
    $tema = File::get(resource_path('css/filament/admin/theme.css'));

    // Tombol bawaan Filament: area sentuh diperluas ::after di bawah 1024 px. Diukur di browser 375 px (docs/RELEASE.md F).
    expect($tema)->toContain('height: max(100%, 2.75rem)', '.fi-input, .fi-select-input { min-height: 2.75rem; }');

    foreach (['css/app.css' => '.nq-p-anak a', 'css/tur.css' => '.nq-tur-tombol'] as $berkas => $pemilih) {
        preg_match('/^'.preg_quote($pemilih, '/').' \{[^}]*?min-height: ([\d.]+)rem/m', File::get(resource_path($berkas)), $m);
        expect((float) ($m[1] ?? 0))->toBeGreaterThanOrEqual(2.75);
    }
});

it('zona waktu, tanggal, rupiah, dan nomor HP memakai format Indonesia', function () {
    $tanggal = Carbon::parse('2026-12-25 07:05');

    expect(config('app.timezone'))->toBe('Asia/Jakarta')
        ->and($tanggal->translatedFormat('l, j F Y H.i'))->toBe('Jumat, 25 Desember 2026 07.05')
        ->and(Rupiah::format(1250000))->toBe('Rp1.250.000');

    foreach (['0812-3456-7890', '+62 812 3456 7890', '81234567890', '6281234567890'] as $nomor) {
        expect(Telepon::normalisasi($nomor))->toBe('6281234567890')->toMatch(Telepon::POLA);
    }
});

it('PWA: manifest sah, ikon sesuai ukuran, halaman luring terbuka tanpa masuk, dan service worker menunjuk berkas yang ada', function () {
    $m = json_decode(File::get(public_path('manifest.webmanifest')), true, flags: JSON_THROW_ON_ERROR);

    expect($m)->toHaveKeys(['name', 'short_name', 'start_url', 'scope', 'display', 'theme_color'])
        ->and($m['display'])->toBe('standalone')
        ->and(array_column($m['icons'], 'purpose'))->toContain('maskable');

    foreach ($m['icons'] as $ikon) {
        [$l, $t] = getimagesize(public_path($ikon['src']));
        expect("{$l}x{$t}")->toBe($ikon['sizes']);
    }

    $sw = File::get(public_path('sw-portal.js'));
    $this->get('/portal/luring')->assertOk()->assertSee('manifest.webmanifest', false);
    expect($sw)->toContain("'/portal/luring'")->and(File::exists(public_path('images/publik/ikon/ikon-192.png')))->toBeTrue()
        ->and(File::get(resource_path('js/portal.js')))->toContain('/sw-portal.js');
});

it('kunci WA, webhook, AI, dan pembayaran tidak pernah tampil utuh', function () {
    $rahasia = 'KUNCI-UJI-JANGAN-BOCOR-9876';
    config(['services.ai.api_key' => $rahasia, 'services.ai.penyedia.groq.api_key' => $rahasia, 'services.midtrans.server_key' => $rahasia, 'services.xendit.secret_key' => $rahasia]);
    $wa = WaDevice::query()->create(['nama' => 'Uji', 'peran' => 'otp', 'driver' => 'log', 'api_key' => $rahasia, 'urutan' => 1, 'batas_per_menit' => 10, 'aktif' => true]);
    $hook = WebhookLangganan::query()->create(['nama' => 'Uji', 'url' => 'https://contoh.test/hook', 'rahasia' => $rahasia, 'event' => ['santri.dibuat'], 'is_aktif' => true]);

    expect(DB::table('wa_devices')->value('api_key'))->not->toContain($rahasia)
        ->and(DB::table('webhook_langganan')->value('rahasia'))->not->toContain($rahasia)
        ->and($wa->toJson().$hook->toJson())->not->toContain($rahasia);

    $this->actingAs(admin());

    foreach ([WaDeviceResource::getUrl(panel: 'admin'), WebhookLanggananResource::getUrl(panel: 'admin'), '/admin'] as $url) {
        $this->get($url)->assertOk()->assertDontSee($rahasia, false);
    }
});
