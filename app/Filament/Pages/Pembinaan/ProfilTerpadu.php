<?php

namespace App\Filament\Pages\Pembinaan;

use App\Actions\Potensi\Iq\BukaIqEksternal;
use App\Actions\Potensi\Profil\BukaProfilPotensi;
use App\Actions\Potensi\Profil\SetujuiProfilPotensi;
use App\Actions\Potensi\Profil\SusunProfilPotensi;
use App\Agent\ActionRunner;
use App\Enums\Semester;
use App\Enums\StatusProfilPotensi;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Models\PotensiProfil;
use App\Support\Potensi\AksesPotensi;
use App\Support\Potensi\PenyusunProfil;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Url;
use Livewire\WithPagination;
use UnitEnum;

/**
 * Profil Potensi Terpadu (§B7): BK menyusun dan menyetujui; wali kelas dan musyrif membaca yang sudah disetujui. Isi disaring menurut pembacanya,
 * setiap pembukaan tercatat, dan angka IQ hanya muncul di modal terpisah.
 */
class ProfilTerpadu extends Page
{
    use WithPagination;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedIdentification;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Pembinaan;

    protected static ?string $navigationLabel = 'Profil Terpadu';

    protected static ?string $title = 'Profil Potensi Terpadu';

    protected static ?string $slug = 'pembinaan/potensi-profil';

    protected static ?int $navigationSort = 67;

    protected string $view = 'filament.pages.potensi.profil';

    #[Url]
    public string $cari = '';

    #[Url]
    public string $status = '';

    #[Url(as: 'profil')]
    public ?int $profilId = null;

    public static function getNavigationParentItem(): ?string
    {
        return HasilPotensi::getNavigationParentItem();
    }

    public static function canAccess(): bool
    {
        return HasilPotensi::canAccess();
    }

    public function updated(string $properti): void
    {
        if (in_array($properti, ['cari', 'status'], true)) {
            $this->resetPage();
        }
    }

    public function buka(?int $id): void
    {
        $this->profilId = $id;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('susun')->label('Susun profil')->icon(Heroicon::OutlinedPlus)->visible(fn (): bool => Aksi::bisa('potensi_bk.profil_susun'))
                ->modalDescription('Memakai hasil terbaru pada tahun ajaran yang dipilih. Sumber tanpa persetujuan '.mb_strtolower(istilah('wali')).' tidak ikut.')
                ->schema([
                    Pilihan::santri()->required(),
                    Select::make('tahun_ajaran_id')->label('Tahun ajaran')->options(fn (): array => Pilihan::tahunAjaran())->required(),
                    Select::make('semester')->options(Semester::class)->required(),
                ])
                ->action(function (array $data): void {
                    $this->profilId = Aksi::modal(app(SusunProfilPotensi::class), Aksi::polos($data))->data['profil_id'];
                }),
        ];
    }

    public function susunUlangAction(): Action
    {
        return Action::make('susunUlang')->label('Susun ulang')->color('gray')->icon(Heroicon::OutlinedArrowPath)->visible(fn (): bool => Aksi::bisa('potensi_bk.profil_susun'))
            ->requiresConfirmation()->modalDescription('Isi profil diganti dengan hasil terbaru dan statusnya kembali draf. QR cetakan lama tidak berlaku lagi.')
            ->action(function (): void {
                $p = $this->milik();
                Aksi::modal(app(SusunProfilPotensi::class), ['santri_id' => $p->santri_id, 'tahun_ajaran_id' => $p->tahun_ajaran_id, 'semester' => $p->semester->value]);
            });
    }

    public function setujuiAction(): Action
    {
        return Action::make('setujui')->label('Setujui profil')->icon(Heroicon::OutlinedCheckBadge)
            ->visible(fn (): bool => Aksi::bisa('potensi_bk.profil_setujui') && AksesPotensi::berperan(Aksi::actor(), 'konselor'))
            ->requiresConfirmation()->modalDescription('Setelah disetujui, profil bisa dicetak dan dibaca wali kelas, '.mb_strtolower(istilah('musyrif')).' kamar, serta '.mb_strtolower(istilah('wali')).'.')
            ->action(fn () => Aksi::modal(app(SetujuiProfilPotensi::class), ['profil_id' => $this->milik()->id]));
    }

    public function lihatIqAction(): Action
    {
        return Action::make('lihatIq')->label('Lihat angka IQ')->color('gray')->icon(Heroicon::OutlinedLockClosed)
            ->modalHeading('Hasil psikolog (rahasia)')->modalDescription('Pembukaan ini tercatat di audit.')->modalSubmitAction(false)->modalCancelActionLabel('Tutup')
            ->modalContent(fn (): View => view('filament.pages.potensi.iq-hasil', ['d' => Aksi::modal(app(BukaIqEksternal::class), ['iq_id' => (int) $this->milik()->iq_eksternal_id, 'keperluan' => 'buka dari profil'], 'Pembukaan tercatat di audit')->data]));
    }

    private function milik(): PotensiProfil
    {
        return AksesPotensi::profil(Aksi::actor())->findOrFail($this->profilId);
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $actor = Aksi::actor();

        if ($this->profilId !== null && AksesPotensi::profil($actor)->whereKey($this->profilId)->exists()) {
            $d = app(ActionRunner::class)->run(app(BukaProfilPotensi::class), $actor, ['profil_id' => $this->profilId])->data ?? [];

            return ['p' => $d['profil'], 'R' => $d['isi']['ringkasan'], 'N' => $d['isi']['narasi'], 'iqAngka' => $d['isi']['iq_angka'], 'nama' => PenyusunProfil::namaDimensi($d['profil'])];
        }

        return ['p' => null, 'daftar' => AksesPotensi::profil($actor)->with(['santri.kelas', 'tahunAjaran'])
            ->when(StatusProfilPotensi::tryFrom($this->status) !== null, fn (Builder $q) => $q->where('status', $this->status))
            ->when(trim($this->cari) !== '', fn (Builder $q) => $q->whereHas('santri', fn (Builder $s) => $s->where(fn (Builder $w) => $w->where('nama', 'like', '%'.trim($this->cari).'%')->orWhere('nis', 'like', trim($this->cari).'%'))))
            ->latest('updated_at')->latest('id')->paginate(25)];
    }
}
