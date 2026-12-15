<?php

namespace App\Actions\Keuangan;

use App\Accounting\JurnalPoster;
use App\Accounting\PetaAkun;
use App\Accounting\PostingRules\TagihanTerbit;
use App\Accounting\Rupiah;
use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\ActorContext;
use App\Agent\Risk;
use App\Enums\StatusSantri;
use App\Enums\StatusTagihan;
use App\Models\Santri;
use App\Models\Tagihan;
use App\Models\TagihanBatch;
use App\Models\TagihanJenis;
use App\Support\Keuangan\Penomoran;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Penerbitan tagihan massal per unit/kelas (SPEC §6.11, §9 butir 1). Satu batch = satu jurnal agregat
 * (D Piutang Santri / K Pendapatan); rincian per santri di subledger `tagihan`. Santri yang sudah punya
 * tagihan aktif jenis & periode yang sama dilewati (dijamin juga oleh indeks unik). R2.
 *
 * Dry-run dipakai UI untuk modal ringkasan dampak sebelum eksekusi.
 *
 * Input: unit_id, tagihan_jenis_id, periode, nominal?, tanggal?, jatuh_tempo?, kelas_ids?[], santri_ids?[], keterangan?
 */
final class TerbitkanTagihanMassal extends Action
{
    use CakupanUnit;

    public function __construct(private readonly JurnalPoster $poster) {}

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Terbitkan tagihan massal';
    }

    public function permission(): string
    {
        return 'tagihan.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitInput($actor, $input);
    }

    public function rules(array $input): array
    {
        return [
            'unit_id' => ['required', 'integer', 'exists:units,id'],
            'tagihan_jenis_id' => ['required', 'integer', 'exists:tagihan_jenis,id,deleted_at,NULL'],
            'periode' => ['required', 'string', 'max:20'],
            'nominal' => ['nullable', 'integer', 'between:1,1000000000'],
            'tanggal' => ['nullable', 'date_format:Y-m-d'],
            'jatuh_tempo' => ['nullable', 'date_format:Y-m-d'],
            'kelas_ids' => ['nullable', 'array'],
            'kelas_ids.*' => ['integer', 'exists:kelas,id'],
            'santri_ids' => ['nullable', 'array', 'max:5000'],
            'santri_ids.*' => ['integer', 'exists:santri,id'],
            'keterangan' => ['nullable', 'string', 'max:200'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $unitId = (int) $input['unit_id'];
        $jenis = TagihanJenis::query()->withoutGlobalScopes(['unit'])->findOrFail((int) $input['tagihan_jenis_id']);

        if (! $jenis->is_aktif || ($jenis->unit_id !== null && $jenis->unit_id !== $unitId)) {
            throw ValidationException::withMessages(['tagihan_jenis_id' => 'Jenis tagihan tidak aktif atau bukan untuk unit ini.']);
        }

        $periode = trim((string) $input['periode']);

        if ($jenis->periodik === 'bulanan' && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $periode) !== 1) {
            throw ValidationException::withMessages(['periode' => 'Periode tagihan bulanan berformat TTTT-BB, mis. 2026-12.']);
        }

        $nominal = (int) ($input['nominal'] ?? $jenis->nominal_bawaan);

        if ($nominal <= 0) {
            throw ValidationException::withMessages(['nominal' => 'Nominal tagihan wajib diisi.']);
        }

        $tanggal = (string) ($input['tanggal'] ?? Carbon::today()->toDateString());
        $jatuhTempo = (string) ($input['jatuh_tempo'] ?? $this->jatuhTempoBawaan($jenis, $periode, $tanggal));

        $kandidat = Santri::query()->withoutGlobalScopes(['unit', 'kelas'])
            ->where('unit_id', $unitId)
            ->where('status', StatusSantri::Aktif)
            ->when(! empty($input['kelas_ids']), fn ($q) => $q->whereIn('kelas_id', (array) $input['kelas_ids']))
            ->when(! empty($input['santri_ids']), fn ($q) => $q->whereIn('id', (array) $input['santri_ids']))
            ->orderBy('nama')
            ->get(['id', 'nama']);

        $sudah = Tagihan::query()->withoutGlobalScopes(['unit'])
            ->where('tagihan_jenis_id', $jenis->id)->where('periode', $periode)
            ->where('status', '<>', StatusTagihan::Batal)
            ->whereIn('santri_id', $kandidat->pluck('id'))
            ->pluck('santri_id')->flip();

        $santri = $kandidat->reject(fn (Santri $s): bool => isset($sudah[$s->id]))->values();

        if ($santri->isEmpty()) {
            throw ValidationException::withMessages(['periode' => 'Tidak ada '.istilah('santri').' yang perlu ditagih: semua sudah memiliki tagihan ini untuk periode tersebut.']);
        }

        $total = $nominal * $santri->count();
        $label = $jenis->nama.' '.Tagihan::labelPeriode($periode);

        $batch = TagihanBatch::query()->create([
            'unit_id' => $unitId,
            'tagihan_jenis_id' => $jenis->id,
            'periode' => $periode,
            'jumlah_tagihan' => $santri->count(),
            'total' => $total,
            'filter' => array_filter(['kelas_ids' => $input['kelas_ids'] ?? null, 'santri_ids' => $input['santri_ids'] ?? null]),
        ]);

        $nomor = Penomoran::blok('tagihan', 'INV-'.Carbon::parse($tanggal)->format('Ym').'-', $santri->count(), 5);
        $now = now();
        $oleh = ActorContext::current()?->userId;
        $baris = [];

        foreach ($santri as $i => $s) {
            $baris[] = [
                'nomor' => $nomor[$i], 'unit_id' => $unitId, 'santri_id' => $s->id, 'tagihan_jenis_id' => $jenis->id,
                'tagihan_batch_id' => $batch->id, 'periode' => $periode, 'keterangan' => $input['keterangan'] ?? null,
                'dana' => $jenis->dana->value, 'jumlah' => $nominal, 'diskon' => 0, 'terbayar' => 0,
                'tanggal' => $tanggal, 'jatuh_tempo' => $jatuhTempo, 'status' => StatusTagihan::Belum->value,
                'created_by' => $oleh, 'updated_by' => $oleh, 'created_at' => $now, 'updated_at' => $now,
            ];
        }

        foreach (array_chunk($baris, 500) as $potongan) {
            DB::table('tagihan')->insert($potongan);
        }

        $jurnal = $this->poster->posting(TagihanTerbit::entri(
            PetaAkun::muat(), $tanggal, $unitId, "Tagihan {$label} ({$santri->count()} ".istilah('santri').')',
            [['jumlah' => $total, 'akun_pendapatan_id' => $jenis->akun_pendapatan_id, 'dana' => $jenis->dana]],
            'tagihan_batch', $batch->id,
        ));

        $batch->forceFill(['jurnal_id' => $jurnal->id])->save();
        DB::table('tagihan')->where('tagihan_batch_id', $batch->id)->update(['jurnal_id' => $jurnal->id]);

        $warnings = $sudah->isNotEmpty() ? ["{$sudah->count()} ".istilah('santri').' dilewati karena sudah memiliki tagihan ini.'] : [];

        return ActionResult::ok(
            data: [
                'batch_id' => $batch->id, 'jumlah' => $santri->count(), 'dilewati' => $sudah->count(), 'nominal' => $nominal,
                'total' => $total, 'jatuh_tempo' => $jatuhTempo, 'jurnal' => $jurnal->nomor, 'label' => $label,
                'contoh' => $santri->take(5)->pluck('nama')->all(),
            ],
            subject: $batch,
            before: [],
            after: ['periode' => $periode, 'jenis' => $jenis->nama, 'jumlah_tagihan' => $santri->count(), 'total' => $total, 'jurnal' => $jurnal->nomor],
            warnings: $warnings,
            message: "{$santri->count()} tagihan {$label} diterbitkan, total ".Rupiah::format($total).'.',
        );
    }

    private function jatuhTempoBawaan(TagihanJenis $jenis, string $periode, string $tanggal): string
    {
        if ($jenis->periodik === 'bulanan') {
            return Carbon::createFromFormat('Y-m-d', $periode.'-01')->day($jenis->jatuh_tempo_hari)->toDateString();
        }

        return Carbon::parse($tanggal)->addDays(30)->toDateString();
    }
}
