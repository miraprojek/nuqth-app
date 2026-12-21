<?php

namespace App\Filament\Resources\Mapel;

use App\Actions\Akademik\AturIntegrasiMapel;
use App\Actions\Akademik\HapusMapel;
use App\Enums\BahasaPengantar;
use App\Enums\KelompokMapel;
use App\Enums\Kesukaran;
use App\Enums\ModeIntegrasi;
use App\Enums\RumpunMapel;
use App\Filament\Resources\Mapel\Pages\CreateMapel;
use App\Filament\Resources\Mapel\Pages\EditMapel;
use App\Filament\Resources\Mapel\Pages\ListMapel;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Models\BidangStudi;
use App\Models\Mapel;
use App\Models\MapelIntegrasi;
use App\Models\TahunAjaran;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/** Mata pelajaran per unit: diniyah, umum, muatan lokal, kejuruan (SPEC §6.1). */
class MapelResource extends Resource
{
    protected static ?string $model = Mapel::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBookOpen;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Akademik;

    protected static ?string $navigationLabel = 'Mata Pelajaran';

    protected static ?string $modelLabel = 'mata pelajaran';

    protected static ?string $pluralModelLabel = 'Mata Pelajaran';

    protected static ?string $slug = 'mapel';

    protected static ?string $recordTitleAttribute = 'nama';

    protected static ?int $navigationSort = 41;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Mata pelajaran')->columns(2)->schema([
                Select::make('unit_id')->label('Unit')->options(fn (): array => Pilihan::unit())->required()->disabledOn('edit'),
                TextInput::make('kode')->label('Kode')->required()->maxLength(20),
                TextInput::make('nama')->label('Nama')->required()->maxLength(100),
                TextInput::make('nama_arab')->label('Nama Arab')->maxLength(100)->extraInputAttributes(['dir' => 'rtl', 'lang' => 'ar']),
                Select::make('kelompok')->label('Kelompok')->options(KelompokMapel::class)->required(),
                Select::make('rumpun')->label('Rumpun')->options(RumpunMapel::class)->required(fn (string $operation): bool => $operation === 'edit')
                    ->helperText('Menentukan rombel tempat mapel diajarkan. Kosong = mengikuti unit & kelompok.'),
                Select::make('bidang_studi_id')->label('Bidang studi')->options(fn (): array => BidangStudi::query()->orderBy('urutan')->pluck('nama', 'id')->all())->searchable(),
                TextInput::make('bobot_sks')->label('Bobot SKS')->numeric()->minValue(0)->maxValue(100)
                    ->helperText('0 = terintegrasi ke mapel lain (tanpa jadwal). Kosong = belum diisi.'),
                Toggle::make('is_kokurikuler')->label('Kokurikuler P5')->default(false),
                Select::make('bahasa_pengantar')->label('Bahasa pengantar')->options(BahasaPengantar::class)->default(BahasaPengantar::Indonesia->value)->required(),
                TextInput::make('kkm')->label('KKM')->numeric()->minValue(0)->maxValue(100)->default(70)->required(),
                TextInput::make('urutan')->label('Urutan di rapor')->numeric()->minValue(0)->maxValue(999)->default(0),
                Select::make('kesukaran')->label('Kesukaran ujian')->options(Kesukaran::class)->placeholder('Sedang')
                    ->helperText('Dipakai penyusun jadwal ujian tulis: mapel berat disebar ke hari berbeda.'),
                Toggle::make('non_tulis')->label('Tidak diujikan tulis')->default(false)
                    ->helperText('Mis. praktik atau hafalan. Mapel ini tidak masuk jadwal ujian tulis.'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('urutan')
            ->columns([
                TextColumn::make('unit.nama')->label('Unit')->sortable(),
                TextColumn::make('kode')->label('Kode')->searchable(),
                TextColumn::make('nama')->label('Nama')->searchable()->sortable(),
                TextColumn::make('nama_arab')->label('Nama Arab')->placeholder('—'),
                TextColumn::make('kelompok')->label('Kelompok')->badge(),
                TextColumn::make('rumpun')->label('Rumpun')->badge(),
                TextColumn::make('bobot_sks')->label('SKS')->placeholder('Belum diisi'),
                TextColumn::make('bahasa_pengantar')->label('Bahasa')->badge()->color('gray'),
                TextColumn::make('kkm')->label('KKM'),
            ])
            ->filters([
                SelectFilter::make('unit_id')->label('Unit')->options(fn (): array => Pilihan::unit()),
                SelectFilter::make('rumpun')->label('Rumpun')->options(RumpunMapel::class),
                SelectFilter::make('kelompok')->label('Kelompok')->options(KelompokMapel::class),
            ])
            ->recordActions([
                self::aksiIntegrasi(),
                EditAction::make(),
                Action::make('hapus')
                    ->label('Hapus')
                    ->icon(Heroicon::OutlinedTrash)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->visible(fn (Mapel $record): bool => auth()->user()?->can('delete', $record) ?? false)
                    ->action(fn (Mapel $record) => Aksi::jalankanAtauBeritahu(app(HapusMapel::class), ['mapel_id' => $record->id])),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMapel::route('/'),
            'create' => CreateMapel::route('/tambah'),
            'edit' => EditMapel::route('/{record}/ubah'),
        ];
    }

    /** Pemetaan mapel tumpang tindih / 0 SKS untuk tahun ajaran aktif (D-139). */
    private static function aksiIntegrasi(): Action
    {
        $periode = fn (Mapel $m): string => (string) TahunAjaran::query()->withoutGlobalScopes()->where('unit_id', $m->unit_id)->where('is_aktif', true)->value('nama');

        return Action::make('integrasi')
            ->label('Integrasi')
            ->icon(Heroicon::OutlinedLink)
            ->color('gray')
            ->visible(fn (Mapel $record): bool => (auth()->user()?->can('mapel.update') ?? false) && $periode($record) !== '')
            ->modalHeading(fn (Mapel $record): string => "Integrasi {$record->nama} ({$periode($record)})")
            ->fillForm(function (Mapel $record) use ($periode): array {
                $baris = MapelIntegrasi::query()->where('mapel_id', $record->id)->where('tahun_ajaran', $periode($record))->get();

                return ['mode' => ($baris->first()->mode ?? ($record->bobot_sks === 0 ? ModeIntegrasi::Terintegrasi : ModeIntegrasi::NilaiRujukan))->value, 'induk_ids' => $baris->pluck('mapel_induk_id')->all()];
            })
            ->schema([
                Select::make('mode')->label('Cara integrasi')->options(ModeIntegrasi::class)->required()
                    ->helperText('Nilai rujukan: nilai cukup diinput sekali di rombel formal, lalu dibaca Rapor Pondok.'),
                Select::make('induk_ids')->label('Mapel induk')->multiple()->searchable()
                    ->options(fn (Mapel $record): array => Mapel::query()->withoutGlobalScope('unit')->with('unit')->whereKeyNot($record->id)->orderBy('nama')->get()
                        ->mapWithKeys(fn (Mapel $m): array => [$m->id => "{$m->nama} ({$m->unit->kode})"])->all())
                    ->helperText('Kosongkan untuk melepas integrasi.'),
            ])
            ->action(fn (Mapel $record, array $data) => Aksi::jalankanAtauBeritahu(app(AturIntegrasiMapel::class), [
                ...Aksi::polos($data), 'mapel_id' => $record->id, 'tahun_ajaran' => $periode($record), 'induk_ids' => array_values($data['induk_ids'] ?? []),
            ]));
    }
}
