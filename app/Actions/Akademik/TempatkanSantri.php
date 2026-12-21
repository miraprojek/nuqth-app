<?php

namespace App\Actions\Akademik;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusKelasSantri;
use App\Enums\StatusSantri;
use App\Enums\TipeRombel;
use App\Models\Kelas;
use App\Models\KelasSantri;
use App\Models\Santri;
use App\Queries\BentrokJadwal;
use App\Support\Akademik\AnggotaRombel;
use App\Support\AksesUnit;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Menempatkan santri ke kelas pada tahun ajaran yang sama (SPEC §7.3 kelas_santri).
 * Santri yang sudah berada di kelas lain bertipe sama pada tahun ajaran ini dipindahkan (riwayat lama
 * ditutup "pindah"); perpindahan antar-tahun ajaran memakai Kenaikan Kelas. Rombel kedua (pondok ↔ formal,
 * boleh lintas unit) ditambahkan tanpa menutup rombel pertamanya, asal jadwalnya tidak berbenturan (D-136). R2.
 */
final class TempatkanSantri extends Action
{
    use CakupanUnit;

    public function __construct(private readonly BentrokJadwal $bentrok) {}

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Tempatkan santri di kelas';
    }

    public function permission(): string
    {
        return 'kelas.anggota';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, Kelas::class, self::id($input, 'kelas_id'));
    }

    public function rules(array $input): array
    {
        return [
            'kelas_id' => ['required', 'integer', Rule::exists('kelas', 'id')->whereNull('deleted_at')],
            'santri_ids' => ['required', 'array', 'min:1', 'max:200'],
            'santri_ids.*' => ['integer', 'distinct', Rule::exists('santri', 'id')->whereNull('deleted_at')],
            'tanggal' => ['sometimes', 'date'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $kelas = Kelas::query()->with('tahunAjaran')->findOrFail($input['kelas_id']);
        $tanggal = (string) ($input['tanggal'] ?? now()->toDateString());

        if ($kelas->tahunAjaran->isDitutup()) {
            throw ValidationException::withMessages(['kelas_id' => 'Tahun ajaran kelas ini sudah ditutup.']);
        }

        /** @var list<int> $ids */
        $ids = array_map('intval', $input['santri_ids']);
        $santri = Santri::query()->withoutGlobalScopes()->with(['unit' => fn ($q) => $q->withoutGlobalScopes()])->whereIn('id', $ids)->get()->keyBy('id');
        $semuaAktif = KelasSantri::query()->whereIn('santri_id', $ids)->where('status', StatusKelasSantri::Aktif->value)->get();
        $aktif = $semuaAktif->filter(fn (KelasSantri $b): bool => $b->tipe_rombel === $kelas->tipe_rombel)->keyBy('santri_id');
        $rombelLain = $semuaAktif->filter(fn (KelasSantri $b): bool => $b->tipe_rombel !== $kelas->tipe_rombel)->pluck('kelas_id', 'santri_id');
        /** @var array<int, string|null> $benturan rombel lain => pesan */
        $benturan = [];

        $galat = [];
        $baru = [];

        foreach ($ids as $i => $id) {
            $s = $santri[$id];
            $lama = $aktif[$id] ?? null;

            // Rombel di unit lain hanya boleh sebagai rombel kedua: tipenya berbeda dari jalur unit asal santri.
            $rombelKedua = TipeRombel::bawaan($s->unit->jenjang) !== $kelas->tipe_rombel && AksesUnit::boleh($actor, $s->unit_id);

            if ($s->unit_id !== $kelas->unit_id && ! $rombelKedua) {
                $galat["santri_ids.{$i}"] = "{$s->nama} terdaftar di unit lain. Gunakan Mutasi pindah unit.";
            } elseif ($s->status !== StatusSantri::Aktif) {
                $galat["santri_ids.{$i}"] = "{$s->nama} berstatus {$s->status->getLabel()}.";
            } elseif ($lama !== null && $lama->kelas_id === $kelas->id) {
                continue; // sudah di kelas ini
            } elseif ($lama !== null && $lama->tahun_ajaran_id !== $kelas->tahun_ajaran_id) {
                $galat["santri_ids.{$i}"] = "{$s->nama} masih aktif di kelas tahun ajaran lain. Gunakan Kenaikan Kelas.";
            } elseif (isset($rombelLain[$id]) && ($bentur = $benturan[$rombelLain[$id]] ??= $this->bentrok->antarKelas($kelas->id, $rombelLain[$id])) !== null) {
                $galat["santri_ids.{$i}"] = "{$s->nama}: jadwal {$bentur}.";
            } else {
                $baru[] = $id;
            }
        }

        if ($galat !== []) {
            throw ValidationException::withMessages($galat);
        }

        $terisi = $kelas->jumlahAnggotaAktif();

        if ($terisi + count($baru) > $kelas->kapasitas) {
            throw ValidationException::withMessages([
                'santri_ids' => "Kapasitas kelas {$kelas->nama} {$kelas->kapasitas}, sudah terisi {$terisi}; tidak cukup untuk ".count($baru).' santri.',
            ]);
        }

        foreach ($baru as $id) {
            $lama = $aktif[$id] ?? null;

            $lama?->update(['status' => StatusKelasSantri::Pindah, 'selesai' => $tanggal, 'keterangan' => "Pindah ke kelas {$kelas->nama}"]);

            KelasSantri::query()->create([
                'kelas_id' => $kelas->id,
                'santri_id' => $id,
                'tahun_ajaran_id' => $kelas->tahun_ajaran_id,
                'status' => StatusKelasSantri::Aktif,
                'mulai' => $tanggal,
            ]);
            AnggotaRombel::segarkanUtama($santri[$id]);
        }

        return ActionResult::ok(
            data: ['kelas_id' => $kelas->id, 'ditempatkan' => $baru],
            subject: $baru === [] ? null : $kelas,
            before: [],
            after: $baru === [] ? [] : ['santri_ids' => $baru],
            warnings: $baru === [] ? ['Semua santri sudah berada di kelas ini.'] : [],
            message: count($baru).' santri ditempatkan di kelas '.$kelas->nama.'.',
        );
    }
}
