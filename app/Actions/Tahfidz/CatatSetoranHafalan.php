<?php

namespace App\Actions\Tahfidz;

use App\Actions\Action;
use App\Actions\Agent\DapatDiurungkan;
use App\Actions\Tahfidz\Concerns\MenghitungCapaian;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\JejakAudit;
use App\Agent\Risk;
use App\Enums\JenisSetoran;
use App\Enums\StatusSantri;
use App\Models\Halaqah;
use App\Models\Santri;
use App\Models\SetoranHafalan;
use App\Support\AksesUnit;
use App\Support\Pembinaan\AksesPembinaan;
use App\Support\Tahfidz\HitungTahfidz;
use App\Support\Tahfidz\Mushaf;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Mencatat setoran hafalan satu atau banyak santri sekaligus (SPEC §6.7, MCP `tahfidz_catat_setoran` R1).
 * Setiap rentang surah/ayat divalidasi terhadap mushaf 6.236 ayat (D-064); juz dihitung otomatis.
 * Ziyadah yang lulus memperbarui capaian 30 juz. Pembimbing hanya untuk anggota halaqahnya (D-066).
 *
 * Input: tanggal, jenis, halaqah_id?, entri[{santri_id, surah_awal, ayat_awal, surah_akhir, ayat_akhir,
 * nilai_kelancaran, nilai_tajwid, halaman?, catatan?}] (≤ 200).
 */
final class CatatSetoranHafalan extends Action implements DapatDiurungkan
{
    use MenghitungCapaian;

    public const MAKS_ENTRI = 200;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Catat setoran hafalan';
    }

    public function permission(): string
    {
        return 'tahfidz.setoran';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        if (! parent::authorize($actor, $input)) {
            return false;
        }

        $dibimbing = AksesPembinaan::halaqah($actor);
        $halaqahId = self::id($input, 'halaqah_id');

        if ($halaqahId !== null) {
            $h = Halaqah::query()->withoutGlobalScopes(['unit', 'kelas'])->find($halaqahId);

            if ($h !== null && (! AksesUnit::boleh($actor, $h->unit_id) || ($dibimbing !== null && ! in_array($h->id, $dibimbing, true)))) {
                return false;
            }
        }

        $anggota = AksesPembinaan::santriHalaqah($actor);
        $ids = array_values(array_filter(array_map(
            fn (mixed $e): ?int => is_array($e) && is_numeric($e['santri_id'] ?? null) ? (int) $e['santri_id'] : null,
            is_array($input['entri'] ?? null) ? $input['entri'] : [],
        )));

        if ($anggota !== null) {
            return array_diff($ids, $anggota) === [];
        }

        $unit = Santri::query()->withoutGlobalScopes(['unit', 'kelas'])->whereKey($ids)->pluck('unit_id')->unique();

        return $unit->every(fn (mixed $u): bool => AksesUnit::boleh($actor, (int) $u));
    }

    public function rules(array $input): array
    {
        return [
            'tanggal' => ['required', 'date', 'before_or_equal:today'],
            'jenis' => ['required', Rule::enum(JenisSetoran::class)],
            'halaqah_id' => ['nullable', 'integer', 'exists:halaqah,id,deleted_at,NULL'],
            'entri' => ['required', 'array', 'min:1', 'max:'.self::MAKS_ENTRI],
            'entri.*.santri_id' => ['required', 'integer', 'exists:santri,id,deleted_at,NULL'],
            'entri.*.surah_awal' => ['required', 'integer', 'between:1,114'],
            'entri.*.ayat_awal' => ['required', 'integer', 'min:1'],
            'entri.*.surah_akhir' => ['required', 'integer', 'between:1,114'],
            'entri.*.ayat_akhir' => ['required', 'integer', 'min:1'],
            'entri.*.nilai_kelancaran' => ['required', 'integer', 'between:0,100'],
            'entri.*.nilai_tajwid' => ['required', 'integer', 'between:0,100'],
            'entri.*.halaman' => ['nullable', 'string', 'max:15'],
            'entri.*.catatan' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $jenis = JenisSetoran::from((string) $input['jenis']);
        $tanggal = Carbon::parse((string) $input['tanggal'])->toDateString();
        $entri = array_values((array) $input['entri']);
        $santri = Santri::query()->withoutGlobalScopes(['unit', 'kelas'])->whereKey(array_column($entri, 'santri_id'))->get()->keyBy('id');
        $galat = [];

        foreach ($entri as $i => $e) {
            [$sa, $aa, $sb, $ab] = [(int) $e['surah_awal'], (int) $e['ayat_awal'], (int) $e['surah_akhir'], (int) $e['ayat_akhir']];

            if (! Mushaf::ada($sa, $aa)) {
                $galat["entri.{$i}.ayat_awal"] = "Surah {$sa} hanya ".Mushaf::jumlahAyat($sa).' ayat.';
            } elseif (! Mushaf::ada($sb, $ab)) {
                $galat["entri.{$i}.ayat_akhir"] = "Surah {$sb} hanya ".Mushaf::jumlahAyat($sb).' ayat.';
            } elseif (Mushaf::indeks($sb, $ab) < Mushaf::indeks($sa, $aa)) {
                $galat["entri.{$i}.ayat_akhir"] = 'Akhir setoran harus setelah awal setoran.';
            }

            $s = $santri->get((int) $e['santri_id']);

            if ($s !== null && $s->status !== StatusSantri::Aktif) {
                $galat["entri.{$i}.santri_id"] = "{$s->nama} tidak aktif.";
            }
        }

        if ($galat !== []) {
            throw ValidationException::withMessages($galat);
        }

        $ids = [];
        $lulus = 0;
        $diubahCapaian = [];

        foreach ($entri as $e) {
            $s = $santri->get((int) $e['santri_id']);
            $awal = Mushaf::indeks((int) $e['surah_awal'], (int) $e['ayat_awal']);
            $akhir = Mushaf::indeks((int) $e['surah_akhir'], (int) $e['ayat_akhir']);
            $nilai = HitungTahfidz::rata((int) $e['nilai_kelancaran'], (int) $e['nilai_tajwid']);
            $ok = HitungTahfidz::lulus($nilai);

            $setoran = SetoranHafalan::query()->create([
                'unit_id' => $s?->unit_id,
                'santri_id' => (int) $e['santri_id'],
                'halaqah_id' => $input['halaqah_id'] ?? null,
                'tanggal' => $tanggal,
                'jenis' => $jenis,
                'surah_awal' => (int) $e['surah_awal'],
                'ayat_awal' => (int) $e['ayat_awal'],
                'surah_akhir' => (int) $e['surah_akhir'],
                'ayat_akhir' => (int) $e['ayat_akhir'],
                'indeks_awal' => $awal,
                'indeks_akhir' => $akhir,
                'jumlah_ayat' => $akhir - $awal + 1,
                'juz_awal' => Mushaf::juzDariIndeks($awal),
                'juz_akhir' => Mushaf::juzDariIndeks($akhir),
                'halaman' => ($e['halaman'] ?? null) ?: null,
                'nilai_kelancaran' => (int) $e['nilai_kelancaran'],
                'nilai_tajwid' => (int) $e['nilai_tajwid'],
                'predikat' => HitungTahfidz::predikat($nilai),
                'lulus' => $ok,
                'penguji_id' => $actor->userId,
                'catatan' => ($e['catatan'] ?? null) ?: null,
                'kanal' => $actor->channel->value,
            ]);
            $ids[] = $setoran->id;
            $lulus += $ok ? 1 : 0;

            if ($ok && $jenis === JenisSetoran::Ziyadah) {
                $diubahCapaian[$setoran->santri_id] = true;
            }
        }

        foreach (array_keys($diubahCapaian) as $santriId) {
            $this->hitungUlangCapaian($santriId);
        }

        $jumlah = count($entri);
        $ulang = $jumlah - $lulus;

        return ActionResult::ok(
            data: ['ids' => $ids, 'lulus' => $lulus, 'perlu_ulang' => $ulang],
            subject: count($ids) === 1 ? SetoranHafalan::query()->withoutGlobalScopes(['unit', 'kelas'])->find($ids[0]) : null,
            before: [],
            after: ['jenis' => $jenis->value, 'tanggal' => $tanggal, 'halaqah_id' => $input['halaqah_id'] ?? null, 'jumlah' => $jumlah, 'lulus' => $lulus, 'setoran_ids' => $ids],
            warnings: $ulang > 0 ? ["{$ulang} setoran di bawah nilai lulus ".pengaturan('tahfidz.nilai_lulus', 70).' — perlu diulang.'] : [],
            message: "{$jumlah} setoran {$jenis->getLabel()} tercatat ({$lulus} lulus).",
        );
    }

    /** Urungkan oleh agent pembuatnya ≤ 24 jam (D-126): setoran yang dicatat di-soft-delete & capaian dihitung ulang. */
    public function urungkan(JejakAudit $audit, Actor $actor): ActionResult
    {
        $ids = array_map('intval', (array) ($audit->after['setoran_ids'] ?? []));
        $setoran = SetoranHafalan::query()->withoutGlobalScopes(['unit', 'kelas'])->whereIn('id', $ids)->get();

        foreach ($setoran as $s) {
            $s->forceFill(['alasan_batal' => 'Diurungkan AI agent pembuatnya.'])->save();
            $s->delete();
        }

        foreach ($setoran->pluck('santri_id')->unique() as $santriId) {
            $this->hitungUlangCapaian((int) $santriId);
        }

        return ActionResult::ok(data: ['dibatalkan' => $setoran->count()], before: ['setoran_ids' => $ids], after: ['dibatalkan' => true],
            message: $setoran->count().' setoran diurungkan.');
    }
}
