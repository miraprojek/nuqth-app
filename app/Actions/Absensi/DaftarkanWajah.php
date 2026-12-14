<?php

namespace App\Actions\Absensi;

use App\Actions\Absensi\Concerns\CakupanOrang;
use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\JenisOrang;
use App\Enums\JenisPersetujuanData;
use App\Models\FaceEmbedding;
use App\Models\Pegawai;
use App\Models\Santri;
use App\Queries\PersetujuanBerlaku;
use App\Support\Wajah\Pencocok;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Pendaftaran wajah (SPEC §6.4): 1–3 sampel embedding dari kamera browser menggantikan yang lama. R2.
 * Yang disimpan hanya embedding terenkripsi, tidak ada foto (D-040).
 * Santri WAJIB punya persetujuan wali untuk data wajah; pegawai menyatakan persetujuannya sendiri.
 *
 * Input: person_type (santri|pegawai), person_id, sampel[][128], persetujuan_diri? (pegawai).
 */
final class DaftarkanWajah extends Action
{
    use CakupanOrang;

    public const MAKS_SAMPEL = 3;

    public function __construct(
        private readonly PersetujuanBerlaku $persetujuan,
        private readonly Pencocok $pencocok,
    ) {}

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Daftarkan data wajah';
    }

    public function permission(): string
    {
        return 'absensi_wajah.daftar';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehOrang($actor, $input);
    }

    public function rules(array $input): array
    {
        return [
            'person_type' => ['required', Rule::enum(JenisOrang::class)],
            'person_id' => ['required', 'integer'],
            'sampel' => ['required', 'array', 'min:1', 'max:'.self::MAKS_SAMPEL],
            'sampel.*' => ['required', 'array', 'size:'.Pencocok::DIMENSI],
            'sampel.*.*' => ['required', 'numeric', 'between:-2,2'],
            'persetujuan_diri' => ['nullable', 'boolean'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $jenis = JenisOrang::from((string) $input['person_type']);
        $orang = $jenis->cari((int) $input['person_id']);

        if ($orang === null) {
            throw ValidationException::withMessages(['person_id' => $jenis->getLabel().' tidak ditemukan.']);
        }

        if ($orang instanceof Santri && ! $this->persetujuan->boleh($orang->id, JenisPersetujuanData::Wajah)) {
            throw ValidationException::withMessages(['person_id' => 'Belum ada persetujuan '.mb_strtolower(istilah('wali'))." untuk data wajah {$orang->nama}. Catat persetujuannya lebih dulu (UU PDP)."]);
        }

        if ($orang instanceof Pegawai && ! ($input['persetujuan_diri'] ?? false)) {
            throw ValidationException::withMessages(['persetujuan_diri' => 'Pegawai harus menyatakan setuju data wajahnya diproses untuk absensi.']);
        }

        $sampel = array_map(fn (array $s): array => Pencocok::normalisasi($s), array_values((array) $input['sampel']));

        foreach ($sampel as $i => $s) {
            if (! Pencocok::bermakna($s)) {
                throw ValidationException::withMessages(["sampel.{$i}" => 'Sampel wajah tidak terbaca. Ulangi pengambilan.']);
            }

            foreach (array_slice($sampel, 0, $i) as $lain) {
                if (Pencocok::jarak($s, $lain) > Pencocok::ambang() * 1.2) {
                    throw ValidationException::withMessages(['sampel' => 'Sampel wajah tidak konsisten (mungkin orang berbeda atau gambar buram). Ulangi pengambilan.']);
                }
            }
        }

        $nama = $orang instanceof Santri ? $orang->nama : $orang->nama();
        $peringatan = [];
        $mirip = $this->pencocok->cari($jenis, null, $sampel[0]);

        if ($mirip !== null && $mirip['id'] !== $orang->id && $mirip['jarak'] < Pencocok::ambang() * 0.8) {
            $peringatan[] = "Wajah ini sangat mirip dengan {$jenis->getLabel()} lain yang sudah terdaftar (#{$mirip['id']}). Periksa kembali.";
        }

        $lama = FaceEmbedding::query()->where('person_type', $jenis->value)->where('person_id', $orang->id)->delete();

        foreach ($sampel as $s) {
            FaceEmbedding::query()->create([
                'person_type' => $jenis,
                'person_id' => $orang->id,
                'unit_id' => $orang->unit_id,
                'vector' => $s,
            ]);
        }

        return ActionResult::ok(
            data: ['person_type' => $jenis->value, 'person_id' => $orang->id, 'jumlah_sampel' => count($sampel)],
            subject: $orang,
            before: ['jumlah_sampel_wajah' => $lama],
            after: ['jumlah_sampel_wajah' => count($sampel)],
            warnings: $peringatan,
            message: "Data wajah {$nama} tersimpan (".count($sampel).' sampel).',
        );
    }
}
