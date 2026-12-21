<?php

namespace App\Filament\Pages;

use App\Actions\Absensi\IsiJurnalMengajar;
use App\Enums\Ketercapaian;
use App\Enums\Semester;
use App\Enums\StatusRencanaAjar;
use App\Filament\Resources\JurnalMengajar\JurnalMengajarResource;
use App\Filament\Support\Aksi;
use App\Models\AbsensiSesi;
use App\Models\Jadwal;
use App\Models\JurnalMengajar;
use App\Models\Pegawai;
use App\Models\RencanaAjar;
use App\Models\SilabusButir;
use App\Queries\HariEfektif;
use App\Queries\Kurikulum\PetaSilabus;
use App\Support\Akademik\KonteksRombel;
use Carbon\CarbonImmutable;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;

/**
 * Isi Jurnal Mengajar hari ini (Tahap 12B, D-142), mobile-first: konteks rombel terkunci dari slot jadwal →
 * foto berstempel → rencana ajar & butir silabus → ketercapaian. ?jadwal=ID.
 */
class IsiJurnal extends Page
{
    protected static ?string $slug = 'jurnal/isi';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.pages.kehadiran.isi-jurnal';

    protected Width|string|null $maxContentWidth = Width::ThreeExtraLarge;

    #[Url, Locked]
    public ?int $jadwal = null;

    public ?int $rencana = null;

    /** @var list<int|string> */
    public array $butir = [];

    public string $ketercapaian = '';

    public string $materi = '';

    public string $catatan = '';

    public static function canAccess(): bool
    {
        return Aksi::bisa('jurnal.isi');
    }

    public function mount(): void
    {
        abort_if($this->jadwalModel() === null, 404);
        abort_unless(app(IsiJurnalMengajar::class)->authorize(Aksi::actor(), ['jadwal_id' => $this->jadwal, 'tanggal' => CarbonImmutable::today()->toDateString()]), 403);

        $jurnal = $this->jurnal();

        if ($jurnal !== null) {
            $this->rencana = $jurnal->rencana_ajar_id;
            $this->butir = array_map('strval', $jurnal->butir->modelKeys());
            $this->ketercapaian = $jurnal->ketercapaian->value ?? '';
            $this->materi = $jurnal->materi;
            $this->catatan = (string) $jurnal->catatan;
        }
    }

    public function getTitle(): string
    {
        return 'Isi Jurnal · '.$this->jadwalModel()?->mapelKelas->mapel->nama;
    }

    public function getSubheading(): string
    {
        $jam = $this->jadwalModel()?->jamPelajaran;

        return CarbonImmutable::today()->translatedFormat('l, j F Y').($jam === null ? '' : ' · '.substr($jam->mulai, 0, 5).'–'.substr($jam->selesai, 0, 5));
    }

    /** Memilih rencana ajar mengisi butir silabusnya. */
    public function updatedRencana(): void
    {
        $r = $this->pilihanRencana()->find($this->rencana);

        if ($r === null) {
            $this->rencana = null;

            return;
        }

        $sah = $this->silabus()->modelKeys();
        $this->butir = array_map('strval', array_values(array_intersect($r->butir->modelKeys(), $sah)));
        $this->materi = $this->materi === '' ? $r->judul : $this->materi;
    }

    public function simpan(?string $foto = null, ?float $latitude = null, ?float $longitude = null, ?float $akurasi = null): void
    {
        $hasil = Aksi::jalankanAtauBeritahu(app(IsiJurnalMengajar::class), [
            'jadwal_id' => $this->jadwal,
            'tanggal' => CarbonImmutable::today()->toDateString(),
            'materi' => $this->materi,
            'catatan' => $this->catatan ?: null,
            'rencana_ajar_id' => $this->rencana,
            'butir_ids' => array_map('intval', $this->butir),
            'ketercapaian' => $this->ketercapaian ?: null,
            ...($foto === null ? [] : ['foto' => $foto, 'latitude' => $latitude, 'longitude' => $longitude, 'akurasi' => $akurasi]),
        ]);

        if ($hasil?->isOk()) {
            $this->materi = (string) $this->jurnal()?->materi;
            $this->dispatch('nq-jurnal-tersimpan');
        }
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $jadwal = $this->jadwalModel();
        abort_if($jadwal === null, 404);
        $jurnal = $this->jurnal();
        $guruId = app(IsiJurnalMengajar::class)->pengajar(Aksi::actor(), $jadwal, CarbonImmutable::today());
        $guru = $guruId === null ? null : Pegawai::query()->withoutGlobalScopes()->with('user')->find($guruId);

        return [
            'konteks' => KonteksRombel::untukKelas($jadwal->kelas),
            'rombel' => IsiJurnalMengajar::labelRombel($jadwal->kelas),
            'mapel' => $jadwal->mapelKelas->mapel,
            'guru' => $guru?->nama() ?? 'Belum ada pengampu',
            'daftarButir' => $this->silabus(),
            'daftarRencana' => $this->pilihanRencana(),
            'pilihanKetercapaian' => Ketercapaian::cases(),
            'jurnal' => $jurnal,
            'terkunci' => $jurnal?->sudahDiverifikasi() ?? false,
            'urlFoto' => $jurnal === null ? null : JurnalMengajarResource::urlFoto($jurnal),
            'tercatat' => AbsensiSesi::query()->withoutGlobalScopes()->whereNull('deleted_at')->where('jadwal_id', $jadwal->id)->whereDate('tanggal', today())->count(),
            'tidakEfektif' => app(HariEfektif::class)->alasanTidakEfektif(CarbonImmutable::today(), $jadwal->kelas->unit_id),
            'urlAbsen' => AbsenKelas::canAccess() ? AbsenKelas::getUrl(['jadwal' => $jadwal->id]) : null,
            'urlKembali' => AbsenSaya::canAccess() ? AbsenSaya::getUrl() : JurnalMengajarResource::getUrl('index'),
        ];
    }

    private function semester(): Semester
    {
        return $this->jadwalModel()->kelas->tahunAjaran->semester_aktif ?? Semester::Ganjil;
    }

    /** @return Collection<int, SilabusButir> */
    private function silabus(): Collection
    {
        $j = $this->jadwalModel();

        return $j === null ? new Collection : once(fn (): Collection => app(PetaSilabus::class)->untukKelas($j->kelas, $j->mapelKelas->mapel_id, $this->semester())['butir']);
    }

    /** @return Collection<int, RencanaAjar> */
    private function pilihanRencana(): Collection
    {
        return RencanaAjar::query()->withoutGlobalScopes()->whereNull('deleted_at')->with('butir')
            ->where('mapel_kelas_id', $this->jadwalModel()?->mapel_kelas_id)->where('semester', $this->semester()->value)
            ->where('status', StatusRencanaAjar::Disetujui->value)->orderBy('id')->get();
    }

    private function jadwalModel(): ?Jadwal
    {
        return $this->jadwal === null ? null : once(fn () => Jadwal::query()->withoutGlobalScopes()->with([
            'kelas' => fn ($q) => $q->withoutGlobalScopes()->with(['unit' => fn ($u) => $u->withoutGlobalScopes(), 'tahunAjaran' => fn ($t) => $t->withoutGlobalScopes()]),
            'mapelKelas' => fn ($q) => $q->withoutGlobalScopes()->with(['mapel' => fn ($m) => $m->withoutGlobalScopes()]),
            'jamPelajaran' => fn ($q) => $q->withoutGlobalScopes(),
        ])->find($this->jadwal));
    }

    private function jurnal(): ?JurnalMengajar
    {
        return JurnalMengajar::query()->withoutGlobalScopes()->whereNull('deleted_at')->with('butir')
            ->where('jadwal_id', $this->jadwal)->whereDate('tanggal', today())->first();
    }
}
