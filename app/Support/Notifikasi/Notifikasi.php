<?php

namespace App\Support\Notifikasi;

use App\Agent\ActorContext;
use App\Enums\KanalNotifikasi;
use App\Enums\PrioritasNotifikasi;
use App\Enums\StatusOutbox;
use App\Jobs\ProsesOutbox;
use App\Models\NotifikasiJenis;
use App\Models\NotifikasiOutbox;
use App\Models\PushSubscription;
use App\Support\Masker;
use App\Support\Telepon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Mesin notifikasi (SPEC §10, D-093): memasukkan pesan ke `notifications_outbox` per penerima per kanal.
 *
 * Dipanggil dari Action (di dalam transaksi), sehingga baris outbox ikut batal saat dry_run/rollback; pengiriman
 * nyata dijalankan job ProsesOutbox setelah commit + penjadwal tiap menit. Aturan yang diterapkan di sini:
 *  - jenis nonaktif → tidak ada baris; kanal tanpa alamat → dilewati;
 *  - jam tenang: prioritas normal (selain in-app) dijadwalkan ke akhir jam tenang;
 *  - Mode Uji WhatsApp: tujuan dialihkan ke nomor uji, maks N contoh per jenis per hari, sisanya `dilewati`;
 *  - `kunci` = idempotensi (peristiwa yang sama tidak dikirim dua kali); `bundel` = gabung beberapa peristiwa.
 */
final class Notifikasi
{
    /** @var array<string, NotifikasiJenis> */
    private array $jenis = [];

    /**
     * @param  iterable<Penerima>  $penerima
     * @param  array<string, scalar|null>  $data
     * @param  array{prioritas?: PrioritasNotifikasi|string, kunci?: string, bundel?: string, sumber?: Model, tautan?: string, subjek?: string, kanal?: list<string>, jalur?: string, paksa?: bool}  $opsi
     * @return int jumlah baris outbox baru/terbarui
     */
    public function kirim(string $kode, iterable $penerima, array $data, array $opsi = []): int
    {
        $jenis = $this->jenis($kode);

        $paksa = (bool) ($opsi['paksa'] ?? false); // contoh/uji: abaikan status aktif & kanal konfigurasi

        if ($jenis === null || (! $jenis->aktif && ! $paksa)) {
            return 0;
        }

        $prioritas = $opsi['prioritas'] ?? $jenis->prioritas;
        $prioritas = $prioritas instanceof PrioritasNotifikasi ? $prioritas : (PrioritasNotifikasi::tryFrom((string) $prioritas) ?? PrioritasNotifikasi::Normal);
        $isi = Templat::render($jenis->templat, $data);
        $kanalDipakai = $paksa && isset($opsi['kanal']) ? $opsi['kanal'] : array_values(array_intersect($jenis->kanal, $opsi['kanal'] ?? $jenis->kanal));
        $jumlah = 0;

        foreach ($penerima as $p) {
            foreach ($kanalDipakai as $k) {
                $kanal = KanalNotifikasi::tryFrom($k);
                $tujuan = $kanal === null ? null : $this->tujuan($kanal, $p);

                if ($kanal === null || $tujuan === null) {
                    continue;
                }

                $jumlah += $this->antrekan($jenis, $kanal, $tujuan, $p, $isi, $data, $prioritas, $opsi);
            }
        }

        if ($jumlah > 0) {
            DB::afterCommit(fn () => ProsesOutbox::dispatch());
        }

        return $jumlah;
    }

    /** Konfigurasi jenis; dibuat dari JenisBawaan bila belum ada di DB (instalasi lama / test). */
    public function jenis(string $kode): ?NotifikasiJenis
    {
        if (isset($this->jenis[$kode])) {
            return $this->jenis[$kode];
        }

        $jenis = NotifikasiJenis::query()->where('kode', $kode)->first();

        if ($jenis === null && isset(JenisBawaan::DAFTAR[$kode])) {
            $jenis = NotifikasiJenis::query()->create(self::atributBawaan($kode));
        }

        return $jenis === null ? null : ($this->jenis[$kode] = $jenis);
    }

    public function lupakanCache(): void
    {
        $this->jenis = [];
    }

    /** @return array<string, mixed> */
    public static function atributBawaan(string $kode): array
    {
        $d = JenisBawaan::DAFTAR[$kode];

        return ['kode' => $kode, 'nama' => $d['nama'], 'deskripsi' => $d['deskripsi'], 'penerima' => $d['penerima'], 'aktif' => $d['aktif'],
            'kanal' => $d['kanal'], 'prioritas' => $d['prioritas'], 'templat' => $d['templat'], 'bundel_menit' => $d['bundel_menit']];
    }

    private function tujuan(KanalNotifikasi $kanal, Penerima $p): ?string
    {
        return match ($kanal) {
            KanalNotifikasi::InApp => $p->userId !== null ? (string) $p->userId : null,
            KanalNotifikasi::WhatsApp => Telepon::normalisasi($p->phone),
            KanalNotifikasi::Push => $p->userId !== null && PushSubscription::query()->where('user_id', $p->userId)->exists() ? (string) $p->userId : null,
            KanalNotifikasi::Email => $p->email !== null && filter_var($p->email, FILTER_VALIDATE_EMAIL) ? $p->email : null,
            KanalNotifikasi::Api => Telepon::normalisasi($p->phone) ?? ($p->email !== null && filter_var($p->email, FILTER_VALIDATE_EMAIL) ? $p->email : null),
        };
    }

    /**
     * @param  array<string, scalar|null>  $data
     * @param  array<string, mixed>  $opsi
     */
    private function antrekan(NotifikasiJenis $jenis, KanalNotifikasi $kanal, string $tujuan, Penerima $p, string $isi, array $data,
        PrioritasNotifikasi $prioritas, array $opsi): int
    {
        $kunciUnik = isset($opsi['kunci']) ? hash('sha256', "{$jenis->kode}|{$opsi['kunci']}|{$kanal->value}|{$tujuan}") : null;

        if ($kunciUnik !== null && NotifikasiOutbox::query()->where('kunci_unik', $kunciUnik)->exists()) {
            return 0;
        }

        $sekarang = now();
        $jadwal = $sekarang->copy();
        $bundelKunci = null;

        if ($jenis->bundel_menit !== null && isset($opsi['bundel'])) {
            $bundelKunci = hash('sha256', "{$jenis->kode}|{$opsi['bundel']}|{$kanal->value}|{$tujuan}");
            $terbuka = NotifikasiOutbox::query()->where('bundel_kunci', $bundelKunci)->where('status', StatusOutbox::Menunggu->value)->lockForUpdate()->first();

            if ($terbuka !== null) {
                $terbuka->forceFill(['isi' => $terbuka->isi."\n".trim((string) ($data['baris'] ?? ''))])->save();

                return 1;
            }

            $jadwal = $sekarang->copy()->addMinutes($jenis->bundel_menit);
        }

        $atribut = [
            'jenis' => $jenis->kode, 'kanal' => $kanal, 'jalur' => $opsi['jalur'] ?? 'broadcast', 'tujuan' => $tujuan,
            'tujuan_user_id' => in_array($kanal, [KanalNotifikasi::InApp, KanalNotifikasi::Push], true) ? (int) $tujuan : $p->userId,
            'penerima_nama' => $p->nama !== null ? mb_substr($p->nama, 0, 150) : null, 'subjek' => $opsi['subjek'] ?? $jenis->nama, 'isi' => $isi,
            'tautan' => $opsi['tautan'] ?? null, 'prioritas' => $prioritas, 'status' => StatusOutbox::Menunggu, 'percobaan' => 0,
            'jadwal_kirim' => $jadwal, 'mode_uji' => false, 'ditunda_jam_tenang' => false, 'kunci_unik' => $kunciUnik, 'bundel_kunci' => $bundelKunci,
            'sumber_type' => isset($opsi['sumber']) ? $opsi['sumber']->getMorphClass() : null,
            'sumber_id' => isset($opsi['sumber']) ? $opsi['sumber']->getKey() : null,
            'created_by' => ActorContext::current()?->userId,
        ];

        if ($kanal === KanalNotifikasi::WhatsApp && (bool) pengaturan('notifikasi.wa_mode_uji', false)) {
            $atribut = $this->modeUji($jenis->kode, $atribut);
        }

        if ($prioritas === PrioritasNotifikasi::Normal && $kanal !== KanalNotifikasi::InApp && JamTenang::berlaku($jadwal)) {
            $atribut['jadwal_kirim'] = JamTenang::berakhir($jadwal);
            $atribut['ditunda_jam_tenang'] = true;
        }

        NotifikasiOutbox::query()->create($atribut);

        return 1;
    }

    /**
     * Mode Uji WhatsApp (SPEC §10.2): alihkan ke nomor uji; contoh ke-(N+1) dst. per jenis per hari dilewati.
     *
     * @param  array<string, mixed>  $atribut
     * @return array<string, mixed>
     */
    private function modeUji(string $kode, array $atribut): array
    {
        $nomorUji = Telepon::normalisasi((string) pengaturan('notifikasi.wa_nomor_uji', ''));
        $batas = max(1, (int) pengaturan('notifikasi.wa_contoh_per_hari', 3));
        $terpakai = NotifikasiOutbox::query()->where('jenis', $kode)->where('kanal', KanalNotifikasi::WhatsApp->value)->where('mode_uji', true)
            ->where('status', '!=', StatusOutbox::Dilewati->value)->whereDate('created_at', today())->count();

        $atribut['mode_uji'] = true;
        $atribut['tujuan_asli'] = Masker::phone((string) $atribut['tujuan']);
        $atribut['isi'] = '[UJI] '.$atribut['isi'];

        if ($nomorUji === null) {
            return [...$atribut, 'tujuan' => '-', 'status' => StatusOutbox::Dilewati, 'error' => 'Mode uji aktif tetapi nomor uji belum diisi.'];
        }

        $atribut['tujuan'] = $nomorUji;

        return $terpakai >= $batas
            ? [...$atribut, 'status' => StatusOutbox::Dilewati, 'error' => "Batas {$batas} contoh mode uji per jenis per hari tercapai."]
            : $atribut;
    }
}
