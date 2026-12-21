<?php

namespace App\Filament\Pages;

use App\Actions\Absensi\CatatAbsensiHarian;
use App\Actions\Absensi\CatatAbsensiSesi;
use App\Actions\Absensi\IsiJurnalMengajar;
use App\Actions\Absensi\KoreksiAbsensi;
use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\ActionRunner;
use App\Enums\StatusKehadiran;
use App\Enums\StatusSantri;
use App\Filament\Support\Aksi;
use App\Models\AbsensiHarian;
use App\Models\AbsensiSesi;
use App\Models\IzinSantri;
use App\Models\Jadwal;
use App\Models\JurnalMengajar;
use App\Models\Kelas;
use App\Models\Santri;
use App\Queries\HariEfektif;
use App\Queries\IzinBerjalan;
use App\Queries\KartuSantri;
use App\Support\Akademik\KonteksRombel;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Renderless;
use Livewire\Attributes\Url;

/**
 * Layar absen satu kelas, mobile-first (target < 30 detik di HP, SPEC §2 prinsip 5):
 * semua santri bawaan Hadir, ketuk pengecualian, satu tombol Simpan sekaligus menyimpan jurnal.
 * Status disimpan di browser (Alpine) sampai Simpan — tidak ada round-trip per ketukan.
 *
 * ?jadwal=ID → absen sesi; ?kelas=ID → absen harian. ?tanggal=Y-m-d (lampau) → Koreksi Absensi.
 */
class AbsenKelas extends Page
{
    protected static ?string $slug = 'absen/kelas';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.pages.kehadiran.absen-kelas';

    protected Width|string|null $maxContentWidth = Width::ThreeExtraLarge;

    #[Url, Locked]
    public ?int $jadwal = null;

    #[Url, Locked]
    public ?int $kelas = null;

    #[Url, Locked]
    public ?string $tanggal = null;

    #[Locked]
    public bool $koreksi = false;

    public string $materi = '';

    public string $catatan = '';

    public string $alasan = '';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user !== null && ($user->can('absensi.catat_sesi') || $user->can('absensi.catat_harian') || $user->can('absensi.koreksi'));
    }

    public function mount(): void
    {
        $hariIni = Carbon::today()->toDateString();
        $this->tanggal = $this->tanggal !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->tanggal) ? $this->tanggal : $hariIni;
        abort_if($this->tanggal > $hariIni, 422, 'Tanggal belum terjadi.');
        abort_if($this->jadwal === null && $this->kelas === null, 404);

        $actor = Aksi::actor();
        $catat = $this->jadwal !== null ? app(CatatAbsensiSesi::class) : app(CatatAbsensiHarian::class);
        $bolehCatat = $this->tanggal === $hariIni && $actor->can($catat->permission()) && $catat->authorize($actor, $this->inputDasar());
        $koreksi = app(KoreksiAbsensi::class);
        $bolehKoreksi = $actor->can($koreksi->permission()) && $koreksi->authorize($actor, $this->inputKoreksi());

        abort_unless($bolehCatat || $bolehKoreksi, 403);
        $this->koreksi = ! $bolehCatat;

        if ($this->jadwal !== null) {
            $jurnal = $this->jurnal();
            $this->materi = (string) $jurnal?->materi;
            $this->catatan = (string) $jurnal?->catatan;
        }
    }

    public function getTitle(): string
    {
        $j = $this->jadwalModel();

        return $j !== null ? $j->mapelKelas->mapel->nama.' · '.$j->kelas->nama : 'Absen harian · '.$this->kelasModel()?->nama;
    }

    public function getSubheading(): string
    {
        $tgl = Carbon::parse((string) $this->tanggal)->translatedFormat('l, j F Y');
        $j = $this->jadwalModel();

        return $j !== null ? $tgl.' · '.substr($j->jamPelajaran->mulai, 0, 5).'–'.substr($j->jamPelajaran->selesai, 0, 5) : $tgl;
    }

    /** Dipanggil dari kamera/pemindai USB: cari santri kelas ini dari isi QR, tanpa menulis apa pun. */
    /** @return array{id: int, nama: string}|null */
    #[Renderless]
    public function cariKartu(string $kode): ?array
    {
        $santri = app(KartuSantri::class)->diKelas($kode, (int) $this->kelasModel()?->id);

        return $santri === null ? null : ['id' => $santri->id, 'nama' => $santri->nama];
    }

    /**
     * @param  array<int|string, string>  $status  santri_id => hadir|sakit|izin|alpa|dispensasi
     * @param  array<int|string, string|null>  $keterangan
     * @param  array<int|string, string>  $metode  santri_id => manual|qr
     */
    public function simpan(array $status, array $keterangan = [], array $metode = []): void
    {
        $izin = $this->izinBerjalan();
        $entri = [];

        foreach ($status as $id => $s) {
            $entri[] = array_filter([
                'santri_id' => (int) $id,
                'status' => (string) $s,
                'keterangan' => trim((string) ($keterangan[$id] ?? '')) ?: null,
                'metode' => ($metode[$id] ?? 'manual') === 'qr' ? 'qr' : 'manual',
                'izin_santri_id' => in_array($s, ['izin', 'sakit'], true) ? $izin->get((int) $id)?->id : null,
            ], fn (mixed $v): bool => $v !== null);
        }

        if ($entri === []) {
            Aksi::beritahuGagal('Tidak ada '.mb_strtolower(istilah('santri')).' di kelas ini.');

            return;
        }

        [$action, $input] = $this->koreksi
            ? [app(KoreksiAbsensi::class), [...$this->inputKoreksi(), 'alasan' => $this->alasan, 'entri' => $entri]]
            : [$this->jadwal !== null ? app(CatatAbsensiSesi::class) : app(CatatAbsensiHarian::class), [...$this->inputDasar(), 'entri' => $entri]];

        $hasil = $this->jalankan($action, $input);

        if ($hasil === null) {
            return;
        }

        $pesan = [$hasil->warnings[0] ?? $hasil->message];
        $peringatan = false;

        if ($this->jadwal !== null && ! $this->jurnalTerkunci()) {
            if (trim($this->materi) === '') {
                $pesan[] = 'Jurnal mengajar belum diisi.';
                $peringatan = true;
            } elseif (auth()->user()?->can('jurnal.isi')) {
                $jurnal = $this->jalankan(app(IsiJurnalMengajar::class), [
                    'jadwal_id' => $this->jadwal, 'tanggal' => $this->tanggal, 'materi' => $this->materi, 'catatan' => $this->catatan ?: null,
                ]);

                if ($jurnal === null) {
                    return;
                }

                $pesan[] = $jurnal->warnings !== [] ? 'Jurnal tidak berubah.' : 'Jurnal tersimpan.';
            }
        }

        Notification::make()->title(implode(' ', array_filter($pesan)))->{$peringatan ? 'warning' : 'success'}()->send();

        if (! $this->koreksi) {
            $this->redirect(AbsenSaya::getUrl(), navigate: true);
        }
    }

    /** @param array<string, mixed> $input */
    private function jalankan(Action $action, array $input): ?ActionResult
    {
        try {
            $hasil = app(ActionRunner::class)->run($action, Aksi::actor(), $input);
        } catch (ValidationException $e) {
            Aksi::beritahuGagal(implode(' ', array_unique(Arr::flatten($e->errors()))));

            return null;
        } catch (AuthorizationException) {
            Aksi::beritahuGagal('Anda tidak berhak mencatat absen kelas ini.');

            return null;
        }

        if (! $hasil->isOk()) {
            Aksi::beritahuGagal((string) $hasil->message);

            return null;
        }

        return $hasil;
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $kelas = $this->kelasModel();
        $santri = $kelas === null ? new EloquentCollection : Santri::query()->withoutGlobalScopes()->whereNull('deleted_at')
            ->when($this->jadwal !== null, fn (Builder $q) => $q->anggotaRombel($kelas->id), fn (Builder $q) => $q->where('kelas_id', $kelas->id))
            ->where('status', StatusSantri::Aktif->value)->orderBy('nama')->get(['id', 'nama', 'nis']);

        $tersimpan = $this->tersimpan($santri->modelKeys());
        $izin = $this->izinBerjalan($santri->modelKeys());
        $status = [];
        $keterangan = [];
        $label = [];

        foreach ($santri as $s) {
            $rekam = $tersimpan[$s->id] ?? null;
            $iz = $izin->get($s->id);
            $status[$s->id] = $rekam?->status->value ?? ($iz !== null ? $iz->jenis->statusKehadiran()->value : StatusKehadiran::Hadir->value);
            $keterangan[$s->id] = (string) ($rekam->keterangan ?? ($iz !== null ? 'Izin '.($iz->nomor ?? '').': '.$iz->keperluan : ''));

            if ($iz !== null) {
                $label[$s->id] = $iz->jenis->getLabel().' s.d. '.$iz->rencana_kembali->format('d/m H:i');
            }
        }

        $unitId = $kelas?->unit_id;

        return [
            'konteks' => $kelas === null ? null : KonteksRombel::untukKelas($kelas),
            'santri' => $santri,
            'status' => $status,
            'keterangan' => $keterangan,
            'labelIzin' => $label,
            'sudahTersimpan' => $tersimpan !== [],
            'pilihanStatus' => StatusKehadiran::cases(),
            'tidakEfektif' => $unitId === null ? null : app(HariEfektif::class)->alasanTidakEfektif(Carbon::parse((string) $this->tanggal), $unitId),
            'jurnalTerkunci' => $this->jurnalTerkunci(),
            'bolehJurnal' => $this->jadwal !== null && (auth()->user()?->can('jurnal.isi') ?? false),
            'bolehPilihTanggal' => auth()->user()?->can('absensi.koreksi') ?? false,
            'urlKembali' => AbsenSaya::getUrl(),
        ];
    }

    /** @return array<string, mixed> */
    private function inputDasar(): array
    {
        return $this->jadwal !== null
            ? ['jadwal_id' => $this->jadwal, 'tanggal' => $this->tanggal]
            : ['kelas_id' => $this->kelas, 'tanggal' => $this->tanggal];
    }

    /** @return array<string, mixed> */
    private function inputKoreksi(): array
    {
        return ['jenis' => $this->jadwal !== null ? 'sesi' : 'harian', ...$this->inputDasar()];
    }

    private function jadwalModel(): ?Jadwal
    {
        if ($this->jadwal === null) {
            return null;
        }

        return once(fn () => Jadwal::query()->withoutGlobalScopes()->with(['kelas' => fn ($q) => $q->withoutGlobalScopes(), 'mapelKelas.mapel', 'jamPelajaran' => fn ($q) => $q->withoutGlobalScopes()])->find($this->jadwal));
    }

    private function kelasModel(): ?Kelas
    {
        return $this->jadwal !== null
            ? $this->jadwalModel()?->kelas
            : once(fn () => Kelas::query()->withoutGlobalScopes()->find($this->kelas));
    }

    private function jurnal(): ?JurnalMengajar
    {
        return JurnalMengajar::query()->withoutGlobalScopes()->whereNull('deleted_at')
            ->where('jadwal_id', $this->jadwal)->whereDate('tanggal', (string) $this->tanggal)->first();
    }

    private function jurnalTerkunci(): bool
    {
        return $this->jadwal !== null && ($this->jurnal()?->sudahDiverifikasi() ?? false);
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, AbsensiHarian|AbsensiSesi>
     */
    private function tersimpan(array $ids): array
    {
        $query = $this->jadwal !== null
            ? AbsensiSesi::query()->withoutGlobalScopes()->where('jadwal_id', $this->jadwal)
            : AbsensiHarian::query()->withoutGlobalScopes();

        return $query->whereNull('deleted_at')->whereIn('santri_id', $ids)->whereDate('tanggal', (string) $this->tanggal)->get()->keyBy('santri_id')->all();
    }

    /**
     * @param  list<int>|null  $ids
     * @return Collection<int, IzinSantri>
     */
    private function izinBerjalan(?array $ids = null): Collection
    {
        $kelas = $this->kelasModel();

        if ($kelas === null) {
            return collect();
        }

        $ids ??= Santri::query()->withoutGlobalScopes()->anggotaRombel($kelas->id)->pluck('id')->all();
        $tgl = (string) $this->tanggal;
        $jadwal = $this->jadwalModel();

        return $jadwal !== null
            ? app(IzinBerjalan::class)->untukRentang($ids, Carbon::parse($tgl.' '.$jadwal->jamPelajaran->mulai), Carbon::parse($tgl.' '.$jadwal->jamPelajaran->selesai), harian: false)
            : app(IzinBerjalan::class)->untukRentang($ids, Carbon::parse($tgl)->startOfDay(), Carbon::parse($tgl)->endOfDay(), harian: true);
    }
}
