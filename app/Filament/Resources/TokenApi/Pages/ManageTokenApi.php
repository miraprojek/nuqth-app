<?php

namespace App\Filament\Resources\TokenApi\Pages;

use App\Actions\Sistem\Integrasi\BuatTokenApi;
use App\Actions\Sistem\Integrasi\CabutSemuaTokenApi;
use App\Api\Skop;
use App\Filament\Resources\TokenApi\TokenApiResource;
use App\Filament\Support\Aksi;
use App\Filament\Support\Pilihan;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Components\Attributes\Exposed;
use Filament\Support\Icons\Heroicon;

class ManageTokenApi extends ManageRecords
{
    protected static string $resource = TokenApiResource::class;

    /** Nilai token yang baru dibuat; hanya hidup selama modal terbuka. */
    public string $rahasia = '';

    protected function getHeaderActions(): array
    {
        return [
            Action::make('dokumentasi')->label('Dokumentasi API')->icon(Heroicon::OutlinedBookOpen)->color('gray')
                ->url(route('docs.api'))->openUrlInNewTab(),
            Action::make('cabutSemua')->label('Cabut semua')->icon(Heroicon::OutlinedShieldExclamation)->color('danger')
                ->visible(fn (): bool => Aksi::bisa('api.kelola'))
                ->modalHeading('Cabut semua token API')
                ->modalDescription('Tombol darurat: semua integrasi berhenti seketika. Ketik CABUT SEMUA untuk melanjutkan.')
                ->schema([TextInput::make('konfirmasi')->label('Konfirmasi')->required()])
                ->action(fn (array $data) => Aksi::jalankanAtauBeritahu(app(CabutSemuaTokenApi::class), ['konfirmasi' => (string) $data['konfirmasi']])),
            Action::make('buat')->label('Buat token')->icon(Heroicon::OutlinedPlus)
                ->visible(fn (): bool => Aksi::bisa('api.kelola'))
                ->modalHeading('Buat token API')
                ->modalDescription('Token mewarisi izin pemiliknya, lalu dipersempit oleh skop. Skop bertanda (sensitif) diaudit setiap dipakai.')
                ->schema([
                    TextInput::make('nama')->label('Nama token')->placeholder('mis. n8n — pengingat WA')->required()->maxLength(100),
                    Pilihan::pengguna('user_id', 'Pemilik (akun staf)')->required(),
                    CheckboxList::make('skop')->label('Skop')->options(fn (): array => Skop::pilihan())->columns(2)->searchable()->bulkToggleable()->required(),
                    TextInput::make('berlaku_hari')->label('Berlaku (hari)')->numeric()->minValue(1)->maxValue((int) config('nuqth.api.token_maks_hari', 90))->default(90)->required(),
                    TagsInput::make('ip_diizinkan')->label('Batasi IP (opsional)')->placeholder('203.0.113.10 atau 10.0.0.0/24')
                        ->helperText('Kosongkan untuk mengizinkan semua IP.'),
                    TextInput::make('catatan')->label('Catatan')->maxLength(255),
                ])
                ->action(function (array $data): void {
                    $hasil = Aksi::jalankanAtauBeritahu(app(BuatTokenApi::class), $data);
                    if ($hasil !== null && is_array($hasil->data) && is_string($hasil->data['token'] ?? null)) {
                        $this->rahasia = $hasil->data['token'];
                        $this->replaceMountedAction('rahasia');
                    }
                }),
        ];
    }

    public function rahasiaAction(): Action
    {
        return Action::make('rahasia')
            ->modalHeading('Token API baru')
            ->modalDescription('Salin sekarang. Token hanya tampil sekali dan tidak bisa dilihat lagi.')
            ->modalContent(fn () => view('filament.integrasi.rahasia', [
                'judul' => 'Token (header Authorization: Bearer …)',
                'nilai' => $this->rahasia,
                'catatan' => 'Contoh: <code>curl -H "Authorization: Bearer &lt;token&gt;" '.e(url('/api/v1/me')).'</code>',
            ]))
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
