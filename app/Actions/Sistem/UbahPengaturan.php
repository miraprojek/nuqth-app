<?php

namespace App\Actions\Sistem;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusPondok;
use App\Support\Settings;
use App\Support\Telepon;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Mengubah pengaturan pondok (identitas, beranda, surat & kartu, rekening, istilah). SPEC §6.15.
 *
 * Input bertingkat sesuai awalan kunci, mis. ['values' => ['istilah' => ['santri' => 'Siswa']]].
 * Hanya kunci yang terdaftar di config('nuqth.settings') yang diterima.
 *
 * R3: mengubah pengaturan tidak boleh dilakukan AI agent.
 */
final class UbahPengaturan extends Action
{
    /** Pengaturan bernilai daftar (bukan teks). */
    public const KUNCI_DAFTAR = ['pondok.sponsor_kartu', 'pondok.rekening', 'absensi.hari_sekolah', 'absensi.geofence'];

    /** Pengaturan bernilai bilangan bulat. */
    public const KUNCI_ANGKA = [
        'absensi.ambang_alpa_30_hari', 'absensi.ambang_alpa_beruntun', 'absensi.ambang_bolos_sesi', 'absensi.toleransi_kembali_menit',
        'absensi.akurasi_gps_maks_m', 'absensi.kecepatan_maks_kmh', 'absensi.jeda_tempel_detik', 'absensi.retensi_foto_bukti_hari',
        'keuangan.ambang_transaksi_besar', 'keuangan.hari_verifikasi_bukti', 'keuangan.batas_kas_tunai',
        'keuangan.gateway_kedaluwarsa_jam', 'koperasi.batas_belanja_harian', 'bos.batas_honor_persen_negeri', 'bos.batas_honor_persen_swasta',
        'notifikasi.maks_percobaan', 'notifikasi.wa_contoh_per_hari', 'perpustakaan.denda_per_hari', 'perpustakaan.lama_pinjam_hari',
        'perpustakaan.maks_pinjam', 'salat.ihtiyat_menit', 'tracer.masa_berlaku_hari', 'kinerja.hari_jurnal', 'kurikulum.pekan_efektif',
        'tahfidz.audio_maks_mb', 'tahfidz.audio_maks_menit', 'surat.koreksi_hijriah',
    ];

    /** Pengaturan bernilai desimal. */
    public const KUNCI_DESIMAL = ['absensi.wajah_ambang', 'bantuan.ambang_yakin', 'salat.lintang', 'salat.bujur'];

    /** Pengaturan bernilai ya/tidak. */
    public const KUNCI_BOOLEAN = ['notifikasi.wa_mode_uji', 'potensi.iq_tampil_wali', 'koperasi.wajib_shift', 'koperasi.wajib_pin'];

    public function __construct(private readonly Settings $settings) {}

    public function risk(): Risk
    {
        return Risk::R3;
    }

    public function title(): string
    {
        return 'Ubah pengaturan pondok';
    }

    public function permission(): string
    {
        return 'pengaturan.update';
    }

    public function prepare(array $input): array
    {
        foreach (['pondok.telepon', 'notifikasi.wa_nomor_uji'] as $kunci) {
            if (is_array($input['values'] ?? null) && Arr::has($input['values'], $kunci)) {
                $nomor = Arr::get($input['values'], $kunci);
                Arr::set($input['values'], $kunci, Telepon::untukValidasi($nomor) ?? '');
            }
        }

        return $input;
    }

    public function rules(array $input): array
    {
        $groups = collect(self::kunciTerdaftar())
            ->groupBy(fn (string $key): string => Str::before($key, '.'))
            ->map(fn (Collection $keys): string => $keys->map(fn (string $key): string => Str::after($key, '.'))->implode(','));

        $rules = ['values' => ['required', 'array:'.$groups->keys()->implode(',')]];

        foreach ($groups as $group => $subKeys) {
            $rules["values.{$group}"] = ['sometimes', 'array:'.$subKeys];
        }

        foreach (self::kunciTerdaftar() as $key) {
            if (! in_array($key, [...self::KUNCI_DAFTAR, ...self::KUNCI_ANGKA, ...self::KUNCI_DESIMAL, ...self::KUNCI_BOOLEAN], true)) {
                $rules["values.{$key}"] = ['nullable', 'string', 'max:500'];
            }
        }

        return array_merge($rules, [
            'values.istilah.*' => ['required', 'string', 'max:50'],
            'values.pondok.nama' => ['sometimes', 'required', 'string', 'max:150'],
            'values.pondok.email' => ['nullable', 'email', 'max:150'],
            'values.pondok.nama_arab' => ['nullable', 'string', 'max:200'],
            'values.pondok.telepon' => ['nullable', 'string', 'regex:/^(62\d{8,13})?$/'],
            'values.pondok.status' => ['nullable', Rule::enum(StatusPondok::class)],
            'values.pondok.kode_surat' => ['nullable', 'string', 'max:30'],
            'values.pondok.logo' => ['nullable', 'string', 'max:255'],
            'values.pondok.foto_hero' => ['nullable', 'string', 'max:255'],
            'values.pondok.sambutan_mudir' => ['nullable', 'string', 'max:5000'],
            'values.pondok.janji_santri' => ['nullable', 'string', 'max:3000'],
            'values.pondok.sponsor_kartu' => ['nullable', 'array', 'max:4'],
            'values.pondok.sponsor_kartu.*' => ['string', 'max:255'],
            'values.pondok.rekening' => ['nullable', 'array', 'max:10'],
            'values.pondok.rekening.*.jenis' => ['required', Rule::in(['bank', 'ewallet'])],
            'values.pondok.rekening.*.nama' => ['required', 'string', 'max:100'],
            'values.pondok.rekening.*.nomor' => ['required', 'string', 'max:50'],
            'values.pondok.rekening.*.atas_nama' => ['required', 'string', 'max:150'],
            'values.absensi.hari_sekolah' => ['sometimes', 'array', 'min:1', 'max:7'],
            'values.absensi.hari_sekolah.*' => ['integer', 'between:1,7'],
            'values.absensi.ambang_alpa_30_hari' => ['sometimes', 'integer', 'between:1,30'],
            'values.absensi.ambang_alpa_beruntun' => ['sometimes', 'integer', 'between:1,30'],
            'values.absensi.ambang_bolos_sesi' => ['sometimes', 'integer', 'between:1,30'],
            'values.absensi.toleransi_kembali_menit' => ['sometimes', 'integer', 'between:0,240'],
            'values.absensi.geofence' => ['nullable', 'array', 'max:5'],
            'values.absensi.geofence.*.nama' => ['required', 'string', 'max:100'],
            'values.absensi.geofence.*.lat' => ['required', 'numeric', 'between:-90,90'],
            'values.absensi.geofence.*.lng' => ['required', 'numeric', 'between:-180,180'],
            'values.absensi.geofence.*.radius_m' => ['required', 'integer', 'between:20,5000'],
            'values.absensi.wajah_ambang' => ['sometimes', 'numeric', 'between:0.3,0.7'],
            'values.absensi.akurasi_gps_maks_m' => ['sometimes', 'integer', 'between:10,1000'],
            'values.absensi.kecepatan_maks_kmh' => ['sometimes', 'integer', 'between:30,1000'],
            'values.absensi.jam_batas_kedatangan' => ['sometimes', 'date_format:H:i'],
            'values.absensi.jeda_tempel_detik' => ['sometimes', 'integer', 'between:5,3600'],
            'values.absensi.retensi_foto_bukti_hari' => ['sometimes', 'integer', 'between:7,730'],
            'values.kurikulum.pekan_efektif' => ['sometimes', 'integer', 'between:1,26'],
            'values.keuangan.ambang_transaksi_besar' => ['sometimes', 'integer', 'between:100000,10000000000'],
            'values.keuangan.hari_verifikasi_bukti' => ['sometimes', 'integer', 'between:1,30'],
            'values.keuangan.batas_kas_tunai' => ['sometimes', 'integer', 'between:0,10000000000'],
            'values.keuangan.gateway' => ['sometimes', 'in:nonaktif,midtrans,xendit'],
            'values.keuangan.gateway_kedaluwarsa_jam' => ['sometimes', 'integer', 'between:1,168'],
            'values.koperasi.batas_belanja_harian' => ['sometimes', 'integer', 'between:0,10000000'],
            'values.bos.batas_honor_persen_negeri' => ['sometimes', 'integer', 'between:0,100'],
            'values.bos.batas_honor_persen_swasta' => ['sometimes', 'integer', 'between:0,100'],
            'values.notifikasi.jam_tenang_mulai' => ['sometimes', 'date_format:H:i'],
            'values.notifikasi.jam_tenang_selesai' => ['sometimes', 'date_format:H:i'],
            'values.notifikasi.maks_percobaan' => ['sometimes', 'integer', 'between:1,10'],
            'values.notifikasi.wa_mode_uji' => ['sometimes', 'boolean'],
            'values.notifikasi.wa_nomor_uji' => ['nullable', 'string', 'regex:/^(62\d{8,13})?$/'],
            'values.notifikasi.wa_contoh_per_hari' => ['sometimes', 'integer', 'between:1,20'],
            'values.pesan.jam_kirim_mulai' => ['sometimes', 'date_format:H:i'],
            'values.pesan.jam_kirim_selesai' => ['sometimes', 'date_format:H:i'],
            'values.bantuan.ambang_yakin' => ['sometimes', 'numeric', 'between:0.05,1'],
            'values.perpustakaan.denda_per_hari' => ['sometimes', 'integer', 'between:0,100000'],
            'values.perpustakaan.lama_pinjam_hari' => ['sometimes', 'integer', 'between:1,90'],
            'values.perpustakaan.maks_pinjam' => ['sometimes', 'integer', 'between:1,20'],
            'values.salat.lintang' => ['sometimes', 'numeric', 'between:-90,90'],
            'values.salat.bujur' => ['sometimes', 'numeric', 'between:-180,180'],
            'values.salat.ihtiyat_menit' => ['sometimes', 'integer', 'between:0,10'],
            'values.tracer.masa_berlaku_hari' => ['sometimes', 'integer', 'between:7,365'],
            'values.nilai.tenggat_input' => ['nullable', 'date_format:Y-m-d'],
            'values.surat.koreksi_hijriah' => ['sometimes', 'integer', 'between:-2,2'],
            'values.tahfidz.audio_maks_mb' => ['sometimes', 'integer', 'between:1,12'],
            'values.tahfidz.audio_maks_menit' => ['sometimes', 'integer', 'between:1,30'],
            'values.potensi.iq_tampil_wali' => ['sometimes', 'boolean'],
            'values.koperasi.wajib_shift' => ['sometimes', 'boolean'],
            'values.koperasi.wajib_pin' => ['sometimes', 'boolean'],
            'values.kinerja.hari_jurnal' => ['sometimes', 'integer', 'between:1,60'],
        ]);
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        /** @var array<string, mixed> $values */
        $values = (array) $input['values'];

        $before = [];
        $after = [];

        foreach (self::kunciTerdaftar() as $key) {
            if (! Arr::has($values, $key)) {
                continue;
            }

            $value = self::normalisasi($key, Arr::get($values, $key));
            $current = self::normalisasi($key, $this->settings->get($key));

            if ($current === $value) {
                continue;
            }

            $before[$key] = $current;
            $after[$key] = $value;
            $this->settings->set($key, $value);
        }

        return ActionResult::ok(
            data: ['changed' => array_keys($after)],
            before: $before,
            after: $after,
            warnings: $after === [] ? ['Tidak ada perubahan.'] : [],
        );
    }

    /**
     * @return list<string>
     */
    public static function kunciTerdaftar(): array
    {
        return array_keys((array) config('nuqth.settings', []));
    }

    /**
     * Teks: null (isian form kosong) disamakan dengan ''. Daftar: dibuang kuncinya (repeater memakai UUID).
     */
    private static function normalisasi(string $key, mixed $value): mixed
    {
        if (in_array($key, self::KUNCI_ANGKA, true)) {
            return is_numeric($value) ? (int) $value : $value;
        }

        if (in_array($key, self::KUNCI_DESIMAL, true)) {
            return is_numeric($value) ? round((float) $value, 4) : $value;
        }

        if (in_array($key, self::KUNCI_BOOLEAN, true)) {
            return filter_var($value, FILTER_VALIDATE_BOOL);
        }

        if ($key === 'absensi.geofence') {
            return array_values(array_map(fn (mixed $titik): array => [
                'nama' => trim((string) ($titik['nama'] ?? '')),
                'lat' => round((float) ($titik['lat'] ?? 0), 7),
                'lng' => round((float) ($titik['lng'] ?? 0), 7),
                'radius_m' => (int) ($titik['radius_m'] ?? 0),
            ], array_filter(is_array($value) ? $value : [], 'is_array')));
        }

        if ($key === 'absensi.hari_sekolah') {
            $hari = array_map('intval', is_array($value) ? array_values($value) : []);
            sort($hari);

            return array_values(array_unique($hari));
        }

        if (in_array($key, self::KUNCI_DAFTAR, true)) {
            if (! is_array($value)) {
                return [];
            }

            return array_values(array_map(
                fn (mixed $item): mixed => is_array($item) ? Arr::only($item, ['jenis', 'nama', 'nomor', 'atas_nama']) : $item,
                $value,
            ));
        }

        return $value ?? '';
    }
}
