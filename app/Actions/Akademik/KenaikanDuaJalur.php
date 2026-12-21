<?php

namespace App\Actions\Akademik;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\Kelas;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Kenaikan kelas serentak di dua jalur (Tahap 12B, D-137): rombel pondok (mis. 1 Int → 3 Int) dan rombel formal
 * (10 → 11) dalam satu transaksi; bila satu jalur gagal, keduanya batal. Tiap proses = input KenaikanKelasMassal. R3.
 *
 * Input: tanggal?, proses[] = {kelas_asal_id, items[]}.
 */
final class KenaikanDuaJalur extends Action
{
    use CakupanUnit;

    public function __construct(private readonly KenaikanKelasMassal $kenaikan) {}

    public function risk(): Risk
    {
        return Risk::R3;
    }

    public function title(): string
    {
        return 'Kenaikan kelas dua jalur';
    }

    public function permission(): string
    {
        return 'kenaikan_kelas.run';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        if (! parent::authorize($actor, $input)) {
            return false;
        }

        foreach (is_array($input['proses'] ?? null) ? $input['proses'] : [] as $p) {
            if (! $this->bolehUnitTarget($actor, Kelas::class, is_array($p) ? self::id($p, 'kelas_asal_id') : null)) {
                return false;
            }
        }

        return true;
    }

    public function rules(array $input): array
    {
        return [
            'tanggal' => ['sometimes', 'date'],
            'proses' => ['required', 'array', 'min:1', 'max:20'],
            'proses.*.kelas_asal_id' => ['required', 'integer', 'distinct', Rule::exists('kelas', 'id')->whereNull('deleted_at')],
            'proses.*.items' => ['required', 'array', 'min:1', 'max:200'],
            'proses.*.items.*.santri_id' => ['required', 'integer'],
            'proses.*.items.*.aksi' => ['required', Rule::in(KenaikanKelasMassal::AKSI)],
            'proses.*.items.*.kelas_tujuan_id' => ['nullable', 'integer', Rule::exists('kelas', 'id')->whereNull('deleted_at')],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $ringkasan = array_fill_keys(KenaikanKelasMassal::AKSI, 0);
        $perTujuan = [];
        $rincian = [];
        $galat = [];
        $santriIds = [];
        $proses = array_values($input['proses']);

        foreach ($proses as $i => $p) {
            if (isset($input['tanggal'])) {
                $p['tanggal'] = $input['tanggal'];
            }

            try {
                /** @var array{kelas_asal: string, ringkasan: array<string, int>, per_tujuan: array<string, int>} $data */
                $data = $this->kenaikan->handle($actor, $p)->data;
            } catch (ValidationException $e) {
                foreach ($e->errors() as $kunci => $pesan) {
                    $galat["proses.{$i}.{$kunci}"] = $pesan;
                }

                continue;
            }

            foreach ($data['ringkasan'] as $aksi => $n) {
                $ringkasan[$aksi] += $n;
            }

            foreach ($data['per_tujuan'] as $nama => $n) {
                $perTujuan[$nama] = ($perTujuan[$nama] ?? 0) + $n;
            }

            $rincian[] = $data;
            $santriIds = [...$santriIds, ...array_map('intval', array_column($p['items'], 'santri_id'))];
        }

        if ($galat !== []) {
            throw ValidationException::withMessages($galat);
        }

        $nama = implode(' & ', array_column($rincian, 'kelas_asal'));

        return ActionResult::ok(
            data: ['kelas_asal' => $nama, 'ringkasan' => $ringkasan, 'per_tujuan' => $perTujuan, 'rincian' => $rincian],
            subject: Kelas::query()->withoutGlobalScopes()->findOrFail((int) $proses[0]['kelas_asal_id']),
            before: ['kelas' => $nama],
            after: ['rincian' => $rincian, 'santri_ids' => array_values(array_unique($santriIds))],
            message: "Dua jalur ({$nama}): {$ringkasan['naik']} naik, {$ringkasan['tinggal']} tinggal, {$ringkasan['lulus']} lulus.",
        );
    }
}
