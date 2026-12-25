<?php

namespace App\Support\Pemandu;

use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Panduan;
use App\Filament\Support\SubNavigasi;
use App\Integrations\Ai\AiGateway;
use App\Models\User;
use App\Support\Portal\KonteksPortal;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Filament\Resources\Resource;
use Filament\Support\Contracts\HasLabel;
use Illuminate\Support\Str;

/**
 * Peta fitur untuk Pemandu AI (Fase 12, D-130): HANYA halaman yang dapat dibuka pengguna (`canAccess()` panel admin,
 * atau menu portal sesuai peran wali/santri). Pemandu tidak pernah menyebut / menautkan rute di luar peta ini.
 *
 * Tiap butir: kunci stabil, judul, URL (dibuat server), grup, ringkasan (teks Panduan & Contoh bila ada).
 */
final class PetaFitur
{
    /** Menu portal: [rute, judul, ringkasan, zona peran (wali|santri|semua)]. */
    private const PORTAL = [
        ['portal', 'Beranda portal', 'Ringkasan kehadiran, hafalan, tagihan, dan pengumuman terbaru.', 'wali|santri|alumni'],
        ['portal.kehadiran', 'Kehadiran & izin pulang', 'Rekap hadir/sakit/izin/alpa harian dan formulir pengajuan izin pulang.', 'wali|santri'],
        ['portal.hafalan', 'Hafalan', 'Peta capaian hafalan Al-Qur’an, setoran terakhir, dan target.', 'wali|santri'],
        ['portal.nilai', 'Nilai & rapor', 'Nilai per mata pelajaran dan unduhan rapor yang sudah terbit.', 'wali|santri'],
        ['portal.tagihan', 'Tagihan & konfirmasi transfer', 'Daftar tagihan, riwayat pembayaran, unggah bukti transfer, saldo dan riwayat belanja koperasi, batas belanja harian, dan PIN belanja anak.', 'wali'],
        ['portal.pesan', 'Pesan, pengumuman & tiket bantuan', 'Pesan dari wali kelas, pengumuman pondok, dan formulir tiket bantuan.', 'wali|santri|alumni'],
        ['portal.potensi', 'Angket potensi', 'Isi angket potensi, lihat hasilnya, dan unduh laporan PDF bila hasil dibuka pondok. Wali memberi atau mencabut persetujuan EQ, SQ, IQ, dan penalaran di sini.', 'wali|santri'],
        ['portal.kepribadian', 'Laporan kepribadian', 'Ringkasan ibadah, tahfidz, akhlak, prestasi, dan talenta per semester, beserta PDF ber-QR.', 'wali|santri'],
        ['portal.jadwal', 'Jadwal & tugas', 'Jadwal pelajaran mingguan dan tugas yang harus dikumpulkan.', 'santri'],
        ['portal.tutor', 'AI Tutor', 'Teman belajar: tanya materi, latihan kilat, dan uji hafalan, dengan pengawasan ustadz.', 'santri'],
        ['portal.berkas', 'Brankas berkas digital', 'Unduh rapor, transkrip, ijazah, dan scan berkas yang sudah terbit.', 'wali|santri|alumni'],
        ['portal.ijazah', 'Ijazah', 'Ajukan ijazah pondok dan pantau syarat serta statusnya.', 'wali|santri|alumni'],
        ['portal.tracer', 'Tracer alumni', 'Catat riwayat kuliah, kerja, usaha, atau pengabdian.', 'alumni'],
        ['portal.profil', 'Profil & kata sandi', 'Perbarui nomor HP, surel, kata sandi, dan keluar dari portal.', 'wali|santri|alumni'],
    ];

    /** @return list<array{kunci: string, judul: string, url: string, grup: string, ringkasan: string}> */
    public static function untuk(User $user, string $zona): array
    {
        return $zona === 'portal' ? self::portal($user) : self::admin();
    }

    /**
     * Fitur paling cocok untuk pertanyaan (skor kata), terurut.
     *
     * @param  list<array{kunci: string, judul: string, url: string, grup: string, ringkasan: string}>  $peta
     * @return list<array{kunci: string, judul: string, url: string, grup: string, ringkasan: string, skor: float}>
     */
    public static function cari(array $peta, string $pertanyaan, int $batas = 6): array
    {
        $kata = AiGateway::kata($pertanyaan);
        $hasil = [];

        foreach ($peta as $f) {
            $skor = AiGateway::skorKecocokan($kata, $f['judul'].' '.$f['grup'], $f['ringkasan']);
            if ($skor > 0) {
                $hasil[] = [...$f, 'skor' => $skor];
            }
        }

        usort($hasil, fn (array $a, array $b): int => $b['skor'] <=> $a['skor']);

        return array_slice($hasil, 0, $batas);
    }

    /** @return list<array{kunci: string, judul: string, url: string, grup: string, ringkasan: string}> */
    private static function admin(): array
    {
        $panel = Filament::getPanel('admin');
        Filament::setCurrentPanel($panel);
        $hasil = [];

        foreach ($panel->getResources() as $kelas) {
            /** @var class-string<resource> $kelas */
            if (! $kelas::canAccess() || ! $kelas::hasPage('index')) {
                continue;
            }
            $hasil[] = self::butir($kelas, (string) $kelas::getNavigationLabel(), $kelas::getUrl('index'), self::grup($kelas::getNavigationGroup()));
        }

        foreach ($panel->getPages() as $kelas) {
            /** @var class-string<Page> $kelas */
            if (! $kelas::canAccess()) {
                continue;
            }
            $hasil[] = self::butir($kelas, (string) $kelas::getNavigationLabel(), $kelas::getUrl(), self::grup($kelas::getNavigationGroup()));
        }

        return $hasil;
    }

    private static function grup(mixed $grup): string
    {
        return match (true) {
            $grup instanceof GrupNavigasi => $grup->label(),
            $grup instanceof HasLabel => (string) $grup->getLabel(),
            $grup instanceof \UnitEnum => $grup->name,
            default => (string) $grup,
        };
    }

    /** Nama kelompok menu panel (D-230), supaya jawaban Pemandu menyebut letak yang sama dengan yang dilihat pengguna. */
    private static function subGrup(string $kelas): string
    {
        foreach (SubNavigasi::cases() as $sub) {
            if (in_array($kelas, $sub->kelas(), true)) {
                return $sub->label();
            }
        }

        return '';
    }

    /** @return array{kunci: string, judul: string, url: string, grup: string, ringkasan: string} */
    private static function butir(string $kelas, string $judul, string $url, string $grup): array
    {
        $panduan = Panduan::untuk([$kelas]);
        // Halaman yang berbagi satu view dibedakan lewat `ringkas`; tanpa itu Pemandu melihat ringkasan yang sama persis.
        $ringkas = match (true) {
            $panduan === null => '',
            $panduan['ringkas'] !== null => strip_tags($panduan['ringkas']),
            default => Str::of(view($panduan['view'])->render())->stripTags()->squish()->limit(320)->toString(),
        };

        return [
            'kunci' => Str::of(class_basename($kelas))->snake()->replace('_resource', '')->toString(),
            'judul' => $judul,
            'url' => $url,
            'grup' => trim($grup.' › '.self::subGrup($kelas), ' ›'),
            'ringkasan' => $ringkas,
        ];
    }

    /** @return list<array{kunci: string, judul: string, url: string, grup: string, ringkasan: string}> */
    private static function portal(User $user): array
    {
        $peran = (app()->bound(KonteksPortal::class) ? app(KonteksPortal::class) : new KonteksPortal($user))->peran();
        $hasil = [];

        foreach (self::PORTAL as [$rute, $judul, $ringkas, $untuk]) {
            if (in_array($peran, explode('|', $untuk), true)) {
                $hasil[] = ['kunci' => str_replace('.', '_', $rute), 'judul' => $judul, 'url' => route($rute), 'grup' => 'Portal', 'ringkasan' => $ringkas];
            }
        }

        return $hasil;
    }
}
