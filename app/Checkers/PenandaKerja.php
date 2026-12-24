<?php

namespace App\Checkers;

use App\Agent\Actor;
use App\Agent\ActorContext;
use App\Checkers\Kerja\AbsenLuarPondokMenunggu;
use App\Checkers\Kerja\AgentMenunggu;
use App\Checkers\Kerja\BuktiTransferMenunggu;
use App\Checkers\Kerja\BukuTerlambat;
use App\Checkers\Kerja\CutiMenunggu;
use App\Checkers\Kerja\DisposisiSaya;
use App\Checkers\Kerja\IzinPulangTerlambat;
use App\Checkers\Kerja\IzinSantriMenunggu;
use App\Checkers\Kerja\JurnalKosong;
use App\Checkers\Kerja\KelasBelumDiabsen;
use App\Checkers\Kerja\KerusakanTerbuka;
use App\Checkers\Kerja\LaporanKeamananMenunggu;
use App\Checkers\Kerja\NilaiLewatTenggat;
use App\Checkers\Kerja\OpnameKasBulanIni;
use App\Checkers\Kerja\PembatalanJurnalMenunggu;
use App\Checkers\Kerja\PemberitahuanBelumDibaca;
use App\Checkers\Kerja\PendaftarSpmbBelumDiverifikasi;
use App\Checkers\Kerja\PesanBelumDibaca;
use App\Checkers\Kerja\RewardMenunggu;
use App\Checkers\Kerja\SesiBelumDiabsen;
use App\Checkers\Kerja\ShuMenunggu;
use App\Checkers\Kerja\SopBelumDikonfirmasi;
use App\Checkers\Kerja\SuratMasukBaru;
use App\Checkers\Kerja\SuratMenungguPengesahan;
use App\Checkers\Kerja\TiketBelumDijawab;
use App\Checkers\Kerja\TopupKoperasiMenunggu;
use App\Checkers\Kerja\TransaksiBesarMenunggu;
use App\Enums\Lampu;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Mesin penanda "Yang Perlu Anda Kerjakan" + badge sidebar (SPEC §8.3, D-104).
 *
 * Hitungan disimpan per pengguna per checker selama 5 menit. Setiap checker punya nomor versi global di cache;
 * Action yang berhasil menulis (event ActionBerhasil) menaikkan versi checker yang pemicu()-nya cocok, sehingga
 * semua cache hitungan checker itu langsung usang tanpa perlu mengetahui siapa saja penggunanya.
 */
final class PenandaKerja
{
    public const TTL = 300;

    /** Urutan = urutan tampil (merah dulu, lalu sesuai alur kerja). @var list<class-string<WorkChecker>> */
    public const CHECKER = [
        AgentMenunggu::class,
        LaporanKeamananMenunggu::class,
        IzinPulangTerlambat::class,
        KelasBelumDiabsen::class,
        NilaiLewatTenggat::class,
        TransaksiBesarMenunggu::class,
        PembatalanJurnalMenunggu::class,
        SesiBelumDiabsen::class,
        JurnalKosong::class,
        IzinSantriMenunggu::class,
        BuktiTransferMenunggu::class,
        TopupKoperasiMenunggu::class,
        ShuMenunggu::class,
        RewardMenunggu::class,
        OpnameKasBulanIni::class,
        CutiMenunggu::class,
        AbsenLuarPondokMenunggu::class,
        PendaftarSpmbBelumDiverifikasi::class,
        SuratMasukBaru::class,
        DisposisiSaya::class,
        SuratMenungguPengesahan::class,
        TiketBelumDijawab::class,
        KerusakanTerbuka::class,
        BukuTerlambat::class,
        SopBelumDikonfirmasi::class,
        PesanBelumDibaca::class,
        PemberitahuanBelumDibaca::class,
    ];

    /** @var array<string, WorkChecker>|null */
    private ?array $checker = null;

    /** @var array<string, list<HasilKerja>> hasil per permintaan (badge sidebar memanggil berkali-kali) */
    private array $memo = [];

    /** @return array<string, WorkChecker> */
    public function semua(): array
    {
        if ($this->checker === null) {
            $this->checker = [];
            foreach (self::CHECKER as $kelas) {
                $c = app($kelas);
                $this->checker[$c->key()] = $c;
            }
        }

        return $this->checker;
    }

    public function checker(string $key): ?WorkChecker
    {
        return $this->semua()[$key] ?? null;
    }

    /**
     * Semua checker yang berlaku bagi Actor, beserta hitungannya (dari cache bila ada).
     *
     * @return list<HasilKerja>
     */
    public function untuk(Actor $actor): array
    {
        $memoKey = ($actor->userId ?? 'x').'|'.implode(',', $this->versi(array_keys($this->semua())));

        return $this->memo[$memoKey] ??= ActorContext::run($actor, fn (): array => $this->hitung($actor));
    }

    /** @return list<HasilKerja> */
    public function untukPengguna(?User $user): array
    {
        return $user === null ? [] : $this->untuk(Actor::fromUser($user));
    }

    /** Hitungan satu checker untuk Actor (0 bila tidak berlaku). */
    public function jumlah(Actor $actor, string $key): int
    {
        foreach ($this->untuk($actor) as $hasil) {
            if ($hasil->key === $key) {
                return $hasil->jumlah;
            }
        }

        return 0;
    }

    /** Lampu ringkas seluruh daftar: merah bila ada pekerjaan merah, kuning bila ada pekerjaan lain, hijau bila beres. */
    /** @param  list<HasilKerja>  $hasil */
    public static function lampuRingkas(array $hasil): Lampu
    {
        $lampu = Lampu::Hijau;
        foreach ($hasil as $h) {
            if ($h->lampu->bobot() < $lampu->bobot()) {
                $lampu = $h->lampu;
            }
        }

        return $lampu;
    }

    /**
     * Lupakan cache checker yang dipicu Action dengan kunci ini (dipanggil listener ActionBerhasil).
     *
     * @return list<string> kunci checker yang dilupakan
     */
    public function lupakanUntukAction(string $actionKey): array
    {
        $kena = [];
        foreach ($this->semua() as $key => $c) {
            foreach ($c->pemicu() as $awalan) {
                if (Str::startsWith($actionKey, $awalan)) {
                    $kena[] = $key;
                    break;
                }
            }
        }

        $this->lupakan($kena);

        return $kena;
    }

    /**
     * Naikkan versi checker sehingga seluruh cache hitungannya (semua pengguna) usang.
     *
     * @param  list<string>|string  $keys
     */
    public function lupakan(array|string $keys): void
    {
        $keys = (array) $keys;
        if ($keys === []) {
            return;
        }

        $baru = [];
        foreach ($keys as $key) {
            $baru[self::kunciVersi($key)] = (string) Str::ulid();
        }

        Cache::putMany($baru, now()->addDay());
        $this->memo = [];
    }

    /** @return list<HasilKerja> */
    private function hitung(Actor $actor): array
    {
        $berlaku = array_filter($this->semua(), fn (WorkChecker $c): bool => $c->berlakuUntuk($actor));

        if ($berlaku === []) {
            return [];
        }

        $versi = $this->versi(array_keys($berlaku));
        $kunci = [];
        foreach (array_keys($berlaku) as $key) {
            $kunci[$key] = 'kerja:'.($actor->userId ?? 'x').':'.$key.':'.$versi[$key];
        }

        $tersimpan = Cache::many(array_values($kunci));
        $simpan = [];
        $hasil = [];

        foreach ($berlaku as $key => $c) {
            $jumlah = $tersimpan[$kunci[$key]] ?? null;

            if (! is_int($jumlah)) {
                $jumlah = $c->count($actor);
                $simpan[$kunci[$key]] = $jumlah;
            }

            $hasil[] = HasilKerja::dari($c, $jumlah);
        }

        if ($simpan !== []) {
            Cache::putMany($simpan, self::TTL);
        }

        return $hasil;
    }

    /**
     * @param  list<string>  $keys
     * @return array<string, string>
     */
    private function versi(array $keys): array
    {
        $kunci = array_map(self::kunciVersi(...), $keys);
        $nilai = Cache::many($kunci);
        $hasil = [];

        foreach ($keys as $i => $key) {
            $hasil[$key] = is_string($v = $nilai[$kunci[$i]] ?? null) ? $v : '0';
        }

        return $hasil;
    }

    private static function kunciVersi(string $key): string
    {
        return 'kerja:versi:'.$key;
    }
}
