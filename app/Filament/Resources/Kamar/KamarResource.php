<?php

namespace App\Filament\Resources\Kamar;

use App\Actions\Asrama\BuatKamar;
use App\Actions\Asrama\TempatkanKamar;
use App\Actions\Asrama\UbahKamar;
use App\Filament\Resources\Kamar\Pages\ManageKamar;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Models\AsramaGedung;
use App\Models\Kamar;
use App\Models\KamarPenghuni;
use App\Support\Pembinaan\AksesPembinaan;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Kamar asrama, musyrif, dan penempatan santri (SPEC §6.7 Asrama). Semua tulis lewat Action. */
class KamarResource extends Resource
{
    protected static ?string $model = Kamar::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHomeModern;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Pembinaan;

    protected static ?string $navigationLabel = 'Asrama';

    protected static ?string $modelLabel = 'kamar';

    protected static ?string $pluralModelLabel = 'Asrama & Kamar';

    protected static ?string $slug = 'asrama';

    protected static ?int $navigationSort = 60;

    /** @return array<int, string> */
    public static function pilihanGedung(): array
    {
        return AsramaGedung::query()->where('is_aktif', true)->orderBy('nama')->pluck('nama', 'id')->all();
    }

    /** @return list<Field> */
    private static function isian(bool $baru): array
    {
        return array_values(array_filter([
            $baru ? Select::make('asrama_gedung_id')->label('Gedung')->options(fn (): array => self::pilihanGedung())->required() : null,
            TextInput::make('nama')->label('Nama kamar')->required()->maxLength(50),
            TextInput::make('lantai')->label('Lantai')->maxLength(10),
            TextInput::make('kapasitas')->label('Kapasitas')->numeric()->minValue(1)->maxValue(100)->default(8)->required(),
            Select::make('musyrif_id')->label(istilah('musyrif'))->options(fn (): array => Pilihan::pegawai(false))->searchable(),
            $baru ? null : Toggle::make('is_aktif')->label('Aktif'),
        ]));
    }

    public static function table(Table $table): Table
    {
        return $table
            ->emptyStateIcon(Heroicon::OutlinedHomeModern)
            ->emptyStateHeading('Belum ada kamar')
            ->emptyStateDescription('Tambahkan gedung asrama, lalu kamar beserta '.mb_strtolower(istilah('musyrif')).'nya.')
            ->defaultSort('nama')
            ->modifyQueryUsing(function (Builder $query): Builder {
                $ids = AksesPembinaan::kamar(Aksi::actor());

                return $query->with(['gedung', 'musyrif.user'])->withCount('penghuniAktif')->when($ids !== null, fn (Builder $q) => $q->whereIn('id', $ids));
            })
            ->columns([
                TextColumn::make('nama')->label('Kamar')->searchable()->description(fn (Kamar $r): string => $r->gedung->nama.($r->lantai ? ' · lantai '.$r->lantai : '')),
                TextColumn::make('penghuni_aktif_count')->label('Penghuni')->alignEnd()
                    ->formatStateUsing(fn (Kamar $r): string => $r->penghuni_aktif_count.' / '.$r->kapasitas)
                    ->color(fn (Kamar $r): ?string => $r->penghuni_aktif_count >= $r->kapasitas ? 'warning' : null)
                    ->icon(fn (Kamar $r): ?Heroicon => $r->penghuni_aktif_count >= $r->kapasitas ? Heroicon::OutlinedExclamationTriangle : null),
                TextColumn::make('musyrif_id')->label(istilah('musyrif'))->formatStateUsing(fn (Kamar $r): string => $r->musyrif?->nama() ?? '—')->placeholder('—'),
                IconColumn::make('is_aktif')->label('Aktif')->boolean(),
            ])
            ->filters([
                SelectFilter::make('asrama_gedung_id')->label('Gedung')->options(fn (): array => self::pilihanGedung()),
            ])
            ->headerActions([
                Action::make('tambah')->label('Tambah kamar')->icon(Heroicon::OutlinedPlus)
                    ->visible(fn (): bool => Aksi::bisa('asrama.kelola'))
                    ->schema(self::isian(true))
                    ->action(fn (array $data) => Aksi::modal(app(BuatKamar::class), Aksi::polos($data))),
            ])
            ->recordActions([
                Action::make('tempatkan')->label('Tempatkan')->icon(Heroicon::OutlinedUserPlus)
                    ->visible(fn (Kamar $r): bool => $r->is_aktif && Aksi::bisa('asrama.kelola'))
                    ->modalDescription(fn (Kamar $r): string => 'Kamar '.$r->labelLengkap().'. Santri yang masih di kamar lain akan dipindahkan.')
                    ->schema([
                        Pilihan::santri('santri_ids', true)->required(),
                        DatePicker::make('mulai')->label('Mulai menempati')->default(now()),
                        TextInput::make('catatan')->label('Catatan')->maxLength(255),
                    ])
                    ->action(fn (Kamar $r, array $data) => Aksi::modal(app(TempatkanKamar::class), Aksi::polos([...$data, 'kamar_id' => $r->id, 'santri_ids' => array_map('intval', $data['santri_ids'] ?? [])]))),
                Action::make('keluarkan')->label('Keluarkan')->icon(Heroicon::OutlinedUserMinus)->color('gray')
                    ->visible(fn (Kamar $r): bool => $r->penghuni_aktif_count > 0 && Aksi::bisa('asrama.kelola'))
                    ->schema(fn (Kamar $r): array => [
                        Select::make('santri_ids')->label('Penghuni yang keluar')->multiple()->required()
                            ->options(KamarPenghuni::query()->with(['santri' => fn ($q) => $q->withoutGlobalScopes(['unit', 'kelas'])])->where('kamar_id', $r->id)->whereNull('selesai')->get()
                                ->mapWithKeys(fn (KamarPenghuni $p): array => [$p->santri_id => $p->santri->nama])->all()),
                        TextInput::make('catatan')->label('Catatan')->maxLength(255),
                    ])
                    ->action(fn (array $data) => Aksi::modal(app(TempatkanKamar::class), Aksi::polos([...$data, 'kamar_id' => null, 'santri_ids' => array_map('intval', $data['santri_ids'] ?? [])]))),
                Action::make('ubah')->label('Ubah')->icon(Heroicon::OutlinedPencilSquare)->color('gray')
                    ->visible(fn (): bool => Aksi::bisa('asrama.kelola'))
                    ->fillForm(fn (Kamar $r): array => $r->only(['nama', 'lantai', 'kapasitas', 'musyrif_id', 'is_aktif']))
                    ->schema(self::isian(false))
                    ->action(fn (Kamar $r, array $data) => Aksi::modal(app(UbahKamar::class), ['id' => $r->id, ...$data])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageKamar::route('/')];
    }
}
