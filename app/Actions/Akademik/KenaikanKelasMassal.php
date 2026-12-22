<?php

namespace App\Actions\Akademik;

use App\Actions\Action;
use App\Actions\Alumni\KonversiAlumni;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\ProgramTmi;
use App\Enums\StatusKelasSantri;
use App\Enums\StatusSantri;
use App\Models\Kelas;
use App\Models\KelasSantri;
use App\Models\Santri;
use App\Queries\BentrokJadwal;
use App\Support\Akademik\AnggotaRombel;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Proses massal naik/tinggal/lulus satu kelas ke tahun ajaran berikutnya (SPEC §6.1).
 * Pratinjau = jalankan dengan dry_run (hasil sama, tidak tersimpan). R3.
 *
 * Dua jalur (D-137): hanya baris rombel asal yang ditutup; rombel jalur lain tidak tersentuh. Lulus dari satu jalur
 * tidak meluluskan santri yang masih punya rombel aktif di jalur lain. Serentak dua jalur: KenaikanDuaJalur.
 *
 * Input: kelas_asal_id, tanggal?, items[] = {santri_id, aksi: naik|tinggal|lulus, kelas_tujuan_id?}.
 */
final class KenaikanKelasMassal extends Action
{
    use CakupanUnit;

    public const AKSI = ['naik', 'tinggal', 'lulus'];

    public function __construct(private readonly BentrokJadwal $bentrok, private readonly KonversiAlumni $alumni) {}

    public function risk(): Risk
    {
        return Risk::R3;
    }

    public function title(): string
    {
        return 'Kenaikan kelas massal';
    }

    public function permission(): string
    {
        return 'kenaikan_kelas.run';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, Kelas::class, self::id($input, 'kelas_asal_id'));
    }

    public function rules(array $input): array
    {
        return [
            'kelas_asal_id' => ['required', 'integer', Rule::exists('kelas', 'id')->whereNull('deleted_at')],
            'tanggal' => ['sometimes', 'date'],
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.santri_id' => ['required', 'integer', 'distinct'],
            'items.*.aksi' => ['required', Rule::in(self::AKSI)],
            'items.*.kelas_tujuan_id' => ['required_unless:items.*.aksi,lulus', 'nullable', 'integer', Rule::exists('kelas', 'id')->whereNull('deleted_at')],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $asal = Kelas::query()->withoutGlobalScopes()->with('tahunAjaran')->findOrFail($input['kelas_asal_id']);
        $tanggal = isset($input['tanggal']) ? Carbon::parse((string) $input['tanggal'])->toDateString() : now()->toDateString();

        /** @var list<array{santri_id: int|string, aksi: string, kelas_tujuan_id?: int|string|null}> $items */
        $items = $input['items'];
        $santriIds = array_map(fn (array $i): int => (int) $i['santri_id'], $items);
        $tujuanIds = array_values(array_unique(array_filter(array_map(fn (array $i): ?int => isset($i['kelas_tujuan_id']) ? (int) $i['kelas_tujuan_id'] : null, $items))));

        $anggota = KelasSantri::query()->with('santri')->where('kelas_id', $asal->id)
            ->where('status', StatusKelasSantri::Aktif->value)->whereIn('santri_id', $santriIds)->get()->keyBy('santri_id');
        $tujuan = Kelas::query()->withoutGlobalScopes()->with('tahunAjaran')->whereIn('id', $tujuanIds)->get()->keyBy('id');

        $rombelLain = KelasSantri::query()->whereIn('santri_id', $santriIds)->where('status', StatusKelasSantri::Aktif->value)
            ->where('kelas_id', '!=', $asal->id)->pluck('kelas_id', 'santri_id');
        /** @var array<string, string|null> $benturan */
        $benturan = [];
        $galat = [];
        $tambahan = [];

        foreach ($items as $i => $item) {
            $sid = (int) $item['santri_id'];
            $row = $anggota[$sid] ?? null;
            $k = isset($item['kelas_tujuan_id']) ? ($tujuan[(int) $item['kelas_tujuan_id']] ?? null) : null;

            $pesan = match (true) {
                $row === null => 'bukan anggota aktif kelas '.$asal->nama.'.',
                $item['aksi'] === 'lulus' => null,
                $k === null => 'kelas tujuan wajib diisi.',
                $k->unit_id !== $asal->unit_id => "kelas tujuan {$k->nama} milik unit lain.",
                $k->tipe_rombel !== $asal->tipe_rombel => "kelas tujuan {$k->nama} bukan rombel {$asal->tipe_rombel->getLabel()}.",
                $k->program !== $asal->program => "kelas tujuan {$k->nama} bukan program {$asal->program?->getLabel()}.",
                $k->tahunAjaran->isDitutup() => "tahun ajaran kelas {$k->nama} sudah ditutup.",
                $k->tahunAjaran->mulai->lte($asal->tahunAjaran->mulai) => "kelas {$k->nama} bukan tahun ajaran berikutnya.",
                $item['aksi'] === 'naik' && $k->tingkat <= $asal->tingkat => "naik kelas harus ke tingkat lebih tinggi dari {$asal->tingkat}.",
                $item['aksi'] === 'naik' && $asal->program === ProgramTmi::Intensif && $k->tingkat !== $asal->program->berikutnya($asal->tingkat) => "dari {$asal->labelTingkat()} hanya boleh naik ke tingkat Intensif berikutnya (1 Int → 3 Int → 6 Int).",
                $item['aksi'] === 'tinggal' && $k->tingkat !== $asal->tingkat => "tinggal kelas harus ke tingkat yang sama ({$asal->tingkat}).",
                default => null,
            };

            $lain = $rombelLain[$sid] ?? null;

            if ($pesan === null && $k !== null && $item['aksi'] !== 'lulus' && $lain !== null) {
                $bentur = $benturan[$k->id.':'.$lain] ??= $this->bentrok->antarKelas($k->id, $lain);
                $pesan = $bentur === null ? null : "jadwal {$bentur}.";
            }

            if ($pesan !== null) {
                $nama = $row?->santri->nama ?? "Santri #{$sid}";
                $galat["items.{$i}"] = "{$nama}: {$pesan}";
            } elseif ($k !== null) {
                $tambahan[$k->id] = ($tambahan[$k->id] ?? 0) + 1;
            }
        }

        foreach ($tambahan as $kelasId => $jumlah) {
            $k = $tujuan[$kelasId];
            $terisi = $k->jumlahAnggotaAktif();

            if ($terisi + $jumlah > $k->kapasitas) {
                $galat["kelas_tujuan.{$kelasId}"] = "Kelas {$k->nama} tidak cukup: terisi {$terisi}, ditambah {$jumlah}, kapasitas {$k->kapasitas}.";
            }
        }

        if ($galat !== []) {
            throw ValidationException::withMessages($galat);
        }

        $ringkasan = ['naik' => 0, 'tinggal' => 0, 'lulus' => 0];
        $perTujuan = [];

        foreach ($items as $item) {
            $row = $anggota[(int) $item['santri_id']];
            $aksi = (string) $item['aksi'];
            $status = StatusKelasSantri::from($aksi);
            $ringkasan[$aksi]++;

            $row->update(['status' => $status, 'selesai' => $tanggal]);

            if ($aksi === 'lulus') {
                if (isset($rombelLain[$row->santri_id])) {
                    AnggotaRombel::segarkanUtama($row->santri);
                } else {
                    $row->santri->update(['status' => StatusSantri::Lulus, 'tanggal_keluar' => $tanggal, 'kelas_id' => null]);
                    $this->alumni->konversi($row->santri);
                }

                continue;
            }

            $k = $tujuan[(int) $item['kelas_tujuan_id']];
            KelasSantri::query()->create([
                'kelas_id' => $k->id,
                'santri_id' => $row->santri_id,
                'tahun_ajaran_id' => $k->tahun_ajaran_id,
                'status' => StatusKelasSantri::Aktif,
                'mulai' => $tanggal,
            ]);
            AnggotaRombel::segarkanUtama($row->santri);
            $perTujuan[$k->nama] = ($perTujuan[$k->nama] ?? 0) + 1;
        }

        ksort($perTujuan);

        return ActionResult::ok(
            data: ['kelas_asal' => $asal->nama, 'ringkasan' => $ringkasan, 'per_tujuan' => $perTujuan],
            subject: $asal,
            before: ['kelas' => $asal->nama, 'anggota_aktif' => count($items)],
            after: ['ringkasan' => $ringkasan, 'per_tujuan' => $perTujuan, 'santri_ids' => $santriIds],
            message: "Kelas {$asal->nama}: {$ringkasan['naik']} naik, {$ringkasan['tinggal']} tinggal, {$ringkasan['lulus']} lulus.",
        );
    }

    /**
     * Saran awal untuk halaman Kenaikan Kelas: tingkat akhir unit → lulus, selainnya naik ke
     * kelas tingkat berikutnya (Intensif: 1 → 3 → 6) dengan huruf rombel sama bila ada (7A → 8A, X TKJ 1 → XI TKJ 1).
     *
     * @param  iterable<Kelas>  $kelasTujuan
     * @return array{aksi: string, kelas_tujuan_id: int|null}
     */
    public static function saran(Kelas $asal, iterable $kelasTujuan, int $tingkatAkhir): array
    {
        if ($asal->tingkat >= $tingkatAkhir) {
            return ['aksi' => 'lulus', 'kelas_tujuan_id' => null];
        }

        $akhiran = self::akhiran($asal->nama);
        $berikut = $asal->program?->berikutnya($asal->tingkat) ?? $asal->tingkat + 1;
        $kandidat = null;

        foreach ($kelasTujuan as $k) {
            if ($k->tingkat !== $berikut || $k->tipe_rombel !== $asal->tipe_rombel || $k->program !== $asal->program) {
                continue;
            }

            if (self::akhiran($k->nama) === $akhiran) {
                return ['aksi' => 'naik', 'kelas_tujuan_id' => $k->id];
            }

            $kandidat ??= $k->id;
        }

        return ['aksi' => 'naik', 'kelas_tujuan_id' => $kandidat];
    }

    /** Nama kelas tanpa angka tingkatnya: 7A → A, X TKJ 1 → TKJ 1. */
    private static function akhiran(string $nama): string
    {
        return (string) preg_replace('/^(\d+|[IVX]+(?=\s))/', '', $nama);
    }

    /**
     * Santri aktif di kelas asal untuk daftar pratinjau.
     *
     * @return Collection<int, Santri>
     */
    public static function anggota(Kelas $asal): Collection
    {
        return Santri::query()->anggotaRombel($asal->id)->where('status', StatusSantri::Aktif->value)->orderBy('nama')->get();
    }
}
