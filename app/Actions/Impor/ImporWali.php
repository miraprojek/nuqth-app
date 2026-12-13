<?php

namespace App\Actions\Impor;

use App\Actions\Santri\AturanWali;
use App\Agent\Actor;
use App\Enums\HubunganWali;
use App\Enums\JenisImpor;
use App\Models\Santri;
use App\Models\Wali;
use App\Support\Nik;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Impor wali santri dan hubungkan ke santri lewat NIS (SPEC §6.1 Pusat Impor).
 * Wali dengan HP yang sudah ada cukup dihubungkan; hubungan yang sudah ada dilewati. R2.
 */
final class ImporWali extends ImporAction
{
    use AturanWali;

    public function title(): string
    {
        return 'Impor data '.mb_strtolower(istilah('wali'));
    }

    protected function jenis(): JenisImpor
    {
        return JenisImpor::Wali;
    }

    protected function izinData(): array
    {
        return ['wali.create', 'wali.update'];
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
        $rows = array_map(function (array $b): array {
            $r = [];

            foreach (Arr::except($b, '_baris') as $k => $v) {
                $r[$k] = self::teks($v);
            }

            return $this->normalkanWali($r);
        }, $baris);

        $santri = Santri::query()->withoutGlobalScopes()->whereNull('deleted_at')->where('unit_id', $unitId)
            ->whereIn('nis', array_filter(array_column($rows, 'nis_santri')))->pluck('id', 'nis')->all();
        $waliPerHp = Wali::query()->withoutGlobalScopes()->whereNull('deleted_at')
            ->whereIn('phone', array_filter(array_column($rows, 'phone')))->orderBy('id')->pluck('id', 'phone')->all();
        $nikAda = array_flip(Wali::query()->withoutGlobalScopes()
            ->whereIn('nik_hash', array_filter(array_map(fn (array $r): ?string => Nik::hash($r['nik'] ?? null), $rows)))->pluck('nik_hash')->all());
        $pivotAda = DB::table('santri_wali')->whereIn('santri_id', array_values($santri))->whereIn('wali_id', array_values($waliPerHp))
            ->get(['santri_id', 'wali_id'])->map(fn (object $p): string => $p->santri_id.'-'.$p->wali_id)->flip()->all();

        $aturan = ['nis_santri' => ['required', 'string'], ...$this->aturanWali(null, cekUnikDb: false)];
        $nikDilihat = [];
        $laporan = [];

        foreach ($rows as $i => $r) {
            $nomor = (int) ($baris[$i]['_baris'] ?? $i + 2);
            $label = trim(($r['nama'] ?? '(tanpa nama)').' → NIS '.($r['nis_santri'] ?? '?'));
            $pesan = $this->validasiBaris($r, $aturan);
            $santriId = $santri[$r['nis_santri'] ?? ''] ?? null;

            if (($r['nis_santri'] ?? null) !== null && $santriId === null) {
                $pesan[] = 'NIS santri tidak ditemukan di unit ini.';
            }

            $waliId = ($r['phone'] ?? null) !== null ? ($waliPerHp[$r['phone']] ?? null) : null;
            $nikHash = Nik::hash($r['nik'] ?? null);

            if ($waliId === null && $nikHash !== null) {
                if (isset($nikAda[$nikHash])) {
                    $pesan[] = 'NIK sudah terdaftar pada wali lain.';
                } elseif (isset($nikDilihat[$nikHash])) {
                    $pesan[] = "NIK sama dengan baris {$nikDilihat[$nikHash]}.";
                }

                $nikDilihat[$nikHash] ??= $nomor;
            }

            if ($pesan !== []) {
                $laporan[] = self::entri($nomor, self::GALAT, $label, array_values(array_unique($pesan)));

                continue;
            }

            if ($waliId !== null && isset($pivotAda[$santriId.'-'.$waliId])) {
                $laporan[] = self::entri($nomor, self::DILEWATI, $label, ['Wali sudah terhubung dengan santri ini.']);

                continue;
            }

            $catatan = $waliId !== null ? ['Dihubungkan ke wali yang sudah ada (HP sama).'] : [];
            $laporan[] = self::entri($nomor, self::VALID, $label, $catatan, [...$r, 'santri_id' => $santriId, 'wali_id' => $waliId]);
        }

        return $laporan;
    }

    protected function simpan(array $data, int $unitId, Actor $actor): array
    {
        /** @var array<string, int> $waliPerHp */
        $waliPerHp = [];
        $ids = [];

        foreach ($data as $r) {
            $waliId = $r['wali_id'] ?? (isset($r['phone']) ? ($waliPerHp[$r['phone']] ?? null) : null);

            if ($waliId === null) {
                $wali = Wali::query()->create([
                    ...Arr::only($r, ['nama', 'phone', 'email', 'nik', 'pekerjaan', 'pendidikan', 'alamat']),
                    'hubungan' => HubunganWali::from((string) $r['hubungan']),
                ]);
                $waliId = $wali->id;
                $ids[] = $wali->id;

                if (isset($r['phone'])) {
                    $waliPerHp[$r['phone']] = $wali->id;
                }
            }

            $santri = Santri::query()->withoutGlobalScopes()->findOrFail($r['santri_id']);
            $pivotQuery = $santri->wali()->newPivotQuery();
            $utama = self::ya($r['utama'] ?? null) || $pivotQuery->clone()->where('is_utama', true)->doesntExist();

            if ($utama) {
                $pivotQuery->clone()->update(['is_utama' => false]);
            }

            $santri->wali()->syncWithoutDetaching([$waliId => ['hubungan' => $r['hubungan'], 'is_utama' => $utama, 'boleh_terima_notif' => true]]);

            if (! in_array($waliId, $ids, true)) {
                $ids[] = $waliId;
            }
        }

        return $ids;
    }
}
