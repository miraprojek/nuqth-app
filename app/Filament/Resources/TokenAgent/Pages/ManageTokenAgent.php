<?php

namespace App\Filament\Resources\TokenAgent\Pages;

use App\Actions\Agent\BuatTokenAgent;
use App\Actions\Agent\HentikanSemuaAgent;
use App\Agent\Risk;
use App\Api\Skop;
use App\Filament\Resources\TokenAgent\TokenAgentResource;
use App\Filament\Support\Aksi;
use App\Filament\Support\Pilihan;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\Grid;
use Filament\Support\Components\Attributes\Exposed;
use Filament\Support\Icons\Heroicon;

class ManageTokenAgent extends ManageRecords
{
    protected static string $resource = TokenAgentResource::class;

    /** Nilai token yang baru dibuat; hanya hidup selama modal terbuka. */
    public string $rahasia = '';

    public string $namaBaru = '';

    protected function getHeaderActions(): array
    {
        return [
            Action::make('hentikanSemua')->label('Hentikan semua agent')->icon(Heroicon::OutlinedShieldExclamation)->color('danger')
                ->visible(fn (): bool => Aksi::bisa('agent.kelola'))
                ->modalHeading('Hentikan semua AI agent')
                ->modalDescription('Tombol darurat: semua token agent dicabut dan semua pengajuan R2 yang menunggu dibatalkan. Ketik HENTIKAN untuk melanjutkan.')
                ->schema([TextInput::make('konfirmasi')->label('Konfirmasi')->required()])
                ->action(fn (array $data) => Aksi::jalankanAtauBeritahu(app(HentikanSemuaAgent::class), ['konfirmasi' => (string) $data['konfirmasi']])),
            Action::make('buat')->label('Buat token agent')->icon(Heroicon::OutlinedPlus)
                ->visible(fn (): bool => Aksi::bisa('agent.kelola'))
                ->modalHeading('Buat token AI agent')
                ->modalDescription('Izin agent = izin penanggung jawab ∩ skop token. R2 selalu menunggu persetujuan manusia; R3 tidak pernah tersedia untuk agent.')
                ->modalWidth('3xl')
                ->schema([
                    Grid::make(2)->schema([
                        TextInput::make('nama')->label('Nama agent')->placeholder('mis. Asisten Tata Usaha')->required()->maxLength(120),
                        Pilihan::pengguna('penanggung_jawab_id', 'Penanggung jawab (akun staf aktif)')->required(),
                        Select::make('risiko_maks')->label('Boleh langsung s.d.')->options([
                            Risk::R0->value => 'R0 · Baca saja',
                            Risk::R1->value => 'R1 · Baca + tulis ringan (dapat diurungkan)',
                        ])->default(Risk::R0->value)->required()->native(false),
                        TextInput::make('masa_hari')->label('Berlaku (hari)')->numeric()->minValue(1)->maxValue(BuatTokenAgent::MAKS_HARI)->default(30)->required(),
                        TextInput::make('kuota_panggilan_harian')->label('Kuota panggilan / hari')->numeric()->minValue(1)->default(500)->required(),
                        TextInput::make('kuota_tulis_harian')->label('Kuota tulis / hari')->numeric()->minValue(0)->default(50)->required(),
                    ]),
                    CheckboxList::make('skop')->label('Skop')->options(fn (): array => array_diff_key(Skop::pilihan(), ['notifikasi:poll' => 1]))
                        ->columns(2)->searchable()->bulkToggleable()->required(),
                    Select::make('unit_ids')->label('Batasi unit (opsional)')->multiple()->options(fn (): array => Pilihan::unit())
                        ->helperText('Kosongkan untuk mengikuti cakupan unit penanggung jawab.'),
                    TagsInput::make('ip_diizinkan')->label('Batasi IP (opsional)')->placeholder('203.0.113.10')->helperText('Kosongkan untuk mengizinkan semua IP.'),
                ])
                ->action(function (array $data): void {
                    $hasil = Aksi::jalankanAtauBeritahu(app(BuatTokenAgent::class), Aksi::polos($data) + ['skop' => $data['skop'] ?? []]);
                    if ($hasil !== null && is_array($hasil->data) && is_string($hasil->data['token'] ?? null)) {
                        $this->rahasia = $hasil->data['token'];
                        $this->namaBaru = (string) $data['nama'];
                        $this->replaceMountedAction('rahasia');
                    }
                }),
        ];
    }

    public function rahasiaAction(): Action
    {
        return Action::make('rahasia')
            ->modalHeading('Token AI agent baru')
            ->modalDescription('Salin sekarang. Token hanya tampil sekali dan tidak bisa dilihat lagi.')
            ->modalWidth('2xl')
            ->modalContent(fn () => view('filament.agent.token-baru', ['token' => $this->rahasia, 'nama' => $this->namaBaru, 'url' => url('/mcp')]))
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Sudah saya salin')
            ->after(fn () => $this->rahasia = '')
            ->action(fn () => $this->rahasia = '');
    }

    /** Menutup modal juga menghapus token dari state Livewire. */
    #[Exposed]
    public function unmountAction(bool|string|null $cancelParentActions = null): void
    {
        parent::unmountAction($cancelParentActions);

        if ($this->mountedActions === []) {
            $this->rahasia = '';
        }
    }
}
