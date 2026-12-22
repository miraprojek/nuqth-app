<?php

namespace App\Support\Ijazah;

use App\Enums\JenisKelamin;

/** Redaksi Arab ijazah pondok menurut jenis kelamin (Tahap 12D-2). Teks baku; hanya hak mengajar yang bisa diganti di pengaturan. */
final class RedaksiIjazah
{
    public const PROGRAM_ARAB = 'تربية المعلمين والمعلمات الإسلامية';

    public const PROGRAM_LATIN = "TARBIYATU-L-MU'ALLIMIN WA-L-MU'ALLIMAT AL-ISLAMIYAH";

    public const HAK_MENGAJAR = 'التدريس في المدارس المتوسطة';

    /** @return array{penerima: string, anak: string, lahir: string, lulus: string, hak: string, foto: string} */
    public static function untuk(JenisKelamin $jk, ?string $hakMengajar = null): array
    {
        $putri = $jk === JenisKelamin::P;

        return [
            'penerima' => $putri ? 'منحنا الطالبة' : 'منحنا الطالب',
            'anak' => $putri ? 'بنت' : 'بن',
            'lahir' => $putri ? 'المولودة' : 'المولود',
            'lulus' => 'هذه الشهادة لإتمام الدروس المقررة في المرحلة الثانوية و'.($putri ? 'لنجاحها' : 'لنجاحه').' في الامتحان والخدمة',
            'hak' => ($putri ? 'وهي بذلك تستحق ' : 'وهو بذلك يستحق ').(trim((string) $hakMengajar) ?: self::HAK_MENGAJAR),
            'foto' => $putri ? 'صورة صاحبة الشهادة' : 'صورة صاحب الشهادة',
        ];
    }
}
