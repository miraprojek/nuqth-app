<?php

namespace App\Filament\Pages;

use App\Actions\Action as AksiDomain;
use App\Actions\Ijazah\AjukanIjazah;
use App\Actions\Ijazah\BeriDispensasiIjazah;
use App\Actions\Ijazah\SetujuiTerbitkanIjazah;
use App\Actions\Ijazah\TolakPengajuanIjazah;
use App\Actions\Ijazah\VerifikasiAkademikIjazah;
use App\Actions\Ijazah\VerifikasiKeuanganIjazah;
use App\Enums\StatusKelasSantri;
use App\Enums\StatusPengajuanIjazah;
use App\Enums\SyaratIjazah;
use App\Enums\TipeRombel;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Models\IjazahClearance;
use App\Models\IjazahPengajuan;
use App\Models\PengaturanIjazah;
use App\Models\Santri;
use App\Models\User;
use App\Queries\Ijazah\DataIjazah;
use App\Queries\Ijazah\PeriksaClearance;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;
use UnitEnum;

/** Pengajuan ijazah pondok, bebas tanggungan, dispensasi, dan persetujuan (Tahap 12D-2). Syarat dibaca langsung dari sumbernya setiap layar dibuka. */
class PengajuanIjazah extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCheckBadge;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Akademik;

    protected static ?string $navigationLabel = 'Pengajuan Ijazah';

    protected static ?string $title = 'Pengajuan Ijazah & Bebas Tanggungan';

    protected static ?string $slug = 'pengajuan-ijazah';

    protected static ?int $navigationSort = 29;

    protected string $view = 'filament.pages.ijazah.pengajuan';

    #[Url]
    public string $status = '';

    #[Url(as: 'pengajuan')]
    public ?int $pengajuanId = null;

    private ?IjazahPengajuan $dimuat = null;

    public static function canAccess(): bool
    {
        return auth()->user()?->can('ijazah.view') ?? false;
    }

    public function buka(?int $id): void
    {
        $this->pengajuanId = $id;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('ajukan')->label('Ajukan ijazah')->icon(Heroicon::OutlinedPlus)->visible(fn (): bool => Aksi::bisa('ijazah.ajukan'))
                ->schema([
                    Select::make('santri_id')->label(istilah('santri').' lulus')->required()->searchable()
                        ->getSearchResultsUsing(fn (string $search): array => $this->lulusan($search))
                        ->getOptionLabelUsing(fn (mixed $value): ?string => Santri::query()->find($value)?->nama),
                    Textarea::make('catatan')->label('Catatan')->rows(2)->maxLength(500),
                ])
                ->action(function (array $data): void {
                    $h = Aksi::modal(app(AjukanIjazah::class), Aksi::polos($data));
                    $this->pengajuanId = (int) $h->data['pengajuan_id'];
                }),
        ];
    }

    /** @return array<int, string> */
    private function lulusan(string $cari): array
    {
        return Santri::query()
            ->whereHas('riwayatKelas', fn ($q) => $q->where('tipe_rombel', TipeRombel::PondokTmi->value)->where('status', StatusKelasSantri::Lulus->value))
            ->where(fn ($q) => $q->where('nama', 'like', "%{$cari}%")->orWhere('nis', 'like', "%{$cari}%"))
            ->orderBy('nama')->limit(30)->get()->mapWithKeys(fn (Santri $s): array => [$s->id => "{$s->nis} — {$s->nama}"])->all();
    }

    public function keuanganAction(): Action
    {
        return Action::make('keuangan')->label('Verifikasi keuangan')->icon(Heroicon::OutlinedBanknotes)->requiresConfirmation()
            ->modalDescription('Tunggakan dihitung ulang dari semua unit. Verifikasi ditolak bila masih ada tunggakan tanpa dispensasi.')
            ->visible(fn (): bool => Aksi::bisa('ijazah.verifikasi_keuangan') && $this->terpilih()?->status->berjalan() === true && $this->terpilih()->keuangan_pada === null)
            ->action(fn () => $this->proses(app(VerifikasiKeuanganIjazah::class), ['pengajuan_id' => $this->pengajuanId]));
    }

    public function akademikAction(): Action
    {
        $arab = ['dir' => 'rtl', 'lang' => 'ar', 'class' => 'nq-arab'];

        return Action::make('akademik')->label('Verifikasi akademik')->icon(Heroicon::OutlinedAcademicCap)
            ->modalDescription('Tulisan Arab di bawah dicetak di ijazah. Cocokkan dengan akta kelahiran.')
            ->visible(fn (): bool => Aksi::bisa('ijazah.verifikasi_akademik') && $this->terpilih()?->status->berjalan() === true && $this->terpilih()->akademik_pada === null)
            ->fillForm(fn (): array => ['nama_arab' => $this->terpilih()?->santri->nama_arab, 'nama_ayah_arab' => $this->terpilih()->data_arab['nama_ayah'] ?? null, 'tempat_lahir_arab' => $this->terpilih()->data_arab['tempat_lahir'] ?? null])
            ->schema([
                TextInput::make('nama_arab')->label('Nama '.istilah('santri').' (Arab)')->required()->maxLength(150)->extraInputAttributes($arab),
                TextInput::make('nama_ayah_arab')->label('Nama ayah (Arab)')->required()->maxLength(150)->extraInputAttributes($arab),
                TextInput::make('tempat_lahir_arab')->label('Tempat lahir (Arab)')->required()->maxLength(80)->extraInputAttributes($arab),
            ])
            ->action(fn (array $data) => $this->proses(app(VerifikasiAkademikIjazah::class), ['pengajuan_id' => $this->pengajuanId, ...$data]));
    }

    public function dispensasiAction(): Action
    {
        return Action::make('dispensasi')->label('Beri dispensasi')->icon(Heroicon::OutlinedShieldExclamation)->color('warning')->size('sm')
            ->visible(fn (): bool => Aksi::bisa('ijazah.dispensasi') && $this->terpilih()?->status->berjalan() === true)
            ->modalHeading(fn (array $arguments): string => 'Dispensasi: '.(SyaratIjazah::tryFrom($arguments['syarat'] ?? '')?->getLabel() ?? ''))
            ->modalDescription('Tagihan tidak berubah dan tetap harus dilunasi. Dispensasi gugur bila tunggakan bertambah. Alasan dan nama Anda tercatat di Riwayat Aktivitas.')
            ->schema([Textarea::make('alasan')->label('Alasan')->required()->minLength(10)->maxLength(500)->rows(3)])
            ->action(fn (array $data, array $arguments) => $this->proses(app(BeriDispensasiIjazah::class), ['pengajuan_id' => $this->pengajuanId, 'syarat' => $arguments['syarat'] ?? null, 'alasan' => $data['alasan']]));
    }

    public function setujuiAction(): Action
    {
        return Action::make('setujui')->label('Setujui & terbitkan')->icon(Heroicon::OutlinedCheckBadge)->color('success')->requiresConfirmation()
            ->modalDescription('Syarat dihitung ulang, lalu Serial No, isi ijazah, dan kode QR dikunci. Ijazah yang sudah terbit tidak bisa diubah.')
            ->visible(fn (): bool => Aksi::bisa('ijazah.setujui') && $this->terpilih()?->status === StatusPengajuanIjazah::Terverifikasi)
            ->action(fn () => $this->proses(app(SetujuiTerbitkanIjazah::class), ['pengajuan_id' => $this->pengajuanId]));
    }

    public function tolakAction(): Action
    {
        return Action::make('tolak')->label('Tolak')->icon(Heroicon::OutlinedXCircle)->color('danger')
            ->visible(fn (): bool => (Aksi::bisa('ijazah.setujui') || Aksi::bisa('ijazah.verifikasi_keuangan') || Aksi::bisa('ijazah.verifikasi_akademik')) && $this->terpilih()?->status->berjalan() === true)
            ->schema([Textarea::make('alasan')->label('Alasan penolakan')->required()->minLength(10)->maxLength(500)->rows(3)])
            ->action(fn (array $data) => $this->proses(app(TolakPengajuanIjazah::class), ['pengajuan_id' => $this->pengajuanId, 'alasan' => $data['alasan']]));
    }

    /** @param array<string, mixed> $input */
    private function proses(AksiDomain $aksi, array $input): void
    {
        Aksi::modal($aksi, $input);
        $this->dimuat = null; // layar digambar ulang dalam permintaan yang sama
    }

    private function terpilih(): ?IjazahPengajuan
    {
        if ($this->dimuat?->id !== $this->pengajuanId) {
            $this->dimuat = IjazahPengajuan::query()->with(['santri.wali', 'unit', 'ijazah.verifikasi', 'clearance'])->find($this->pengajuanId);
        }

        return $this->dimuat;
    }

    /**
     * Hasil langsung dari sumber digabung dengan dispensasi tersimpan (tanpa menulis). Pengajuan selesai memakai hasil terakhirnya.
     *
     * @return Collection<int, IjazahClearance>
     */
    private function clearance(IjazahPengajuan $p): Collection
    {
        if (! $p->status->berjalan()) {
            return $p->clearance->toBase();
        }

        return collect(app(PeriksaClearance::class)->untuk($p->santri, $p->unit, $p->data_arab))
            ->map(fn (array $h, string $kode): IjazahClearance => ($p->clearance->first(fn (IjazahClearance $c): bool => $c->syarat->value === $kode) ?? new IjazahClearance(['syarat' => $kode]))->fill($h))->values();
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $p = $this->terpilih();
        $jumlah = IjazahPengajuan::query()->toBase()->selectRaw('status, count(*) as n')->whereNull('deleted_at')->groupBy('status')->pluck('n', 'status');
        $clearance = $p === null ? collect() : $this->clearance($p);

        return [
            'p' => $p,
            'clearance' => $clearance,
            'pemutus' => User::query()->whereIn('id', $clearance->pluck('dispensasi_oleh')->push($p?->diajukan_oleh, $p?->keuangan_oleh, $p?->akademik_oleh, $p?->disetujui_oleh, $p?->ditolak_oleh)->filter()->unique())->pluck('name', 'id'),
            'kurangLembaga' => $p === null || ! $p->status->berjalan() ? [] : DataIjazah::kurangLembaga(PengaturanIjazah::untukUnit($p->unit_id)),
            'jumlah' => $jumlah,
            'daftar' => $p !== null ? collect() : IjazahPengajuan::query()->with(['santri', 'unit', 'ijazah'])
                ->when(StatusPengajuanIjazah::tryFrom($this->status), fn ($q, StatusPengajuanIjazah $s) => $q->where('status', $s->value))->latest('diajukan_pada')->limit(200)->get(),
        ];
    }
}
