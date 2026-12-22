<?php

namespace App\Support\Akademik;

/**
 * Kelompok & nama tiga bahasa mapel Pondok TMI untuk rapor (D-174). Data master (bidang studi, nama_arab, nama_inggris) selalu
 * didahulukan; kamus ini hanya mengisi yang kosong supaya rapor Arab/Inggris tidak bercampur teks Latin.
 */
final class BidangPondok
{
    /** nama bidang => [Arab, Inggris] */
    public const BIDANG = [
        'Bahasa Arab' => ['اللغة العربية', 'Arabic Language'],
        'Dirasah Islamiyah' => ['الدراسات الإسلامية', 'Islamic Studies'],
        'Bahasa Inggris' => ['اللغة الإنجليزية', 'English Language'],
        'Al-Mahfudzot' => ['المحفوظات', 'Arabic Aphorisms'],
        "Al-Khot al-'Aroby" => ['الخط العربي', 'Arabic Calligraphy'],
        'At-Tarbiyah (Keguruan)' => ['التربية والتعليم', 'Education and Teaching'],
        'Mantiq' => ['علم المنطق', 'Logic'],
        'Mata Pelajaran Umum' => ['المواد العامة', 'General Subjects'],
        'Mata Pelajaran Lain' => ['مواد أخرى', 'Other Subjects'],
    ];

    /** Bidang yang hanya berisi satu mapel digabung ke induknya di rapor, agar tidak ada subjudul berisi satu baris. */
    private const INDUK = ['Al-Mahfudzot' => 'Bahasa Arab', "Al-Khot al-'Aroby" => 'Bahasa Arab', 'Mantiq' => 'Dirasah Islamiyah'];

    /** nama mapel => [Arab, Inggris, bidang] — bidang dipakai untuk rapor beku lama yang belum menyimpan bidang studi */
    public const MAPEL = [
        'Bahasa Arab' => ['اللغة العربية', 'Arabic Language', 'Bahasa Arab'],
        'Nahwu' => ['النحو', 'Arabic Syntax', 'Bahasa Arab'],
        'Shorof' => ['الصرف', 'Arabic Morphology', 'Bahasa Arab'],
        'Fiqih' => ['الفقه', 'Islamic Jurisprudence', 'Dirasah Islamiyah'],
        'Tafsir' => ['التفسير', "Qur'anic Exegesis", 'Dirasah Islamiyah'],
        'Hadits' => ['الحديث', 'Prophetic Traditions', 'Dirasah Islamiyah'],
        'Bahasa Inggris' => ['اللغة الإنجليزية', 'English Language', 'Bahasa Inggris'],
        "Al-Muthola'ah" => ['المطالعة', 'Arabic Reading', 'Bahasa Arab'],
        "Al-Imla'" => ['الإملاء', 'Arabic Dictation', 'Bahasa Arab'],
        'Durusul Lughoh / Tamrin al-Lughoh' => ['تمرين اللغة العربية', 'Arabic Language Exercises', 'Bahasa Arab'],
        "Al-Insya'" => ['الإنشاء', 'Arabic Composition', 'Bahasa Arab'],
        'Al-Balaghoh' => ['البلاغة: البيان، المعاني، البديع', 'Arabic Rhetoric', 'Bahasa Arab'],
        'Tarikh Adab Lughoh' => ['تاريخ أدب اللغة', 'History of Arabic Literature', 'Bahasa Arab'],
        "Al-Qur'an" => ['درس القرآن', "Qur'anic Studies", 'Dirasah Islamiyah'],
        'Al-Tajwid' => ['التجويد', "Qur'anic Recitation Rules", 'Dirasah Islamiyah'],
        'Al-Tarjamah' => ['الترجمة', 'Translation', 'Dirasah Islamiyah'],
        'Mustholah al-Hadist' => ['مصطلح الحديث', 'Hadith Terminology', 'Dirasah Islamiyah'],
        'Ushul Fiqh / Al-Bayan' => ['أصول الفقه', 'Principles of Jurisprudence', 'Dirasah Islamiyah'],
        'Al-Faroidh' => ['علم الفرائض', 'Islamic Inheritance Law', 'Dirasah Islamiyah'],
        'Al-Tauhid' => ['التوحيد', 'Islamic Theology', 'Dirasah Islamiyah'],
        'Dien al-Islam' => ['الدين الإسلامي', 'Islamic Religion', 'Dirasah Islamiyah'],
        'Muqoronatul Adyan' => ['الأديان', 'Comparative Religion', 'Dirasah Islamiyah'],
        'Tarikh al-Islam' => ['التاريخ الإسلامي والحضارة الإسلامية', 'Islamic History and Civilization', 'Dirasah Islamiyah'],
        'Al-Mahfudzot' => ['المحفوظات', 'Arabic Aphorisms', 'Al-Mahfudzot'],
        'Mantiq' => ['علم المنطق', 'Logic', 'Mantiq'],
        'At-Tarbiyah & Psikologi Pendidikan' => ['التربية', 'Education and Educational Psychology', 'At-Tarbiyah (Keguruan)'],
        "Al-Khot al-'Aroby" => ['الخط العربي', 'Arabic Calligraphy', "Al-Khot al-'Aroby"],
        'Reading' => ['القراءة الإنجليزية', 'Reading', 'Bahasa Inggris'],
        'Grammar' => ['قواعد اللغة الإنجليزية', 'Grammar', 'Bahasa Inggris'],
        'Dictation' => ['الإملاء الإنجليزي', 'Dictation', 'Bahasa Inggris'],
        'Composition' => ['الإنشاء الإنجليزي', 'Composition', 'Bahasa Inggris'],
    ];

    /**
     * Bidang mapel: dari data master, lalu kamus, lalu tebakan dari nama mapel bahasa yang belum diberi bidang.
     *
     * @param  array<string, mixed>  $mapel  butir snapshot rapor
     */
    public static function nama(array $mapel): ?string
    {
        return ($mapel['bidang']['nama'] ?? null) ?: self::MAPEL[$mapel['nama']][2] ?? match (true) {
            preg_match('/inggris|english|reading|grammar|composition|dictation/i', (string) $mapel['nama']) === 1 => 'Bahasa Inggris',
            preg_match('/bahasa arab/i', (string) $mapel['nama']) === 1 => 'Bahasa Arab',
            default => null,
        };
    }

    /**
     * Mapel per kelompok rapor, urut kemunculan; bidang ber-mapel tunggal masuk ke induknya bila induknya ada.
     *
     * @param  list<array<string, mixed>>  $mapel
     * @return list<array{id: string|null, ar: string|null, en: string|null, mapel: list<array<string, mixed>>}>
     */
    public static function kelompok(array $mapel): array
    {
        $isi = $label = [];

        foreach ($mapel as $m) {
            $nama = self::nama($m) ?? '';
            $isi[$nama][] = $m;
            $label[$nama] ??= $m['bidang'] ?? [];
        }

        foreach (self::INDUK as $anak => $induk) {
            if (count($isi[$anak] ?? []) === 1 && isset($isi[$induk])) {
                array_push($isi[$induk], ...$isi[$anak]);
                unset($isi[$anak]);
            }
        }

        // Tanpa bidang sama sekali = satu daftar tanpa subjudul; bila bercampur, sisanya di kelompok terakhir.
        if (isset($isi['']) && count($isi) > 1) {
            $isi['Mata Pelajaran Lain'] = $isi[''];
            unset($isi['']);
        }

        return array_map(fn (string $nama): array => [
            'id' => $nama === '' ? null : $nama,
            'ar' => ($label[$nama]['nama_arab'] ?? null) ?: (self::BIDANG[$nama][0] ?? null),
            'en' => ($label[$nama]['nama_inggris'] ?? null) ?: (self::BIDANG[$nama][1] ?? ($nama === '' ? null : $nama)),
            'mapel' => $isi[$nama],
        ], array_keys($isi));
    }
}
