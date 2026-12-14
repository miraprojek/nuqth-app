<?php

namespace App\Filament\Pages;

use App\Actions\Sistem\UbahModulAktif;
use App\Filament\Concerns\RunsActions;
use App\Filament\Support\GrupNavigasi;
use App\Support\FeatureFlags;
use BackedEnum;
use Filament\Actions\Action as FilamentAction;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * Menyalakan/mematikan modul opsional (SPEC §6 tanda ⚙, §6.15). Fase 0: tingkat global.
 *
 * @property-read Schema $form
 */
class ModulAktif extends Page
{
    use RunsActions;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSquares2x2;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sistem;

    protected static ?string $navigationLabel = 'Modul Aktif';

    protected static ?string $title = 'Modul Aktif';

    protected static ?string $slug = 'modul-aktif';

    protected static ?int $navigationSort = 20;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->can('modul.view') ?? false;
    }

    public function mount(): void
    {
        $this->form->fill(['modules' => app(FeatureFlags::class)->all()]);
    }

    public function form(Schema $schema): Schema
    {
        $toggles = collect(app(FeatureFlags::class)->modules())
            ->map(fn (array $module, string $key): Toggle => Toggle::make("modules.{$key}")
                ->label($module['label'])
                ->helperText($module['description']))
            ->values()
            ->all();

        return $schema
            ->statePath('data')
            ->disabled(! (auth()->user()?->can('modul.update') ?? false))
            ->components([
                Section::make('Modul opsional')
                    ->description('Modul yang dimatikan hilang dari menu. Data yang sudah ada tidak dihapus.')
                    ->columns(2)
                    ->schema($toggles),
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
                            ->visible(auth()->user()?->can('modul.update') ?? false),
                    ]),
                ]),
        ]);
    }

    public function save(): void
    {
        $features = app(FeatureFlags::class);

        /** @var array<string, bool> $modules */
        $modules = $this->form->getState()['modules'] ?? [];
        $changed = 0;

        foreach ($modules as $key => $enabled) {
            if ($features->enabled($key) === (bool) $enabled) {
                continue;
            }

            $result = $this->runAction(app(UbahModulAktif::class), ['key' => $key, 'enabled' => (bool) $enabled]);

            if (! $result->isOk()) {
                return;
            }

            $changed++;
        }

        Notification::make()
            ->title($changed === 0 ? 'Tidak ada perubahan' : "{$changed} modul diperbarui")
            ->success()
            ->send();
    }
}
