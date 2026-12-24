<?php

namespace App\Queries\Surat;

use App\Enums\JenisSurat;
use App\Enums\StatusLayanan;
use App\Enums\StatusPenugasan;
use App\Models\MasaKhidmat;
use App\Models\Pegawai;
use App\Models\PenugasanPengurus;
use App\Models\Santri;
use App\Models\SuratKeluar;
use App\Queries\Organisasi\SusunanPengurus;
use App\Support\Dokumen\NomorPegawai;
use App\Support\Surat\IsiSurat;
use App\Support\Surat\ProfilSurat;
use App\Support\Surat\RedaksiSurat;
use App\Support\Surat\TanggalSurat;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

/**
 * Isi lengkap satu surat resmi (D-227). Dipakai pratinjau, sidik ajuan, dan pembekuan; surat sah TIDAK boleh disusun ulang, baca `data`.
 * Nama pengurus hanya dari `SusunanPengurus` dan Lampiran SK yang sudah sah.
 */
final class DataSurat
{
    public function __construct(private readonly SusunanPengurus $susunan) {}

    /** @return array<string, mixed> */
    public function susun(SuratKeluar $s): array
    {
        $profil = ProfilSurat::untuk($s->unit_id);
        $dasar = [
            'jenis' => $s->jenis_surat->value, 'kop' => ProfilSurat::kop($profil), 'tanggal' => TanggalSurat::ganda($s->tanggal, $s->koreksi_hijriah), 'perihal' => $s->perihal, 'tujuan' => $s->tujuan,
            'penandatangan' => ['pegawai_id' => $s->penandatangan_pegawai_id, 'nama' => (string) $s->penandatangan_nama, 'jabatan' => (string) $s->penandatangan_jabatan, 'nomor' => (string) $s->penandatangan_nomor,
                'sebutan' => ProfilSurat::sebutan((string) $s->penandatangan_jabatan, $profil['lembaga'])],
        ];

        return [...$dasar, 'isi' => match ($s->jenis_surat) {
            JenisSurat::SkPengurus => $this->sk($s, $dasar),
            JenisSurat::Spa => $this->spa($s, $dasar),
            JenisSurat::Tugas => $this->tugas($s, $dasar),
            default => $this->keterangan($s, $dasar),
        }];
    }

    /**
     * Hal yang harus dilengkapi sebelum surat diajukan.
     *
     * @param  array<string, mixed>  $d
     * @return list<string>
     */
    public static function kekurangan(array $d): array
    {
        $isi = $d['isi'];
        $teks = implode(' ', array_filter(Arr::flatten($isi), is_string(...)));
        preg_match_all('/\{[a-z_]+\}/', $teks, $m);

        return array_values(array_filter([
            $d['penandatangan']['nama'] === '' ? 'Penandatangan belum diisi.' : null,
            $d['kop']['kota'] === '' ? 'Kota penerbit belum diisi di Kop & Nomor Surat.' : null,
            $m[0] === [] ? null : 'Penanda belum terisi: '.implode(', ', array_unique($m[0])).'.',
            match (JenisSurat::from($d['jenis'])) {
                JenisSurat::SkPengurus => $isi['hitung']['terisi'] === 0 ? 'Belum ada pengurus yang bisa dicantumkan di Lampiran.' : null,
                JenisSurat::Spa => $isi['penerima']['amanah'] === '' ? 'Penerima tidak lagi memegang jabatan di SK yang sah.' : null,
                JenisSurat::Tugas => $isi['pegawai'] === [] ? 'Belum ada pegawai yang ditugaskan.' : null,
                default => $isi['subjek'] === [] ? 'Pilih pegawai atau '.mb_strtolower(istilah('santri')).' yang diterangkan.' : null,
            },
        ]));
    }

    /**
     * Baris Lampiran dari semua SK sah satu masa khidmat, selain surat yang dikecualikan.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public static function lampiranSah(int $masaId, ?int $kecualiId = null): Collection
    {
        return SuratKeluar::query()->withoutGlobalScope('unit')->where('jenis_surat', JenisSurat::SkPengurus->value)->where('status', StatusLayanan::Disahkan->value)->where('masa_khidmat_id', $masaId)
            ->when($kecualiId !== null, fn ($q) => $q->whereKeyNot($kecualiId))->orderBy('id')->get()
            ->flatMap(fn (SuratKeluar $s): array => $s->data['isi']['lampiran'] ?? [])->filter(fn (array $b): bool => $b['penugasan_id'] !== null)->unique('penugasan_id')->values();
    }

    /**
     * @param  array<string, mixed>  $d
     * @return array<string, mixed>
     */
    private function sk(SuratKeluar $s, array $d): array
    {
        $masa = $s->masa ?? throw new \LogicException("SK {$s->id} tanpa masa khidmat.");
        $r = $s->isi_json ?? [];
        $susulan = $s->induk_id !== null;
        $sudah = $susulan ? self::lampiranSah($masa->id, $s->menggantikan_id)->pluck('penugasan_id')->all() : [];
        // SK susulan hanya memuat penugasan yang belum tercakup SK sah; posisi kosong sudah tercatat di SK induknya.
        $lampiran = $this->susunan->untuk($masa)->reject(fn (array $b): bool => $susulan && ($b['kosong'] || in_array($b['penugasan_id'], $sudah, true)))->values()
            ->map(fn (array $b, int $i): array => ['no' => $i + 1, ...Arr::only($b, ['divisi', 'jabatan', 'nama', 'keterangan', 'kosong', 'utama', 'penugasan_id', 'pegawai_id'])]);
        $peta = [...self::umum($d), ...self::masa($masa, $s->koreksi_hijriah), '{tanggal_rapat}' => blank($r['tanggal_rapat'] ?? null) ? '' : TanggalSurat::teks($r['tanggal_rapat'], $s->koreksi_hijriah)];

        return [
            ...array_map(fn (string $k): array => self::isiDaftar($r[$k] ?? [], $peta), ['menimbang' => 'menimbang', 'mengingat' => 'mengingat', 'memperhatikan' => 'memperhatikan', 'diktum' => 'diktum', 'tembusan' => 'tembusan']),
            'tentang' => self::render($s->perihal, $peta), 'masa' => $masa->nama, 'susulan' => $susulan, 'nomor_induk' => $susulan ? $s->induk?->nomor : null,
            'lampiran' => $lampiran->all(), 'hitung' => ['posisi' => $lampiran->count(), 'terisi' => $lampiran->where('kosong', false)->count(), 'kosong' => $lampiran->where('kosong', true)->count()],
        ];
    }

    /**
     * @param  array<string, mixed>  $d
     * @return array<string, mixed>
     */
    private function spa(SuratKeluar $s, array $d): array
    {
        $masa = $s->masa ?? throw new \LogicException("SPA {$s->id} tanpa masa khidmat.");
        $r = $s->isi_json ?? [];
        $aktif = PenugasanPengurus::query()->withoutGlobalScope('unit')->where('masa_khidmat_id', $masa->id)->where('pegawai_id', $s->pegawai_id)->where('status', StatusPenugasan::Aktif->value)->pluck('id')->all();
        $jabatan = self::lampiranSah($masa->id)->where('pegawai_id', $s->pegawai_id)->filter(fn (array $b): bool => in_array($b['penugasan_id'], $aktif, true))->sortByDesc('utama')->values();
        $lain = $jabatan->skip(1)->pluck('jabatan');
        $amanah = $jabatan->isEmpty() ? '' : $jabatan[0]['jabatan'].($lain->isEmpty() ? '' : ' (merangkap '.$lain->join(', ', ' dan ').')');
        $hari = (int) ($r['tenggat_hari'] ?? RedaksiSurat::TENGGAT_HARI);
        $sk = $s->induk;
        $peta = [...self::umum($d), ...self::masa($masa, $s->koreksi_hijriah), '{amanah}' => $amanah, '{tenggat_hari}' => (string) $hari, '{tenggat}' => TanggalSurat::teks($s->tanggal->copy()->addDays($hari), $s->koreksi_hijriah)];

        return [
            'hari' => $s->tanggal->translatedFormat('l'), 'masa' => $masa->nama,
            'penerima' => ['nama' => (string) $s->pegawai?->nama(), 'asal' => (string) $s->pegawai?->asal_daerah, 'amanah' => $amanah,
                'divisi' => $jabatan->pluck('divisi')->unique()->join(', ', ' dan '), 'tempat' => $d['kop']['lembaga']],
            'sk' => ['nomor' => (string) $sk?->nomor, 'tanggal' => $sk?->data['tanggal'] ?? null, 'tentang' => (string) ($sk?->data['isi']['tentang'] ?? '')],
            'pasal' => array_map(fn (array $p): array => ['judul' => self::render($p['judul'], $peta), 'isi' => self::render($p['isi'], $peta)], $r['pasal'] ?? []),
            'saksi' => array_map(fn (array $x): array => ['nama' => (string) ($x['nama'] ?? ''), 'jabatan' => $x['jabatan']], $r['saksi'] ?? []),
        ];
    }

    /**
     * @param  array<string, mixed>  $d
     * @return array<string, mixed>
     */
    private function tugas(SuratKeluar $s, array $d): array
    {
        $r = $s->isi_json ?? [];
        $ids = array_map('intval', $r['pegawai_ids'] ?? []);
        $peta = self::umum($d);
        $waktu = fn (string $k): ?array => blank($r[$k] ?? null) ? null : TanggalSurat::ganda($r[$k], $s->koreksi_hijriah);

        return [
            'dasar' => self::render((string) ($r['dasar'] ?? ''), $peta), 'uraian' => self::render($s->isi, $peta), 'tempat' => (string) ($r['tempat'] ?? ''), 'mulai' => $waktu('mulai'), 'selesai' => $waktu('selesai'),
            'pegawai' => Pegawai::query()->withoutGlobalScope('unit')->with('user')->whereIn('id', $ids)->get()->sortBy(fn (Pegawai $p): int => (int) array_search($p->id, $ids, true))->values()
                ->map(fn (Pegawai $p): array => ['nama' => $p->nama(), 'nomor' => NomorPegawai::label($p->niy), 'jabatan' => IsiSurat::jabatan($p)])->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $d
     * @return array<string, mixed>
     */
    private function keterangan(SuratKeluar $s, array $d): array
    {
        $santri = $s->santri_id === null ? null : Santri::query()->withoutGlobalScopes()->findOrFail($s->santri_id);
        $data = match (true) {
            $s->pegawai !== null => IsiSurat::pegawai($s->pegawai),
            $santri !== null => IsiSurat::santri($santri),
            default => [],
        };
        $label = $s->pegawai !== null ? ['{nama_pegawai}' => 'Nama', '{niy}' => 'NIY/NIP', '{jabatan}' => 'Jabatan', '{unit}' => 'Unit']
            : ['{nama_santri}' => 'Nama', '{nis}' => 'NIS', '{nisn}' => 'NISN', '{ttl}' => 'Tempat, tanggal lahir', '{kelas}' => 'Kelas'];

        return [
            'subjek' => array_values(array_filter(array_map(fn (string $k, string $l): ?array => blank($data[$k] ?? null) ? null : [$l, $data[$k]], array_keys($label), $label))),
            'uraian' => self::render($s->isi, [...self::umum($d), ...$data]),
            'keperluan' => (string) ($s->isi_json['keperluan'] ?? ''),
        ];
    }

    /**
     * @param  array<string, mixed>  $d
     * @return array<string, string>
     */
    private static function umum(array $d): array
    {
        return [
            '{lembaga}' => $d['kop']['lembaga'], '{pondok}' => $d['kop']['lembaga'], '{yayasan}' => $d['kop']['yayasan'], '{kota}' => $d['kop']['kota'], '{tanggal}' => $d['tanggal']['masehi'], '{tanggal_hijriah}' => $d['tanggal']['hijriah'],
            '{penandatangan}' => $d['penandatangan']['nama'], '{jabatan_penandatangan}' => $d['penandatangan']['jabatan'], '{pejabat_lembaga}' => $d['penandatangan']['sebutan'],
        ];
    }

    /** @return array<string, string> */
    private static function masa(MasaKhidmat $m, ?int $koreksi): array
    {
        return ['{masa}' => $m->nama, '{mulai}' => TanggalSurat::teks($m->mulai_at, $koreksi), '{selesai}' => $m->selesai_at === null ? '' : TanggalSurat::teks($m->selesai_at, $koreksi)];
    }

    /**
     * Penanda tanpa nilai dibiarkan apa adanya supaya tertangkap `kekurangan()`.
     *
     * @param  array<string, string>  $peta
     */
    private static function render(string $teks, array $peta): string
    {
        return strtr($teks, array_filter($peta, fn (string $v): bool => $v !== ''));
    }

    /**
     * @param  array<array-key, string>  $daftar
     * @param  array<string, string>  $peta
     * @return list<string>
     */
    private static function isiDaftar(array $daftar, array $peta): array
    {
        return array_map(fn (string $t): string => self::render($t, $peta), array_values($daftar));
    }
}
