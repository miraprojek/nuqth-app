<?php

namespace App\Actions\Ai;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Integrations\Ai\AiGateway;
use App\Integrations\Ai\PermintaanAi;
use App\Models\User;
use App\Support\Pemandu\PetaFitur;
use Illuminate\Support\Str;

/**
 * AI Agent Pemandu (Fase 12, D-130): menjawab "di mana / bagaimana" memakai aplikasi. R0 — tidak pernah mengubah data.
 *
 * - Grounding: PetaFitur (HANYA halaman yang boleh dibuka pengguna) + teks Panduan & Contoh. Konteks halaman aktif
 *   ditentukan server (kelas halaman terenkripsi di view), bukan teks bebas dari klien.
 * - Model menandai tombol `[AKSI:buka:kunci]` / `[AKSI:tur:kunci]`; server hanya mengubah kunci yang ADA di peta pengguna
 *   menjadi tombol dengan URL buatan server. Kunci/URL lain dibuang.
 * - Permintaan operasional (catat, terbitkan, hapus, ubah pengaturan…) tidak dieksekusi: dijelaskan tingkat risikonya
 *   (R1 → pandu ke halaman; R2 → perlu persetujuan; R3 → hanya manusia berwenang lewat layar resmi).
 * - Gateway mati/kuota habis/luring → cadangan lokal "Mungkin ini yang Anda cari" dengan tombol yang sama.
 *
 * Input: pertanyaan, zona (admin|portal), halaman? (judul halaman aktif, dari server)
 * Data: teks, tombol[{jenis, label, url, kunci, judul}], sumber (ai|lokal), risiko?
 */
final class TanyaPemandu extends Action
{
    /** Kata kerja operasional → tingkat risiko indikatif (hanya untuk penjelasan; tidak ada eksekusi). */
    private const NIAT = [
        'R3' => ['hapus permanen', 'hapus data', 'pengaturan', 'token', 'jurnal umum', 'tutup buku', 'kata sandi orang', 'void'],
        'R2' => ['terbitkan', 'siarkan', 'broadcast', 'verifikasi pembayaran', 'setujui', 'kirim ke semua', 'massal', 'luluskan'],
        'R1' => ['catat', 'input', 'isi', 'tambah', 'buat', 'ubah', 'simpan', 'absen', 'kirim'],
    ];

    public function __construct(private readonly AiGateway $gateway) {}

    public function risk(): Risk
    {
        return Risk::R0;
    }

    public function title(): string
    {
        return 'Tanya Pemandu AI';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return $actor->userId !== null && ! $actor->isAgent();
    }

    public function rules(array $input): array
    {
        return [
            'pertanyaan' => ['required', 'string', 'min:3', 'max:500'],
            'zona' => ['required', 'in:admin,portal'],
            'halaman' => ['nullable', 'string', 'max:120'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        /** @var User $user */
        $user = User::query()->findOrFail($actor->userId);
        $pertanyaan = trim((string) $input['pertanyaan']);
        $peta = PetaFitur::untuk($user, (string) $input['zona']);
        $cocok = PetaFitur::cari($peta, $pertanyaan);
        $risiko = self::niat($pertanyaan);

        $jawab = $this->gateway->obrolan(new PermintaanAi(
            fitur: 'pemandu',
            sistem: $this->sistem($cocok, (string) ($input['halaman'] ?? ''), $risiko, (string) $input['zona']),
            pesan: [['peran' => 'user', 'isi' => $pertanyaan]],
            userId: $user->id,
            namaDisamarkan: [$user->name],
            maksToken: 450,
        ));

        $sumber = $jawab->ok() && trim($jawab->teks) !== '' ? 'ai' : 'lokal';
        $teks = $sumber === 'ai' ? $jawab->teks : $this->cadangan($cocok, $jawab->status, $jawab->teks);
        [$teks, $tombol] = self::tombol($teks, $peta, $sumber === 'lokal' ? array_slice($cocok, 0, 3) : []);

        if ($risiko !== null) {
            $teks = trim($teks."\n\n".self::catatanRisiko($risiko, $user));
        }

        return ActionResult::ok(data: ['teks' => $teks, 'tombol' => $tombol, 'sumber' => $sumber, 'risiko' => $risiko]);
    }

    /**
     * Ubah penanda [AKSI:jenis:kunci] menjadi tombol — HANYA kunci di peta pengguna. Penanda & tautan mentah dibuang.
     *
     * @param  list<array{kunci: string, judul: string, url: string, grup: string, ringkasan: string}>  $peta
     * @param  list<array<string, mixed>>  $tambahan  fitur cadangan lokal
     * @return array{0: string, 1: list<array{jenis: string, label: string, url: string, kunci: string, judul: string}>}
     */
    public static function tombol(string $teks, array $peta, array $tambahan = []): array
    {
        $indeks = [];
        foreach ($peta as $f) {
            $indeks[$f['kunci']] = $f;
        }

        $tombol = [];
        $tambah = function (string $jenis, string $kunci) use (&$tombol, $indeks): void {
            $f = $indeks[$kunci] ?? null;
            if ($f === null || isset($tombol[$jenis.':'.$kunci])) {
                return;
            }
            $tombol[$jenis.':'.$kunci] = [
                'jenis' => $jenis,
                'label' => $jenis === 'tur' ? 'Tunjukkan di Layar' : 'Buka '.$f['judul'],
                'url' => $f['url'],
                'kunci' => $kunci,
                'judul' => $f['judul'],
            ];
        };

        preg_match_all('/\[AKSI:(buka|tur):([a-z0-9_.:-]{1,80})\]/i', $teks, $m, PREG_SET_ORDER);
        foreach ($m as $aksi) {
            $tambah(strtolower($aksi[1]), $aksi[2]);
        }
        foreach ($tambahan as $f) {
            $tambah('buka', (string) $f['kunci']);
            $tambah('tur', (string) $f['kunci']);
        }

        // Buang penanda aksi apa pun & tautan mentah dari model (URL hanya dari server).
        $bersih = preg_replace(['/\[AKSI:[^\]]*\]/i', '~https?://\S+~i'], ['', '[tautan dihapus]'], $teks) ?? '';

        return [trim(preg_replace('/[ \t]+\n/', "\n", $bersih) ?? ''), array_values(array_slice($tombol, 0, 6))];
    }

    public static function niat(string $pertanyaan): ?string
    {
        $p = ' '.mb_strtolower($pertanyaan).' ';

        foreach (self::NIAT as $risiko => $frasa) {
            foreach ($frasa as $f) {
                if (str_contains($p, ' '.$f)) {
                    return $risiko;
                }
            }
        }

        return null;
    }

    private static function catatanRisiko(string $risiko, User $user): string
    {
        return match ($risiko) {
            'R3' => 'Catatan: tindakan ini termasuk tingkat R3 (hanya manusia berwenang). Pemandu tidak dapat menjalankannya; '
                .'lakukan sendiri lewat halaman resmi bila Anda berwenang, atau hubungi admin pondok.',
            'R2' => 'Catatan: tindakan ini termasuk R2 (butuh persetujuan). Pemandu tidak menjalankannya. Siapkan di halaman terkait; '
                .($user->can('agent.setujui') ? 'pengajuan dari AI agent dapat Anda tinjau di Antrean Persetujuan.' : 'penanggung jawab akan meninjau dan menyetujuinya.'),
            default => 'Catatan: Pemandu hanya menunjukkan caranya, tidak mengisi data untuk Anda. Ikuti langkah di halaman terkait.',
        };
    }

    /** @param  list<array<string, mixed>>  $cocok */
    private function sistem(array $cocok, string $halaman, ?string $risiko, string $zona): string
    {
        $pondok = (string) pengaturan('pondok.nama', 'pondok pesantren');
        $daftar = $cocok === []
            ? '(tidak ada fitur yang cocok)'
            : implode("\n", array_map(fn (array $f): string => "- [{$f['kunci']}] {$f['judul']} — ".Str::limit((string) ($f['ringkasan'] ?: $f['grup']), 220), $cocok));

        return "Anda Pemandu aplikasi NUQTH {$pondok} ({$zona}). Tugas: menjelaskan DI MANA dan BAGAIMANA memakai fitur, ringkas "
            .'(maks. 110 kata), Bahasa Indonesia santun. HANYA rujuk fitur di daftar berikut (sudah sesuai izin pengguna); '
            .'jangan menyebut menu lain, jangan menulis URL. Tambahkan penanda [AKSI:buka:kunci] untuk membuka halaman dan '
            .'[AKSI:tur:kunci] untuk menunjukkan letaknya. Anda TIDAK menjalankan tindakan apa pun dan tidak mengarang data.'
            .($risiko !== null ? " Permintaan ini bersifat operasional (indikasi {$risiko}): jelaskan langkahnya saja." : '')
            .($halaman !== '' ? "\nHalaman aktif pengguna: {$halaman}." : '')
            ."\n\nFitur yang relevan:\n{$daftar}";
    }

    /** @param  list<array<string, mixed>>  $cocok */
    private function cadangan(array $cocok, string $status, string $pesan): string
    {
        $alasan = in_array($status, ['kuota', 'batas_laju', 'nonaktif'], true) && $pesan !== '' ? $pesan.' ' : '';

        if ($cocok === []) {
            return $alasan.'Maaf, saya belum menemukan menu yang sesuai dengan akses Anda. Coba kata lain (mis. "absen kelas", '
                .'"tagihan"), buka tab Panduan, atau mulai Tur Interaktif.';
        }

        return $alasan.'Mungkin ini yang Anda cari: '.implode(', ', array_map(fn (array $f): string => '**'.$f['judul'].'**', array_slice($cocok, 0, 3))).'.';
    }
}
