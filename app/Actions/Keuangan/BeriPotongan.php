<?php

namespace App\Actions\Keuangan;

use App\Accounting\JurnalPoster;
use App\Accounting\PetaAkun;
use App\Accounting\PostingRules\PotonganTagihan;
use App\Accounting\Rupiah;
use App\Accounting\Subledger;
use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\JenisPotongan;
use App\Enums\StatusTagihan;
use App\Models\Tagihan;
use App\Models\TagihanPotongan;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Diskon/beasiswa/subsidi pada satu tagihan (SPEC §6.11): jurnal sendiri, mengurangi sisa tagihan. R2.
 *
 * Input: tagihan_id, jenis, jumlah, keterangan, tanggal?
 */
final class BeriPotongan extends Action
{
    use CakupanUnit;

    public function __construct(private readonly JurnalPoster $poster) {}

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Beri diskon/beasiswa/subsidi';
    }

    public function permission(): string
    {
        return 'tagihan.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, Tagihan::class, self::id($input, 'tagihan_id'));
    }

    public function rules(array $input): array
    {
        return [
            'tagihan_id' => ['required', 'integer', 'exists:tagihan,id,deleted_at,NULL'],
            'jenis' => ['required', Rule::enum(JenisPotongan::class)],
            'jumlah' => ['required', 'integer', 'min:1'],
            'keterangan' => ['required', 'string', 'min:3', 'max:200'],
            'tanggal' => ['nullable', 'date_format:Y-m-d'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $tagihan = Tagihan::query()->withoutGlobalScopes(['unit'])->lockForUpdate()->findOrFail((int) $input['tagihan_id']);
        $jumlah = (int) $input['jumlah'];

        if (! in_array($tagihan->status, [StatusTagihan::Belum, StatusTagihan::Sebagian], true)) {
            throw ValidationException::withMessages(['tagihan_id' => "Tagihan {$tagihan->nomor} sudah {$tagihan->status->getLabel()}."]);
        }

        if ($jumlah > $tagihan->sisa()) {
            throw ValidationException::withMessages(['jumlah' => 'Potongan melebihi sisa tagihan ('.Rupiah::format($tagihan->sisa()).').']);
        }

        $jenis = JenisPotongan::from((string) $input['jenis']);
        $potongan = TagihanPotongan::query()->create([
            'tagihan_id' => $tagihan->id,
            'unit_id' => $tagihan->unit_id,
            'jenis' => $jenis,
            'jumlah' => $jumlah,
            'keterangan' => trim((string) $input['keterangan']),
            'status' => 'aktif',
        ]);

        $jurnal = $this->poster->posting(PotonganTagihan::entri(
            PetaAkun::muat(), (string) ($input['tanggal'] ?? Carbon::today()->toDateString()), $tagihan->unit_id, $jenis, $jumlah, $tagihan->dana,
            "{$jenis->getLabel()} {$tagihan->nomor} — {$tagihan->santri->nama}", $potongan->id, $tagihan->santri_id,
        ));

        $potongan->forceFill(['jurnal_id' => $jurnal->id])->save();
        $tagihan = Subledger::hitungUlang($tagihan->id);

        return ActionResult::ok(
            data: ['id' => $potongan->id, 'jurnal' => $jurnal->nomor, 'sisa' => $tagihan->sisa()],
            subject: $potongan,
            before: [],
            after: ['tagihan' => $tagihan->nomor, 'jenis' => $jenis->value, 'jumlah' => $jumlah, 'jurnal' => $jurnal->nomor],
            message: "{$jenis->getLabel()} ".Rupiah::format($jumlah).' dicatat. Sisa tagihan '.Rupiah::format($tagihan->sisa()).'.',
        );
    }
}
