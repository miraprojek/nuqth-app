<?php

namespace App\Filament\Resources\Evoting;

use App\Actions\Komunikasi\Evoting\BeriSuara;
use App\Actions\Komunikasi\Evoting\BukaEvoting;
use App\Actions\Komunikasi\Evoting\SimpanEvoting;
use App\Actions\Komunikasi\Evoting\TutupEvoting;
use App\Enums\StatusLayanan;
use App\Filament\Resources\Evoting\Pages\ManageEvoting;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Models\Evoting;
use App\Models\EvotingKandidat;
use App\Support\AksesUnit;
use App\Support\FeatureFlags;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * E-Voting (SPEC §6.12, D-098): satu pemilih satu suara, rahasia — kotak suara tanpa identitas/waktu,
 * hash pemilih dengan rahasia per pemilihan yang dihapus saat penghitungan. Kartu kode untuk pemilih tanpa akun.
 */
class EvotingResource extends Resource
{
    protected static ?string $model = Evoting::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHandRaised;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sdm;

    protected static ?string $navigationLabel = 'E-Voting';

    protected static ?string $modelLabel = 'pemilihan';

    protected static ?string $pluralModelLabel = 'E-Voting';

    protected static ?string $slug = 'layanan/e-voting';

    protected static ?int $navigationSort = 78;

    public static function canAccess(): bool
    {
        return app(FeatureFlags::class)->enabled('evoting') && parent::canAccess();
    }

    public static function canViewAny(): bool
    {
        return Aksi::bisa('evoting.view') || Aksi::bisa('evoting.pilih');
    }

    private static function bolehKelola(Evoting $e): bool
    {
        return Aksi::bisa('evoting.kelola') && AksesUnit::boleh(Aksi::actor(), $e->unit_id);
    }

    /** @return array<int, Component> */
    private static function isian(): array
    {
        return [Grid::make(2)->schema([
            TextInput::make('judul')->label('Judul')->required()->maxLength(191)->columnSpanFull(),
            Textarea::make('deskripsi')->label('Keterangan')->rows(2)->maxLength(3000)->columnSpanFull(),
            DateTimePicker::make('mulai')->label('Mulai')->seconds(false)->native(false),
            DateTimePicker::make('selesai')->label('Selesai')->seconds(false)->native(false),
            Select::make('unit_id')->label('Unit')->options(fn (): array => Pilihan::unit())->placeholder('Yayasan'),
            Toggle::make('pemilih_semua_santri')->label('Semua '.istilah('santri').' aktif memilih')->inline(false),
            Select::make('pemilih_kelas_ids')->label('Pemilih per kelas')->multiple()->searchable()->options(fn (): array => Pilihan::kelas()),
            CheckboxList::make('pemilih_peran')->label('Pemilih per peran (akun)')->options(fn (): array => Pilihan::peran())->columns(2),
            Repeater::make('kandidat')->label('Kandidat')->minItems(2)->maxItems(20)->defaultItems(2)->columnSpanFull()->reorderable()
                ->itemLabel(fn (array $state): ?string => $state['nama'] ?? null)
                ->schema([
                    TextInput::make('nama')->label('Nama')->required()->maxLength(191),
                    Textarea::make('visi_misi')->label('Visi & misi')->rows(2)->maxLength(3000),
                ]),
        ])];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->withCount(['pemilih', 'pemilih as sudah_count' => fn (Builder $w) => $w->where('sudah_memilih', true)])
                ->when(! Aksi::bisa('evoting.view'), fn (Builder $w) => $w->where('status', StatusLayanan::Dibuka->value)))
            ->emptyStateIcon(Heroicon::OutlinedHandRaised)
            ->emptyStateHeading('Belum ada pemilihan')
            ->columns([
                TextColumn::make('judul')->label('Pemilihan')->searchable()->wrap(),
                TextColumn::make('mulai')->label('Mulai')->dateTime('d/m H:i')->placeholder('—'),
                TextColumn::make('selesai')->label('Selesai')->dateTime('d/m H:i')->placeholder('—'),
                TextColumn::make('partisipasi')->label('Partisipasi')->extraAttributes(['class' => 'nq-angka'])->alignEnd()
                    ->state(fn (Evoting $r): string => ((int) $r->getAttribute('sudah_count')).' / '.((int) $r->getAttribute('pemilih_count'))),
                TextColumn::make('status')->label('Status')->badge(),
            ])
            ->headerActions([
                Action::make('buat')->label('Buat pemilihan')->icon(Heroicon::OutlinedPlus)->visible(fn (): bool => Aksi::bisa('evoting.kelola'))
                    ->schema(self::isian())->modalWidth('4xl')
                    ->action(fn (array $data) => Aksi::modal(app(SimpanEvoting::class), [...Aksi::polos($data), 'pemilih_semua_santri' => (bool) ($data['pemilih_semua_santri'] ?? false),
                        'pemilih_kelas_ids' => array_map('intval', (array) ($data['pemilih_kelas_ids'] ?? [])), 'pemilih_peran' => array_values((array) ($data['pemilih_peran'] ?? [])),
                        'kandidat' => array_values(array_map(fn (array $k): array => Aksi::polos($k), (array) $data['kandidat']))])),
            ])
            ->recordActions([
                Action::make('pilih')->label('Beri suara')->icon(Heroicon::OutlinedCheckCircle)
                    ->visible(fn (Evoting $r): bool => $r->status === StatusLayanan::Dibuka && Aksi::bisa('evoting.pilih'))
                    ->modalDescription('Pilihan Anda rahasia dan tidak dapat diubah.')
                    ->schema(fn (Evoting $r): array => [Radio::make('evoting_kandidat_id')->label('Kandidat')->required()
                        ->options($r->kandidat()->orderBy('nomor_urut')->get()->mapWithKeys(fn (EvotingKandidat $k): array => [$k->id => "{$k->nomor_urut}. {$k->nama}"])->all())
                        ->descriptions($r->kandidat()->whereNotNull('visi_misi')->pluck('visi_misi', 'id')->all())])
                    ->action(fn (array $data, Evoting $r) => Aksi::modal(app(BeriSuara::class), ['evoting_id' => $r->id, 'evoting_kandidat_id' => (int) $data['evoting_kandidat_id']])),
                Action::make('buka')->label('Buka pemilihan')->icon(Heroicon::OutlinedPlay)
                    ->visible(fn (Evoting $r): bool => $r->status === StatusLayanan::Draf && self::bolehKelola($r))
                    ->requiresConfirmation()->modalDescription('Daftar pemilih dikunci dan kode pemilih dibuat. Kandidat tidak dapat diubah lagi.')
                    ->action(fn (Evoting $r) => Aksi::jalankanAtauBeritahu(app(BukaEvoting::class), ['evoting_id' => $r->id])),
                Action::make('kartu')->label('Kartu pemilih')->icon(Heroicon::OutlinedPrinter)->color('gray')
                    ->visible(fn (Evoting $r): bool => $r->status === StatusLayanan::Dibuka && self::bolehKelola($r))
                    ->url(fn (Evoting $r): string => route('filament.admin.layanan.kartu-pemilih', $r->id), shouldOpenInNewTab: true),
                Action::make('tutup')->label('Tutup & hitung')->icon(Heroicon::OutlinedStop)->color('danger')
                    ->visible(fn (Evoting $r): bool => $r->status === StatusLayanan::Dibuka && self::bolehKelola($r))
                    ->requiresConfirmation()->modalDescription('Suara dihitung, semua kode pemilih dan kunci rahasia dihapus permanen.')
                    ->action(fn (Evoting $r) => Aksi::jalankanAtauBeritahu(app(TutupEvoting::class), ['evoting_id' => $r->id])),
                Action::make('hasil')->label('Hasil')->icon(Heroicon::OutlinedChartBar)->color('gray')
                    ->visible(fn (Evoting $r): bool => $r->status === StatusLayanan::Dihitung)
                    ->modalContent(fn (Evoting $r) => view('filament.layanan.evoting-hasil', ['e' => $r]))
                    ->modalSubmitAction(false)->modalCancelActionLabel('Tutup'),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageEvoting::route('/')];
    }
}
