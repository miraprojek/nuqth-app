<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** RPP (mapel umum/kejuruan, Kurikulum Merdeka) atau I'dad Tadris (mapel kepesantrenan TMI). */
enum JenisRencanaAjar: string implements HasLabel
{
    case Rpp = 'rpp';
    case Idad = 'idad';

    /** Isian per jenis: kunci => [label, label Arab (I'dad), wajib saat diajukan]. */
    public const BAGIAN = [
        'rpp' => [
            'tujuan' => ['Tujuan pembelajaran', null, true],
            'pemahaman_bermakna' => ['Pemahaman bermakna', null, false],
            'pertanyaan_pemantik' => ['Pertanyaan pemantik', null, false],
            'pembuka' => ['Kegiatan pembuka', null, true],
            'inti' => ['Kegiatan inti', null, true],
            'penutup' => ['Kegiatan penutup', null, true],
            'asesmen' => ['Asesmen', null, true],
            'media' => ['Media & sumber belajar', null, false],
        ],
        'idad' => [
            'tujuan_umum' => ['Tujuan umum', 'الغرض العام', true],
            'tujuan_khusus' => ['Tujuan khusus', 'الغرض الخاص', true],
            'metode' => ['Metode mengajar', 'طريقة التدريس', false],
            'media' => ['Alat peraga', 'وسائل الإيضاح', false],
            'pendahuluan' => ['Pendahuluan', 'المقدمة', true],
            'penyajian' => ['Penyajian materi', 'العرض', true],
            'asosiasi' => ['Asosiasi / kaitan materi', 'الربط', false],
            'kesimpulan' => ['Kesimpulan', 'الاستنباط', true],
            'latihan' => ['Latihan & evaluasi', 'التطبيق', true],
        ],
    ];

    public function getLabel(): string
    {
        return $this === self::Rpp ? 'RPP' : "I'dad Tadris";
    }

    public static function untukRumpun(RumpunMapel $rumpun): self
    {
        return $rumpun === RumpunMapel::KepesantrenanTmi ? self::Idad : self::Rpp;
    }

    /** @return array<string, array{0: string, 1: string|null, 2: bool}> */
    public function bagian(): array
    {
        return self::BAGIAN[$this->value];
    }
}
