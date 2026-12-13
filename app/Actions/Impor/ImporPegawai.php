<?php

namespace App\Actions\Impor;

use App\Actions\Kepegawaian\AturanPegawai;
use App\Agent\Actor;
use App\Enums\JenisImpor;
use App\Enums\JenisPegawai;
use App\Models\Pegawai;
use App\Models\User;
use App\Support\AksesAkun;
use App\Support\Telepon;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Impor ustadz & tendik beserta akunnya (SPEC §6.1 Pusat Impor). Email yang sudah terdaftar dilewati.
 *
 * Sandi awal (D-025): satu hash dari rahasia acak per batch yang langsung dibuang — tidak ada yang
 * mengetahuinya, akun wajib ganti sandi, dan admin membagikan akses lewat "Reset sandi".
 * Alasan: bcrypt per baris membuat 500 baris jauh melebihi 30 detik. R2.
 */
final class ImporPegawai extends ImporAction
{
    use AturanPegawai;

    public function title(): string
    {
        return 'Impor data ustadz & tendik';
    }

    protected function jenis(): JenisImpor
    {
        return JenisImpor::Pegawai;
    }

    protected function izinData(): array
    {
        return ['pegawai.create'];
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input)
            && AksesAkun::bolehBeriPeran($actor, 'ustadz')
            && AksesAkun::bolehBeriPeran($actor, 'tendik');
    }

    protected function periksa(array $baris, int $unitId, Actor $actor): array
    {
        $rows = array_map(function (array $b): array {
            $r = [];

            foreach (Arr::except($b, '_baris') as $k => $v) {
                $r[$k] = self::teks($v);
            }

            $r = $this->normalkanPegawai($r);
            $r['email'] = isset($r['email']) ? mb_strtolower((string) $r['email']) : null;
            $r['phone'] = Telepon::untukValidasi($r['phone'] ?? null);
            $r['jenis'] = isset($r['jenis']) ? mb_strtolower((string) $r['jenis']) : null;
            $r['status_kepegawaian'] = isset($r['status_kepegawaian']) ? str_replace(' ', '_', mb_strtolower((string) $r['status_kepegawaian'])) : null;
            $r['jk'] = isset($r['jk']) ? mb_strtoupper(mb_substr((string) $r['jk'], 0, 1)) : null;

            return $r;
        }, $baris);

        $emailAda = array_flip(User::withTrashed()->whereIn('email', array_filter(array_column($rows, 'email')))->pluck('email')->all());
        $hpAda = array_flip(User::withTrashed()->whereIn('phone', array_filter(array_column($rows, 'phone')))->pluck('phone')->all());
        $niyAda = array_flip(Pegawai::withoutGlobalScopes()->whereIn('niy', array_filter(array_column($rows, 'niy')))->pluck('niy')->all());
        $nuptkAda = array_flip(Pegawai::withoutGlobalScopes()->whereIn('nuptk', array_filter(array_column($rows, 'nuptk')))->pluck('nuptk')->all());

        $aturan = [
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:150'],
            'phone' => ['nullable', 'string', 'regex:'.Telepon::POLA],
            ...Arr::only($this->aturanPegawai(null, cekUnikDb: false), [
                'niy', 'nuptk', 'jenis', 'status_kepegawaian', 'tmt', 'jk', 'tempat_lahir', 'tanggal_lahir', 'pendidikan_terakhir', 'alamat',
            ]),
        ];

        $lihat = ['email' => [], 'phone' => [], 'niy' => [], 'nuptk' => []];
        $laporan = [];

        foreach ($rows as $i => $r) {
            $nomor = (int) ($baris[$i]['_baris'] ?? $i + 2);
            $label = trim(($r['name'] ?? '(tanpa nama)').' — '.($r['email'] ?? '?'));
            $pesan = $this->validasiBaris($r, $aturan);

            if ($pesan === [] && isset($emailAda[$r['email']])) {
                $laporan[] = self::entri($nomor, self::DILEWATI, $label, ['Email sudah terdaftar.']);

                continue;
            }

            foreach (['email' => [], 'phone' => $hpAda, 'niy' => $niyAda, 'nuptk' => $nuptkAda] as $kolom => $ada) {
                $nilai = $r[$kolom] ?? null;

                if ($nilai === null) {
                    continue;
                }

                if (isset($ada[$nilai])) {
                    $pesan[] = strtoupper($kolom === 'phone' ? 'HP' : $kolom).' sudah terdaftar.';
                } elseif (isset($lihat[$kolom][$nilai])) {
                    $pesan[] = strtoupper($kolom === 'phone' ? 'HP' : $kolom)." sama dengan baris {$lihat[$kolom][$nilai]}.";
                }

                $lihat[$kolom][$nilai] ??= $nomor;
            }

            $laporan[] = $pesan === []
                ? self::entri($nomor, self::VALID, $label, [], $r)
                : self::entri($nomor, self::GALAT, $label, array_values(array_unique($pesan)));
        }

        return $laporan;
    }

    protected function simpan(array $data, int $unitId, Actor $actor): array
    {
        $sandi = Hash::make(Str::password(40)); // D-025: rahasia dibuang, tidak pernah ditampilkan
        $ids = [];

        foreach ($data as $r) {
            $user = User::query()->create([
                'name' => $r['name'],
                'email' => $r['email'],
                'phone' => $r['phone'] ?? null,
                'password' => $sandi,
                'status' => User::STATUS_AKTIF,
                'wajib_ganti_sandi' => true,
            ]);

            $user->assignRole(JenisPegawai::from((string) $r['jenis']) === JenisPegawai::Ustadz ? 'ustadz' : 'tendik');
            $user->units()->attach($unitId);

            $pegawai = Pegawai::query()->create([
                ...Arr::only($r, ['niy', 'nuptk', 'jenis', 'status_kepegawaian', 'tmt', 'jk', 'tempat_lahir', 'tanggal_lahir', 'pendidikan_terakhir', 'alamat']),
                'user_id' => $user->id,
                'unit_id' => $unitId,
                'is_aktif' => true,
            ]);

            $ids[] = $pegawai->id;
        }

        return $ids;
    }
}
