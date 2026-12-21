<?php

namespace App\Actions\Kurikulum;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\JalurKurikulum;
use App\Enums\ProgramTmi;
use App\Models\Mapel;
use App\Models\Silabus;
use App\Models\SilabusButir;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Buat/ubah silabus satu mapel, jalur, dan tingkat beserta butir materinya (Tahap 12B, D-140). R1.
 *
 * Input: mapel_id, tahun_ajaran, jalur, tingkat, tingkat_akhir? (formal), tujuan_pembelajaran?, kitab_pegangan?,
 * bobot_sks?, hishoh_per_pekan?, target_pertemuan_ganjil?, target_pertemuan_genap?,
 * butir[]? = {id?, semester?, cabang_ilmu?, materi} (bila dikirim: daftar lengkap; yang tidak ikut dihapus lunak).
 */
final class SimpanSilabus extends Action
{
    use CakupanUnit, MengubahModel;

    private const KOLOM = ['tujuan_pembelajaran', 'kitab_pegangan', 'bobot_sks', 'hishoh_per_pekan', 'target_pertemuan_ganjil', 'target_pertemuan_genap'];

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Simpan silabus';
    }

    public function permission(): string
    {
        return 'silabus.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, Mapel::class, self::id($input, 'mapel_id'));
    }

    public function rules(array $input): array
    {
        return [
            'mapel_id' => ['required', 'integer', Rule::exists('mapel', 'id')->whereNull('deleted_at')],
            'tahun_ajaran' => ['required', 'regex:/^\d{4}\/\d{4}$/'],
            'jalur' => ['required', Rule::enum(JalurKurikulum::class)],
            'tingkat' => ['required', 'integer', 'between:1,12'],
            'tingkat_akhir' => ['nullable', 'integer', 'between:1,12', 'gte:tingkat'],
            'tujuan_pembelajaran' => ['nullable', 'string', 'max:5000'],
            'kitab_pegangan' => ['nullable', 'string', 'max:2000'],
            'bobot_sks' => ['nullable', 'integer', 'between:0,60'],
            'hishoh_per_pekan' => ['nullable', 'integer', 'between:0,24'],
            'target_pertemuan_ganjil' => ['nullable', 'integer', 'between:0,300'],
            'target_pertemuan_genap' => ['nullable', 'integer', 'between:0,300'],
            'butir' => ['sometimes', 'array', 'max:200'],
            'butir.*.id' => ['nullable', 'integer'],
            'butir.*.semester' => ['nullable', 'integer', 'in:1,2'],
            'butir.*.cabang_ilmu' => ['nullable', 'string', 'max:100'],
            'butir.*.materi' => ['required', 'string', 'max:2000'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $mapel = Mapel::query()->withoutGlobalScopes()->findOrFail($input['mapel_id']);
        $jalur = $input['jalur'] instanceof JalurKurikulum ? $input['jalur'] : JalurKurikulum::from((string) $input['jalur']);
        $tingkat = (int) $input['tingkat'];

        if ($jalur->tipeRombel() !== $mapel->rumpun->tipeRombel()) {
            throw ValidationException::withMessages(['jalur' => "{$mapel->nama} adalah mapel {$mapel->rumpun->getLabel()}, jadi tidak memakai jalur {$jalur->getLabel()}."]);
        }

        $sah = ProgramTmi::tryFrom($jalur->value)?->tingkat();

        if ($sah !== null && ! in_array($tingkat, $sah, true)) {
            throw ValidationException::withMessages(['tingkat' => "Tingkat jalur {$jalur->getLabel()} adalah ".implode(', ', $sah).'.']);
        }

        $kunci = ['mapel_id' => $mapel->id, 'tahun_ajaran' => (string) $input['tahun_ajaran'], 'jalur' => $jalur, 'tingkat' => $tingkat];
        $silabus = Silabus::query()->withoutGlobalScopes()->where($kunci)->first() ?? new Silabus;
        $baru = ! $silabus->exists;
        $data = [...$kunci, 'unit_id' => $mapel->unit_id, 'tingkat_akhir' => $sah === null ? (int) ($input['tingkat_akhir'] ?? $silabus->tingkat_akhir ?? $tingkat) : $tingkat];

        foreach (self::KOLOM as $kolom) {
            if (array_key_exists($kolom, $input)) {
                $data[$kolom] = $input[$kolom] === '' ? null : $input[$kolom];
            }
        }

        [$before, $after] = $this->ubahModel($silabus, $data);

        if (array_key_exists('butir', $input)) {
            $lama = $this->ringkasButir($silabus);
            $this->simpanButir($silabus, array_values($input['butir']));
            $kini = $this->ringkasButir($silabus);

            if ($lama !== $kini) {
                $before['butir'] = $lama;
                $after['butir'] = $kini;
            }
        }

        return ActionResult::ok(
            data: ['id' => $silabus->id],
            subject: $after === [] ? null : $silabus,
            before: $baru ? [] : $before,
            after: $after,
            warnings: $after === [] ? ['Tidak ada perubahan.'] : [],
            message: "Silabus {$mapel->nama} {$silabus->labelTingkat()} tersimpan.",
        );
    }

    /** @param  list<array<string, mixed>>  $kirim */
    private function simpanButir(Silabus $silabus, array $kirim): void
    {
        $ada = SilabusButir::query()->where('silabus_id', $silabus->id)->get()->keyBy('id');
        $tetap = $nomor = [];

        foreach ($kirim as $i => $b) {
            $semester = isset($b['semester']) ? (int) $b['semester'] : null;
            $butir = isset($b['id']) ? $ada->get((int) $b['id']) : new SilabusButir(['silabus_id' => $silabus->id]);

            if ($butir === null) {
                throw ValidationException::withMessages(["butir.{$i}.materi" => 'Butir ini bukan bagian dari silabus tersebut.']);
            }

            $urutan = $nomor[$semester ?? 0] = ($nomor[$semester ?? 0] ?? 0) + 1;
            $butir->fill(['semester' => $semester, 'urutan' => $urutan, 'cabang_ilmu' => ($b['cabang_ilmu'] ?? null) ?: null, 'materi' => trim((string) $b['materi'])])->save();
            $tetap[] = $butir->id;
        }

        SilabusButir::query()->where('silabus_id', $silabus->id)->whereNotIn('id', $tetap)->delete();
    }

    /** @return list<string> isi butir untuk audit log */
    private function ringkasButir(Silabus $silabus): array
    {
        $hasil = [];

        foreach (SilabusButir::query()->where('silabus_id', $silabus->id)->orderBy('semester')->orderBy('urutan')->orderBy('id')->get() as $b) {
            $hasil[] = 'S'.($b->semester ?? '1–2').': '.($b->cabang_ilmu === null ? '' : "[{$b->cabang_ilmu}] ").$b->materi;
        }

        return $hasil;
    }
}
