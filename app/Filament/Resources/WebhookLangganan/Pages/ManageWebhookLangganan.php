<?php

namespace App\Filament\Resources\WebhookLangganan\Pages;

use App\Actions\Sistem\Integrasi\SimpanWebhook;
use App\Filament\Resources\WebhookLangganan\WebhookLanggananResource;
use App\Filament\Support\Aksi;
use Filament\Actions\Action;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Components\Attributes\Exposed;
use Filament\Support\Icons\Heroicon;

class ManageWebhookLangganan extends ManageRecords
{
    protected static string $resource = WebhookLanggananResource::class;

    /** Rahasia HMAC yang baru dibuat/diganti; hanya hidup selama modal terbuka. */
    public string $rahasia = '';

    public function tampilkanRahasia(string $rahasia): void
    {
        $this->rahasia = $rahasia;
        $this->replaceMountedAction('rahasia');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('dokumentasi')->label('Cara verifikasi')->icon(Heroicon::OutlinedBookOpen)->color('gray')
                ->url(fn (): string => route('docs.api').'#webhook')->openUrlInNewTab(),
            Action::make('tambah')->label('Tambah webhook')->icon(Heroicon::OutlinedPlus)
                ->visible(fn (): bool => Aksi::bisa('api.kelola'))
                ->modalHeading('Tambah webhook keluar')
                ->schema(WebhookLanggananResource::isian())
                ->action(function (array $data): void {
                    $hasil = Aksi::jalankanAtauBeritahu(app(SimpanWebhook::class), $data);
                    if ($hasil !== null && is_array($hasil->data) && is_string($hasil->data['rahasia'] ?? null)) {
                        $this->tampilkanRahasia($hasil->data['rahasia']);
                    }
                }),
        ];
    }

    public function rahasiaAction(): Action
    {
        return Action::make('rahasia')
            ->modalHeading('Rahasia webhook')
            ->modalDescription('Salin sekarang. Rahasia hanya tampil sekali dan tidak bisa dilihat lagi.')
            ->modalContent(fn () => view('filament.integrasi.rahasia', [
                'judul' => 'Rahasia HMAC (verifikasi header X-Nuqth-Signature)',
                'nilai' => $this->rahasia,
                'catatan' => 'Penerima menghitung <code>HMAC-SHA256(rahasia, "&lt;t&gt;.&lt;badan&gt;")</code> lalu membandingkannya dengan nilai <code>v1</code>.',
            ]))
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Sudah saya salin')
            ->after(fn () => $this->rahasia = '')
            ->action(fn () => $this->rahasia = '');
    }

    #[Exposed]
    public function unmountAction(bool|string|null $cancelParentActions = null): void
    {
        parent::unmountAction($cancelParentActions);

        if ($this->mountedActions === []) {
            $this->rahasia = '';
        }
    }
}
