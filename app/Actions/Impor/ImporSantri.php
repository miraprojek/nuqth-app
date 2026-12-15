<?php

namespace App\Actions\Impor;

use App\Actions\Santri\AturanSantri;
use App\Agent\Actor;
use App\Enums\HubunganWali;
use App\Enums\JenisImpor;
use App\Enums\StatusKelasSantri;
use App\Enums\StatusSantri;
use App\Models\Kelas;
use App\Models\KelasSantri;
use App\Models\Santri;
use App\Models\Wali;
use App\Support\Nik;
use App\Support\Telepon;
use Illuminate\Support\Arr;

/**
 * Impor santri + wali ayah/ibu/wali dari template (SPEC §6.1 Pusat Impor).
 * NIS yang sudah ada di unit dilewati; wali dengan HP sama (kakak-adik) digabung. R2.
 */
final class ImporSantri extends ImporAction
{
    use AturanSantri;

    /** @var array<string, string> kolom wali di template → hubungan */
    private const WALI = ['ayah' => 'ayah', 'ibu' => 'ibu', 'wali' => 'wali'];

    public function title(): string
    {
        return 'Impor data '.mb_strtolower(istilah('santri'));
    }

    protected function jenis(): JenisImpor
    {
        return JenisImpor::Santri;
    }

    protected function izinData(): array
    {
        return ['santri.create', 'wali.create'];
    }

    protected function bolehKolomRahasia(Actor $actor, array $baris): bool
    {
        foreach ($baris as $b) {
            if (is_array($b) && self::teks($b['nik'] ?? null) !== null) {
                return $actor->can('santri.lihat_nik');
            }
        }

        return true;
    }

    protected function periksa(array $baris, int $unitId, Actor $actor): array
    {
        $rows = array_map(fn (array $b): array => $this->siapkan($b, $unitId), $baris);

        $nisAda = array_flip(Santri::query()->withoutGlobalScopes()->where('unit_id', $unitId)
            ->whereIn('nis', array_filter(array_column($rows, 'nis')))->pluck('nis')->all());
        $nisnAda = array_flip(Santri::query()->withoutGlobalScopes()
            ->whereIn('nisn', array_filter(array_column($rows, 'nisn')))->pluck('nisn')->all());
        $nikAda = array_flip(Santri::query()->withoutGlobalScopes()
            ->whereIn('nik_hash', array_filter(array_map(fn (array $r): ?string => Nik::hash($r['nik'] ?? null), $rows)))->pluck('nik_hash')->all());

        $kelas = Kelas::query()->withoutGlobalScopes()->whereNull('kelas.deleted_at')
            ->where('kelas.unit_id', $unitId)
            ->whereHas('tahunAjaran', fn ($q) => $q->withoutGlobalScopes()->where('is_aktif', true))
            ->get()->keyBy(fn (Kelas $k): string => mb_strtolower($k->nama));
        $sisa = $kelas->mapWithKeys(fn (Kelas $k): array => [$k->id => $k->kapasitas - $k->jumlahAnggotaAktif()])->all();

        $aturan = Arr::except($this->aturanSantri($unitId, null, cekUnikDb: false), ['unit_id', 'foto', 'catatan_kesehatan_terbatas']);
        $lihat = ['nis' => [], 'nisn' => [], 'nik' => []];
        $laporan = [];

        foreach ($rows as $i => $r) {
            $nomor = (int) ($baris[$i]['_baris'] ?? $i + 2);
            $label = trim(($r['nis'] ?? '?').' — '.($r['nama'] ?? '(tanpa nama)'));
            $pesan = $this->validasiBaris($r, $aturan);

            foreach (self::WALI as $kunci => $hubungan) {
                $hp = $r["hp_{$kunci}"] ?? null;

                if ($hp !== null && ! preg_match(Telepon::POLA, (string) $hp)) {
                    $pesan[] = 'HP '.ucfirst($kunci).' tidak valid.';
                }

                if ($hp !== null && ($r["nama_{$kunci}"] ?? null) === null) {
                    $pesan[] = 'Nama '.ucfirst($kunci).' wajib diisi bila HP diisi.';
                }
            }

            $nis = $r['nis'] ?? null;

            if ($pesan === [] && isset($nisAda[$nis])) {
                $laporan[] = self::entri($nomor, self::DILEWATI, $label, ['NIS sudah terdaftar di unit ini.']);

                continue;
            }

            if ($nis !== null && isset($lihat['nis'][$nis])) {
                $pesan[] = "NIS sama dengan baris {$lihat['nis'][$nis]}.";
            }

            if (($r['nisn'] ?? null) !== null) {
                if (isset($nisnAda[$r['nisn']])) {
                    $pesan[] = 'NISN sudah terdaftar.';
                } elseif (isset($lihat['nisn'][$r['nisn']])) {
                    $pesan[] = "NISN sama dengan baris {$lihat['nisn'][$r['nisn']]}.";
                }
            }

            $nikHash = Nik::hash($r['nik'] ?? null);

            if ($nikHash !== null) {
                if (isset($nikAda[$nikHash])) {
                    $pesan[] = 'NIK sudah terdaftar.';
                } elseif (isset($lihat['nik'][$nikHash])) {
                    $pesan[] = "NIK sama dengan baris {$lihat['nik'][$nikHash]}.";
                }
            }

            $kelasId = null;

            if (($r['kelas'] ?? null) !== null) {
                $k = $kelas[mb_strtolower((string) $r['kelas'])] ?? null;

                if ($k === null) {
                    $pesan[] = "Kelas \"{$r['kelas']}\" tidak ada di tahun ajaran aktif unit ini.";
                } elseif ($pesan === [] && $sisa[$k->id] <= 0) {
                    $pesan[] = "Kelas {$k->nama} penuh (kapasitas {$k->kapasitas}).";
                } else {
                    $kelasId = $k->id;
                }
            }

            $lihat['nis'][$nis] ??= $nomor;

            if (($r['nisn'] ?? null) !== null) {
                $lihat['nisn'][$r['nisn']] ??= $nomor;
            }

            if ($nikHash !== null) {
                $lihat['nik'][$nikHash] ??= $nomor;
            }

            if ($pesan !== []) {
                $laporan[] = self::entri($nomor, self::GALAT, $label, array_values(array_unique($pesan)));

                continue;
            }

            if ($kelasId !== null) {
                $sisa[$kelasId]--;
            }

            $laporan[] = self::entri($nomor, self::VALID, $label, [], [...$r, 'kelas_id' => $kelasId, 'tahun_ajaran_id' => $kelasId === null ? null : $kelas->firstWhere('id', $kelasId)?->tahun_ajaran_id]);
        }

        return $laporan;
    }

    protected function simpan(array $data, int $unitId, Actor $actor): array
    {
        $hpWali = array_values(array_filter(array_merge(...array_map(
            fn (array $r): array => [$r['hp_ayah'] ?? null, $r['hp_ibu'] ?? null, $r['hp_wali'] ?? null],
            $data,
        ))));

        /** @var array<string, Wali> $waliPerHp */
        $waliPerHp = Wali::query()->withoutGlobalScopes()->whereNull('deleted_at')->whereIn('phone', $hpWali)
            ->orderBy('id')->get()->unique('phone')->keyBy('phone')->all();

        $hari = now()->toDateString();
        $ids = [];

        foreach ($data as $r) {
            $tanggalMasuk = $r['tanggal_masuk'] ?? $hari;

            $santri = Santri::query()->create([
                ...Arr::only($r, ['nis', 'nisn', 'nik', 'nama', 'jk', 'tempat_lahir', 'tanggal_lahir', 'anak_ke', 'alamat',
                    'desa', 'kecamatan', 'kabupaten', 'provinsi', 'kode_pos', 'asal_sekolah']),
                'unit_id' => $unitId,
                'status' => StatusSantri::Aktif,
                'tanggal_masuk' => $tanggalMasuk,
                'kelas_id' => $r['kelas_id'],
            ]);

            if ($r['kelas_id'] !== null) {
                KelasSantri::query()->create([
                    'kelas_id' => $r['kelas_id'],
                    'santri_id' => $santri->id,
                    'tahun_ajaran_id' => $r['tahun_ajaran_id'],
                    'status' => StatusKelasSantri::Aktif,
                    'mulai' => $tanggalMasuk,
                ]);
            }

            $pivot = [];

            foreach (self::WALI as $kunci => $hubungan) {
                $nama = $r["nama_{$kunci}"] ?? null;

                if ($nama === null) {
                    continue;
                }

                $hp = $r["hp_{$kunci}"] ?? null;
                $wali = $hp !== null ? ($waliPerHp[$hp] ?? null) : null;

                if ($wali === null) {
                    $wali = Wali::query()->create([
                        'nama' => $nama,
                        'hubungan' => HubunganWali::from($hubungan),
                        'phone' => $hp,
                        'pekerjaan' => $r["pekerjaan_{$kunci}"] ?? null,
                    ]);

                    if ($hp !== null) {
                        $waliPerHp[$hp] = $wali;
                    }
                }

                $pivot[$wali->id] = ['hubungan' => $hubungan, 'is_utama' => $pivot === [], 'boleh_terima_notif' => true];
            }

            if ($pivot !== []) {
                $santri->wali()->attach($pivot);
            }

            $ids[] = $santri->id;
        }

        return $ids;
    }

    /**
     * @param  array<string, mixed>  $b
     * @return array<string, mixed>
     */
    private function siapkan(array $b, int $unitId): array
    {
        $r = [];

        foreach ($b as $kunci => $nilai) {
            if ($kunci !== '_baris') {
                $r[$kunci] = self::teks($nilai);
            }
        }

        $r = $this->normalkanSantri($r);
        $r['jk'] = match (mb_strtolower((string) ($r['jk'] ?? ''))) {
            'l', 'laki-laki', 'laki laki', 'putra' => 'L',
            'p', 'perempuan', 'putri' => 'P',
            default => $r['jk'] ?? null,
        };

        foreach (['hp_ayah', 'hp_ibu', 'hp_wali'] as $hp) {
            $r[$hp] = Telepon::untukValidasi($r[$hp] ?? null);
        }

        $r['unit_id'] = $unitId;

        return $r;
    }
}
