<?php

namespace Database\Seeders;

use App\Support\Tahfidz\Mushaf;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Referensi mushaf Madani: 114 surah & 6.236 ayat (nomor surah, ayat, juz) dari database/data/quran_ayat.json
 * (D-064). Idempoten: dilewati bila jumlah ayat sudah lengkap.
 */
class MushafSeeder extends Seeder
{
    public function run(): void
    {
        if (DB::table('quran_ayat')->count() === Mushaf::JUMLAH_AYAT && DB::table('quran_surah')->count() === 114) {
            return;
        }

        DB::transaction(function (): void {
            DB::table('quran_ayat')->delete();
            DB::table('quran_surah')->delete();

            $surah = [];
            foreach (Mushaf::semuaSurah() as $s) {
                $surah[] = [
                    'id' => $s['nomor'],
                    'nama_latin' => $s['nama_latin'],
                    'nama_arab' => $s['nama_arab'],
                    'arti' => $s['arti'],
                    'jumlah_ayat' => $s['jumlah_ayat'],
                    'tempat' => $s['tempat'],
                    'ayat_awal' => Mushaf::indeks($s['nomor'], 1),
                ];
            }
            DB::table('quran_surah')->insert($surah);

            $baris = [];
            foreach (Mushaf::mentah()['ayat'] as $i => [$s, $a, $juz]) {
                $baris[] = ['id' => $i + 1, 'surah_id' => $s, 'ayat' => $a, 'juz' => $juz];
                if (count($baris) === 1000) {
                    DB::table('quran_ayat')->insert($baris);
                    $baris = [];
                }
            }
            if ($baris !== []) {
                DB::table('quran_ayat')->insert($baris);
            }
        });
    }
}
