<?php

namespace App\Actions\Absensi;

use App\Actions\Absensi\Concerns\MencatatKehadiranOtomatis;
use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\HasilPerangkat;
use App\Enums\JenisOrang;
use App\Enums\MetodeAbsen;
use App\Enums\StatusAbsenPegawai;
use App\Enums\StatusPersetujuanAbsen;
use App\Models\AbsensiPegawai;
use App\Models\AbsensiWajah;
use App\Models\Pegawai;
use App\Queries\DeteksiFakeGps;
use App\Support\AksesKelas;
use App\Support\Geo;
use App\Support\Wajah\FotoBukti;
use App\Support\Wajah\Pencocok;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Pegawai absen masuk/pulang dari HP dengan wajah + lokasi (SPEC §6.4 "Absensi Wajah & Lokasi"). R1.
 *
 * Wajah dicocokkan 1:1 dengan embedding terdaftar (yang dikirim hanya embedding, bukan foto).
 * Di dalam geofence dan lokasi wajar → langsung tercatat. Di luar geofence atau curiga fake GPS
 * → WAJIB foto + keterangan → antrean persetujuan admin/mudir (PutuskanAbsenLokasi).
 *
 * Input: embedding[128], lat, lng, akurasi?, mocked?, foto? (data URI), keterangan?.
 */
final class AbsenWajahMandiri extends Action
{
    use MencatatKehadiranOtomatis;

    public function __construct(
        private readonly Pencocok $pencocok,
        private readonly DeteksiFakeGps $fakeGps,
    ) {}

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Absen wajah & lokasi';
    }

    public function permission(): string
    {
        return 'absensi_wajah.mandiri';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $actor->userId !== null && AksesKelas::pegawaiId($actor->userId) !== null;
    }

    public function rules(array $input): array
    {
        return [
            ...Pencocok::aturan('embedding'),
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
            'akurasi' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'mocked' => ['nullable', 'boolean'],
            'foto' => ['nullable', 'string', 'max:900000'],
            'keterangan' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $pegawai = Pegawai::query()->withoutGlobalScopes()->with('user')->findOrFail(AksesKelas::pegawaiId((int) $actor->userId));

        if (! $pegawai->is_aktif) {
            throw ValidationException::withMessages(['embedding' => 'Data kepegawaian Anda tidak aktif.']);
        }

        $vektor = Pencocok::normalisasi((array) $input['embedding']);
        $jarak = $this->pencocok->jarakKe(JenisOrang::Pegawai, $pegawai->id, $vektor);

        if ($jarak === null) {
            throw ValidationException::withMessages(['embedding' => 'Wajah Anda belum didaftarkan. Minta admin mendaftarkan wajah lebih dulu.']);
        }

        if (! Pencocok::bermakna($vektor) || $jarak > Pencocok::ambang()) {
            throw ValidationException::withMessages(['embedding' => 'Wajah tidak cocok dengan data terdaftar. Pastikan wajah terlihat jelas dan cahaya cukup, lalu coba lagi.']);
        }

        $lat = (float) $input['lat'];
        $lng = (float) $input['lng'];
        $geo = Geo::cek($lat, $lng);

        if ($geo === null) {
            throw ValidationException::withMessages(['lat' => 'Titik lokasi pondok (geofence) belum diatur di Pengaturan Pondok. Hubungi admin.']);
        }

        $waktu = CarbonImmutable::now();
        $tujuan = $this->tujuanBerikutnya($pegawai, $waktu);
        $hariIni = AbsensiPegawai::query()->withoutGlobalScopes()->whereNull('deleted_at')->where('pegawai_id', $pegawai->id)->whereDate('tanggal', $waktu->toDateString())->first();

        if ($hariIni !== null && ! in_array($hariIni->status, [StatusAbsenPegawai::Hadir, StatusAbsenPegawai::DinasLuar], true)) {
            throw ValidationException::withMessages(['embedding' => "Hari ini Anda sudah tercatat {$hariIni->status->getLabel()}."]);
        }

        $menunggu = AbsensiWajah::query()->withoutGlobalScopes()->whereNull('deleted_at')
            ->where('person_type', JenisOrang::Pegawai->value)->where('person_id', $pegawai->id)
            ->whereDate('waktu', $waktu->toDateString())->where('tujuan', $tujuan->value)
            ->where('status_persetujuan', StatusPersetujuanAbsen::Menunggu->value)->exists();

        if ($menunggu) {
            throw ValidationException::withMessages(['embedding' => "Absen {$tujuan->getLabel()} Anda hari ini masih menunggu persetujuan."]);
        }

        $akurasi = isset($input['akurasi']) ? (float) $input['akurasi'] : null;
        $alasan = $this->fakeGps->periksa(JenisOrang::Pegawai, $pegawai->id, $lat, $lng, $akurasi, (bool) ($input['mocked'] ?? false), $waktu);
        $perluBukti = ! $geo['di_dalam'] || $alasan !== [];
        $keterangan = trim((string) ($input['keterangan'] ?? ''));
        $foto = null;

        if ($perluBukti) {
            $sebab = ! $geo['di_dalam']
                ? "Anda di luar area pondok (±{$geo['jarak_m']} m dari {$geo['nama']})."
                : 'Lokasi Anda perlu diperiksa: '.implode(' ', $alasan);
            $foto = FotoBukti::dekode($input['foto'] ?? null);
            $kurang = [];

            if ($foto === null) {
                $kurang['foto'] = "{$sebab} Ambil foto bukti; absen akan menunggu persetujuan.";
            }

            if ($keterangan === '') {
                $kurang['keterangan'] = "{$sebab} Tulis keterangan (mis. tugas di luar).";
            }

            if ($kurang !== []) {
                throw ValidationException::withMessages($kurang);
            }
        }

        $absen = AbsensiWajah::query()->create([
            'person_type' => JenisOrang::Pegawai,
            'person_id' => $pegawai->id,
            'unit_id' => $pegawai->unit_id,
            'waktu' => $waktu,
            'tujuan' => $tujuan,
            'lat' => round($lat, 7),
            'lng' => round($lng, 7),
            'akurasi_m' => $akurasi === null ? null : (int) round($akurasi),
            'di_geofence' => $geo['di_dalam'],
            'nama_geofence' => $geo['nama'],
            'jarak_m' => $geo['jarak_m'],
            'skor_kemiripan' => round($jarak, 4),
            'flag_fakegps' => $alasan !== [],
            'alasan_fakegps' => $alasan === [] ? null : $alasan,
            'foto_bukti' => $foto === null ? null : FotoBukti::simpanSetelahCommit($foto),
            'keterangan' => $keterangan !== '' ? $keterangan : null,
            'status_persetujuan' => $perluBukti ? StatusPersetujuanAbsen::Menunggu : StatusPersetujuanAbsen::Otomatis,
            'kanal' => $actor->channel->value,
        ]);

        $pesan = "Absen {$tujuan->getLabel()} terkirim dan menunggu persetujuan.";

        if (! $perluBukti) {
            $hasil = $this->absenPegawaiOtomatis($pegawai, MetodeAbsen::Wajah, $waktu, $actor, $tujuan);

            if (! in_array($hasil['hasil'], [HasilPerangkat::PegawaiMasuk, HasilPerangkat::PegawaiPulang], true)) {
                throw ValidationException::withMessages(['embedding' => $hasil['pesan']]);
            }

            $absen->forceFill(['absensi_pegawai_id' => $hasil['ref']?->getKey()])->save();
            $pesan = "Absen {$tujuan->getLabel()} tercatat pukul {$waktu->format('H.i')}.";
        }

        return ActionResult::ok(
            data: [
                'id' => $absen->id,
                'tujuan' => $tujuan->value,
                'status' => $absen->status_persetujuan->value,
                'di_geofence' => $geo['di_dalam'],
                'jarak_m' => $geo['jarak_m'],
                'curiga' => $alasan,
                'waktu' => $waktu->format('H:i'),
            ],
            subject: $absen,
            before: [],
            after: [
                'tujuan' => $tujuan->value,
                'status_persetujuan' => $absen->status_persetujuan->value,
                'di_geofence' => $geo['di_dalam'],
                'jarak_m' => $geo['jarak_m'],
                'flag_fakegps' => $alasan !== [],
            ],
            warnings: $perluBukti ? [$pesan] : [],
            message: $pesan,
        );
    }
}
