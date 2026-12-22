<?php

namespace App\Actions\Akademik\Rapor;

use App\Actions\Action;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\PredikatSikap;
use App\Enums\Semester;
use App\Enums\StatusRapor;
use App\Models\Kelas;
use App\Models\PengaturanRapor;
use App\Models\Rapor;
use App\Queries\Akademik\LembarNilai;
use App\Queries\Rapor\DataRaporPondok;
use App\Support\Akademik\AksesNilai;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Wali kelas mengisi sikap & catatan rapor satu santri (membuat draf rapor bila belum ada). R1.
 * Tahap 12D-1: kepribadian (A–E) & catatan Arab/Inggris Buku Rapor Pondok; capaian kompetensi per mapel, kokurikuler (P5)
 * & PKL Rapor Kurikulum Merdeka — masing-masing hanya diubah bila kuncinya dikirim.
 */
final class SimpanCatatanRapor extends Action
{
    use MengubahModel;

    public function __construct(private readonly LembarNilai $lembar) {}

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Isi catatan rapor';
    }

    public function permission(): string
    {
        return 'rapor.wali_kelas';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        $id = self::id($input, 'kelas_id');

        return parent::authorize($actor, $input)
            && AksesNilai::bolehKelas($actor, $id === null ? null : Kelas::query()->withoutGlobalScopes()->find($id));
    }

    public function rules(array $input): array
    {
        return [
            'kelas_id' => ['required', 'integer', Rule::exists('kelas', 'id')->whereNull('deleted_at')],
            'semester' => ['required', Rule::enum(Semester::class)],
            'santri_id' => ['required', 'integer'],
            'predikat_sikap' => ['nullable', Rule::enum(PredikatSikap::class)],
            'sikap' => ['nullable', 'string', 'max:500'],
            'catatan_wali_kelas' => ['nullable', 'string', 'max:1000'],
            'kepribadian' => ['sometimes', 'nullable', 'array'],
            'kepribadian.*' => ['nullable', Rule::in(['A', 'B', 'C', 'D', 'E'])],
            'catatan_bahasa' => ['sometimes', 'nullable', 'array'],
            'catatan_bahasa.ar' => ['nullable', 'string', 'max:1000'],
            'catatan_bahasa.en' => ['nullable', 'string', 'max:1000'],
            'capaian' => ['sometimes', 'nullable', 'array'],
            'capaian.*' => ['nullable', 'string', 'max:600'],
            'kokurikuler' => ['sometimes', 'nullable', 'array', 'max:10'],
            'kokurikuler.*.judul' => ['required', 'string', 'max:150'],
            'kokurikuler.*.tema' => ['nullable', 'string', 'max:100'],
            'kokurikuler.*.deskripsi' => ['nullable', 'string', 'max:600'],
            'pkl' => ['sometimes', 'nullable', 'array', 'max:10'],
            'pkl.*.mitra' => ['required', 'string', 'max:150'],
            'pkl.*.lokasi' => ['nullable', 'string', 'max:200'],
            'pkl.*.bulan' => ['nullable', 'integer', 'min:0', 'max:24'],
            'pkl.*.keterangan' => ['nullable', 'string', 'max:600'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $kelas = Kelas::query()->withoutGlobalScopes()->findOrFail($input['kelas_id']);
        $semester = Semester::from((int) $input['semester']);

        if (! in_array((int) $input['santri_id'], array_column($this->lembar->santri($kelas->id), 'id'), true)) {
            throw ValidationException::withMessages(['santri_id' => istilah('santri').' bukan anggota kelas ini.']);
        }

        $rapor = Rapor::query()->withoutGlobalScopes()->firstOrNew([
            'santri_id' => (int) $input['santri_id'],
            'tahun_ajaran_id' => $kelas->tahun_ajaran_id,
            'semester' => $semester->value,
        ]);

        if ($rapor->exists && $rapor->terkunci()) {
            throw ValidationException::withMessages(['santri_id' => 'Rapor sudah final; catatan tidak bisa diubah.']);
        }

        if (! $rapor->exists) {
            $rapor->fill([
                'kelas_id' => $kelas->id,
                'unit_id' => $kelas->unit_id,
                'template' => PengaturanRapor::untukUnit($kelas->unit_id)->template,
                'status' => StatusRapor::Draft,
            ]);
        }

        $baru = ! $rapor->exists;
        $isi = [
            'predikat_sikap' => $input['predikat_sikap'] ?? null,
            'sikap' => $input['sikap'] ?? null,
            'catatan_wali_kelas' => $input['catatan_wali_kelas'] ?? null,
        ];

        if (array_key_exists('kepribadian', $input)) {
            $isi['kepribadian'] = array_intersect_key(array_filter((array) $input['kepribadian']), array_flip(array_keys(DataRaporPondok::KEPRIBADIAN))) ?: null;
        }

        if (array_key_exists('catatan_bahasa', $input)) {
            $isi['catatan_bahasa'] = array_filter(array_intersect_key((array) $input['catatan_bahasa'], ['ar' => 1, 'en' => 1]), fn (mixed $v): bool => filled($v)) ?: null;
        }

        if (array_key_exists('capaian', $input)) {
            $isi['capaian'] = array_filter((array) $input['capaian'], fn (mixed $v): bool => filled($v)) ?: null;
        }

        foreach (['kokurikuler' => ['judul', 'tema', 'deskripsi'], 'pkl' => ['mitra', 'lokasi', 'bulan', 'keterangan']] as $kunci => $kolom) {
            if (array_key_exists($kunci, $input)) {
                $isi[$kunci] = array_values(array_map(fn (array $r): array => array_intersect_key($r, array_flip($kolom)), (array) $input[$kunci])) ?: null;
            }
        }

        [$before, $after] = $this->ubahModel($rapor, $isi);

        if ($after === [] && ! $baru) {
            return ActionResult::ok(data: ['rapor_id' => $rapor->id], before: [], after: []);
        }

        return ActionResult::ok(
            data: ['rapor_id' => $rapor->id],
            subject: $rapor,
            before: $baru ? [] : $before,
            after: $after,
            message: 'Catatan rapor disimpan.',
        );
    }
}
