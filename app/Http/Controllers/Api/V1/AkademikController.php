<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Absensi\CatatAbsensiHarian;
use App\Actions\Absensi\IsiJurnalMengajar;
use App\Actions\Akademik\Nilai\SimpanNilai;
use App\Agent\ActionResult;
use App\Api\Format;
use App\Models\AbsensiHarian;
use App\Models\Jadwal;
use App\Models\JurnalMengajar;
use App\Models\Kelas;
use App\Models\Mapel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Akademik: kelas, mapel, jadwal, absensi harian, jurnal mengajar, nilai. */
final class AkademikController extends ApiController
{
    public function kelas(Request $request): JsonResponse
    {
        $this->wajibIzin($request, 'kelas.view');
        $ta = $this->filterId($request, 'tahun_ajaran_id');

        $q = Kelas::query()->with(['unit', 'waliKelas.user'])->withCount(['santri as santri_aktif_count' => fn (Builder $s) => $s->where('status', 'aktif')])
            ->when($ta, fn (Builder $q, int $id) => $q->where('tahun_ajaran_id', $id), fn (Builder $q) => $q->whereHas('tahunAjaran', fn (Builder $t) => $t->where('is_aktif', true)))
            ->when($this->filterId($request, 'unit_id'), fn (Builder $q, int $id) => $q->where('unit_id', $id))
            ->orderBy('id');

        return $this->koleksi($request, $q, fn (Kelas $k): array => Format::kelas($k));
    }

    public function mapel(Request $request): JsonResponse
    {
        $this->wajibIzin($request, 'mapel.view');
        $q = Mapel::query()->with('unit')->when($this->filterId($request, 'unit_id'), fn (Builder $q, int $id) => $q->where('unit_id', $id))->orderBy('id');

        return $this->koleksi($request, $q, fn (Mapel $m): array => Format::mapel($m));
    }

    public function jadwal(Request $request): JsonResponse
    {
        $this->wajibIzin($request, 'jadwal.view');
        $q = Jadwal::query()->whereHas('kelas')->with(['kelas', 'mapelKelas.mapel', 'jamPelajaran', 'ruang'])
            ->when($this->filterId($request, 'kelas_id'), fn (Builder $q, int $id) => $q->where('kelas_id', $id))
            ->when($this->filterTeks($request, 'hari'), fn (Builder $q, string $h) => $q->where('hari', $h))
            ->orderBy('id');

        return $this->koleksi($request, $q, fn (Jadwal $j): array => Format::jadwal($j));
    }

    public function absensiHarian(Request $request): JsonResponse
    {
        $this->wajibIzin($request, 'absensi.view');
        $tanggal = $this->filterTanggal($request, 'tanggal') ?? today()->toImmutable();

        $q = AbsensiHarian::query()->with(['santri', 'kelas'])->whereDate('tanggal', $tanggal)
            ->when($this->filterId($request, 'kelas_id'), fn (Builder $q, int $id) => $q->where('kelas_id', $id))
            ->when($this->filterId($request, 'santri_id'), fn (Builder $q, int $id) => $q->where('santri_id', $id))
            ->when($this->filterTeks($request, 'status'), fn (Builder $q, string $s) => $q->where('status', $s))
            ->orderBy('id');

        return $this->koleksi($request, $q, fn (AbsensiHarian $a): array => Format::absensiHarian($a));
    }

    public function catatAbsensiHarian(Request $request): JsonResponse
    {
        $input = $request->all();
        // Bukti foto/berkas hanya lewat panel (unggahan tervalidasi), tidak lewat jalur teks API.
        if (is_array($input['entri'] ?? null)) {
            $input['entri'] = array_map(fn (mixed $e): mixed => is_array($e) ? array_diff_key($e, ['bukti' => true]) : $e, $input['entri']);
        }

        return $this->jalankan($request, app(CatatAbsensiHarian::class), $input);
    }

    public function isiJurnal(Request $request): JsonResponse
    {
        return $this->jalankan($request, app(IsiJurnalMengajar::class), $request->all(),
            fn (ActionResult $h): array => Format::jurnalMengajar(JurnalMengajar::query()->withoutGlobalScopes()->findOrFail((int) $h->data['id'])));
    }

    public function simpanNilai(Request $request): JsonResponse
    {
        return $this->jalankan($request, app(SimpanNilai::class), $request->all());
    }
}
