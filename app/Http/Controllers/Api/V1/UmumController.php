<?php

namespace App\Http\Controllers\Api\V1;

use App\Api\Format;
use App\Api\Katalog;
use App\Checkers\HasilKerja;
use App\Checkers\PenandaKerja;
use App\Enums\StatusKehadiran;
use App\Enums\StatusSantri;
use App\Models\AbsensiHarian;
use App\Models\Kelas;
use App\Models\Pegawai;
use App\Models\RaporPondokSnapshot;
use App\Models\Santri;
use App\Models\TokenApi;
use App\Models\User;
use App\Queries\RekapKehadiran;
use App\Support\AksesUnit;
use App\Support\FeatureFlags;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Endpoint umum: token, dasbor, antrean kerja, rekap kehadiran, status sistem, pegawai. */
final class UmumController extends ApiController
{
    public function me(Request $request): JsonResponse
    {
        /** @var TokenApi $token */
        $token = $request->attributes->get('token_api');
        /** @var User $user */
        $user = $token->pemilik;

        return $this->satu([
            'id' => $token->id, 'nama' => $token->name, 'skop' => $token->skop(),
            'kedaluwarsa_pada' => Format::waktu($token->expires_at), 'terakhir_dipakai_pada' => Format::waktu($token->last_used_at),
            'pemilik' => ['id' => $user->id, 'nama' => $user->name, 'peran' => $user->getRoleNames()->values()->all()],
        ]);
    }

    public function dasbor(Request $request): JsonResponse
    {
        $hariIni = AbsensiHarian::query()->whereDate('tanggal', today())->selectRaw('count(*) as n, sum(case when status in (?, ?) then 1 else 0 end) as h', [StatusKehadiran::Hadir->value, StatusKehadiran::Dispensasi->value])->first();
        $ids = AksesUnit::ids($this->actor($request));
        $snapshot = RaporPondokSnapshot::query()->where('cakupan', $ids === null ? 'semua' : 'unit:'.implode(',', $ids))->latest('tanggal')->first();
        $n = (int) ($hariIni?->getAttribute('n') ?? 0);
        $h = (int) ($hariIni?->getAttribute('h') ?? 0);

        return $this->satu([
            'santri_aktif' => Santri::query()->where('status', StatusSantri::Aktif->value)->count(),
            'pegawai_aktif' => Pegawai::query()->where('is_aktif', true)->count(),
            'kelas' => Kelas::query()->whereHas('tahunAjaran', fn (Builder $q) => $q->where('is_aktif', true))->count(),
            'hadir_hari_ini_persen' => $n === 0 ? null : round($h / $n * 100, 1),
            'rapor_pondok' => $snapshot === null ? null : [
                'tanggal' => Format::tanggal($snapshot->tanggal), 'skor' => $snapshot->skor, 'bidang_cukup' => $snapshot->bidang_cukup,
                'rincian' => collect($snapshot->rincian)->map(fn (array $r, string $kode): array => ['kode' => $kode, 'skor' => $r['skor'], 'cukup' => $r['cukup']])->values()->all(),
            ],
        ]);
    }

    public function antrean(Request $request, PenandaKerja $penanda): JsonResponse
    {
        return $this->json(['data' => array_map(fn (HasilKerja $h): array => [
            'kunci' => $h->key, 'judul' => $h->title, 'jumlah' => $h->jumlah, 'lampu' => $h->lampu->value, 'tautan' => $h->url,
        ], $penanda->untuk($this->actor($request)))]);
    }

    public function laporanKehadiran(Request $request, RekapKehadiran $rekap): JsonResponse
    {
        $this->wajibIzin($request, 'absensi.view');
        $selesai = $this->filterTanggal($request, 'selesai') ?? CarbonImmutable::today();
        $mulai = $this->filterTanggal($request, 'mulai') ?? $selesai->subDays(29);

        if ($mulai->greaterThan($selesai) || $mulai->diffInDays($selesai) > 61) {
            throw ValidationException::withMessages(['filter.mulai' => 'Rentang tanggal harus 1–62 hari.']);
        }

        $kelas = Kelas::query()->whereHas('tahunAjaran', fn (Builder $q) => $q->where('is_aktif', true))
            ->when($this->filterId($request, 'kelas_id'), fn (Builder $q, int $id) => $q->whereKey($id))
            ->when($this->filterId($request, 'unit_id'), fn (Builder $q, int $id) => $q->where('unit_id', $id))
            ->pluck('id')->map(fn (mixed $id): int => (int) $id)->all();

        return $this->json(['data' => $kelas === [] ? [] : $rekap->perKelas($kelas, $mulai, $selesai)]);
    }

    public function status(FeatureFlags $flags): JsonResponse
    {
        return $this->satu([
            'aplikasi' => (string) config('app.name'), 'versi_api' => Katalog::VERSI, 'waktu_server' => (string) Format::waktu(now()),
            'zona_waktu' => (string) config('app.timezone'), 'modul_aktif' => array_keys(array_filter($flags->all())),
        ]);
    }

    public function pegawai(Request $request): JsonResponse
    {
        $this->wajibIzin($request, 'pegawai.view');
        $cari = $this->cari($request);

        $q = Pegawai::query()->with(['user', 'unit'])
            ->when($this->filterId($request, 'unit_id'), fn (Builder $q, int $id) => $q->where('unit_id', $id))
            ->when($this->filterTeks($request, 'jenis'), fn (Builder $q, string $v) => $q->where('jenis', $v))
            ->when($request->input('filter.aktif') !== null, fn (Builder $q) => $q->where('is_aktif', filter_var($request->input('filter.aktif'), FILTER_VALIDATE_BOOL)))
            ->when($cari, fn (Builder $q, string $c) => $q->where(fn (Builder $w) => $w->where('niy', 'like', "%{$c}%")->orWhereHas('user', fn (Builder $u) => $u->where('name', 'like', "%{$c}%"))))
            ->orderBy('id');

        return $this->koleksi($request, $q, fn (Pegawai $p): array => Format::pegawai($p));
    }
}
