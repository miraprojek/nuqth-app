<?php

namespace App\Actions\Akademik;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusKelasSantri;
use App\Enums\StatusSantri;
use App\Models\Kelas;
use App\Models\KelasSantri;
use App\Models\Santri;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Proses massal naik/tinggal/lulus satu kelas ke tahun ajaran berikutnya (SPEC §6.1).
 * Pratinjau = jalankan dengan dry_run (hasil sama, tidak tersimpan). R3.
 *
 * Input: kelas_asal_id, tanggal?, items[] = {santri_id, aksi: naik|tinggal|lulus, kelas_tujuan_id?}.
 */
final class KenaikanKelasMassal extends Action
{
    use CakupanUnit;

    public const AKSI = ['naik', 'tinggal', 'lulus'];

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
                $k->tahunAjaran->isDitutup() => "tahun ajaran kelas {$k->nama} sudah ditutup.",
                $k->tahunAjaran->mulai->lte($asal->tahunAjaran->mulai) => "kelas {$k->nama} bukan tahun ajaran berikutnya.",
                $item['aksi'] === 'naik' && $k->tingkat <= $asal->tingkat => "naik kelas harus ke tingkat lebih tinggi dari {$asal->tingkat}.",
                $item['aksi'] === 'tinggal' && $k->tingkat !== $asal->tingkat => "tinggal kelas harus ke tingkat yang sama ({$asal->tingkat}).",
                default => null,
            };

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
                $row->santri->update(['status' => StatusSantri::Lulus, 'tanggal_keluar' => $tanggal, 'kelas_id' => null]);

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
            $row->santri->update(['kelas_id' => $k->id]);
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
     * kelas tingkat+1 dengan huruf rombel sama bila ada (7A → 8A).
     *
     * @param  iterable<Kelas>  $kelasTujuan
     * @return array{aksi: string, kelas_tujuan_id: int|null}
     */
    public static function saran(Kelas $asal, iterable $kelasTujuan, int $tingkatAkhir): array
    {
        if ($asal->tingkat >= $tingkatAkhir) {
            return ['aksi' => 'lulus', 'kelas_tujuan_id' => null];
        }

        $akhiran = preg_replace('/^\d+/', '', $asal->nama);
        $kandidat = null;

        foreach ($kelasTujuan as $k) {
            if ($k->tingkat !== $asal->tingkat + 1) {
                continue;
            }

            if (preg_replace('/^\d+/', '', $k->nama) === $akhiran) {
                return ['aksi' => 'naik', 'kelas_tujuan_id' => $k->id];
            }

            $kandidat ??= $k->id;
        }

        return ['aksi' => 'naik', 'kelas_tujuan_id' => $kandidat];
    }

    /**
     * Santri aktif di kelas asal untuk daftar pratinjau.
     *
     * @return Collection<int, Santri>
     */
    public static function anggota(Kelas $asal): Collection
    {
        return Santri::query()->where('kelas_id', $asal->id)->where('status', StatusSantri::Aktif->value)->orderBy('nama')->get();
    }
}
