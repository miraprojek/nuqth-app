<?php

use App\Support\Kurikulum\DokumenKurikulum;

/* Tahap 12B, D-140: pengurai dokumen kurikulum tidak boleh kehilangan atau mengubah teks. */

function hurufSaja(string $teks): string
{
    return (string) preg_replace('/[^\p{L}\p{N}\p{M}]+/u', '', (string) preg_replace('/\b(?:dan|serta)\b/u', '', $teks));
}

it('membaca 8 bidang studi dengan total 288/144 SKS dan 29 mapel TMI', function () {
    $d = new DokumenKurikulum;
    $mapel = $d->mapelTmi();

    expect(array_sum(array_column($d->bidang(), 'sks_biasa')))->toBe(288)
        ->and(array_sum(array_column($d->bidang(), 'sks_intensif')))->toBe(144)
        ->and(array_column($mapel, 'no'))->toBe(range(1, 29))
        ->and(collect($mapel)->firstWhere('no', 28))->toMatchArray(['nama' => 'Dictation', 'sks' => 0, 'baris' => []])
        ->and(collect($mapel)->where('no', '!=', 28)->pluck('sks')->filter()->all())->toBe([]);
});

it('memecah sel tabel menjadi butir tanpa kehilangan satu huruf pun', function () {
    foreach ((new DokumenKurikulum)->mapelTmi() as $m) {
        foreach ($m['baris'] as $b) {
            expect($b['butir'])->not->toBeEmpty();

            foreach ($b['butir'] as $x) {
                expect($x['materi'])->not->toContain('*')->not->toBe('');
            }
        }
    }

    // Pembanding mentah: seluruh huruf dua kolom semester (tanpa sub-judul tebal & catatan miring) harus ada di butir.
    preg_match_all('/^\| \*\*[^|]+\|(?:[^|\n]+\|){2,3}$/mu', explode('### A. Jenjang', explode('### A. BIDANG STUDI', (string) file_get_contents(database_path('data/kurikulum-tmi.md')))[1])[0], $baris);
    $mentah = '';

    foreach ($baris[0] as $b) {
        $mentah .= implode('', array_slice(explode('|', trim($b, '| ')), -2));
    }

    $mentah = (string) preg_replace(['/\*\*[^*]+:\*\*/u', '/\*\([^*]+\)\*/u'], '', $mentah);
    $butir = implode('', array_merge(...array_map(fn (array $m): array => array_column(array_merge(...array_column($m['baris'], 'butir')), 'materi'), (new DokumenKurikulum)->mapelTmi())));

    expect(count($baris[0]))->toBeGreaterThan(90)->and(hurufSaja($butir))->toBe(hurufSaja($mentah));
});

it('tidak pernah menghasilkan pemetaan intensif yang kosong', function () {
    foreach ((new DokumenKurikulum)->mapelTmi() as $m) {
        $baris = collect($m['baris'])->where('jalur', 'biasa')->keyBy('tingkat');

        foreach ($m['pemetaan'] as $tingkat => $alokasi) {
            foreach ($alokasi as $a) {
                $ada = array_filter($baris[$a['tingkat']]['butir'], fn (array $x): bool => $a['sumber'] === null || $x['semester'] === $a['sumber']);
                expect($ada)->not->toBeEmpty("{$m['nama']} {$tingkat} Int semester {$a['semester']}");
            }
        }
    }
});
