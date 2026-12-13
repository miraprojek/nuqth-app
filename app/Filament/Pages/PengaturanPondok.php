<?php

namespace App\Filament\Pages;

use App\Actions\Sistem\UbahPengaturan;
use App\Filament\Concerns\RunsActions;
use App\Support\Settings;
use BackedEnum;
use Filament\Actions\Action as FilamentAction;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Arr;
use UnitEnum;

/**
 * Identitas dasar pondok + istilah yang dapat diatur (SPEC §2 prinsip 6, §6.15).
 * Identitas lengkap (logo, rekening, pajak, dll.) ditambahkan di Fase 1.
 *
 * @property-read Schema $form
 */
class PengaturanPondok extends Page
{
    use RunsActions;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static string|UnitEnum|null $navigationGroup = 'Sistem & Pengaturan';

    protected static ?string $navigationLabel = 'Pengaturan Pondok';

    protected static ?string $title = 'Pengaturan Pondok';

    protected static ?string $slug = 'pengaturan-pondok';

    protected static ?int $navigationSort = 10;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(): void
    {
        $settings = app(Settings::class)->all();
        $known = array_keys((array) config('nuqth.settings', []));

        $this->form->fill(Arr::undot(Arr::only($settings, $known)));
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make('Identitas dasar')
                    ->description('Tampil di beranda publik, kop, dan panel admin.')
                    ->columns(2)
                    ->schema([
                        TextInput::make('pondok.nama')
                            ->label('Nama pondok')
                            ->required()
                            ->maxLength(150),
                        TextInput::make('pondok.tagline')
                            ->label('Tagline')
                            ->maxLength(500),
                        TextInput::make('pondok.alamat')
                            ->label('Alamat')
                            ->maxLength(500)
                            ->columnSpanFull(),
                        TextInput::make('pondok.telepon')
                            ->label('Telepon')
                            ->tel()
                            ->maxLength(30),
                        TextInput::make('pondok.email')
                            ->label('Email')
                            ->email()
                            ->maxLength(150),
                        TextInput::make('pondok.kota_ttd')
                            ->label('Kota tanda tangan')
                            ->helperText('Dipakai di rapor dan surat, mis. "Ponorogo".')
                            ->maxLength(100),
                    ]),
                Section::make('Istilah')
                    ->description('Sebutan yang dipakai di seluruh aplikasi. Contoh: "Santri" atau "Siswa", "Ustadz" atau "Guru".')
                    ->columns(2)
                    ->schema([
                        TextInput::make('istilah.santri')->label('Sebutan peserta didik')->required()->maxLength(50),
                        TextInput::make('istilah.ustadz')->label('Sebutan pengajar')->required()->maxLength(50),
                        TextInput::make('istilah.mudir')->label('Sebutan pimpinan')->required()->maxLength(50),
                        TextInput::make('istilah.wali')->label('Sebutan orang tua/wali')->required()->maxLength(50),
                    ]),
            ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([
                    Actions::make([
                        FilamentAction::make('save')
                            ->label('Simpan')
                            ->submit('save')
                            ->keyBindings(['mod+s']),
                    ]),
                ]),
        ]);
    }

    public function save(): void
    {
        $state = $this->form->getState();

        $result = $this->runAction(app(UbahPengaturan::class), ['values' => $state], 'values.');

        if ($result->isOk()) {
            Notification::make()
                ->title($result->warnings === [] ? 'Pengaturan disimpan' : 'Tidak ada perubahan')
                ->success()
                ->send();
        }
    }
}
