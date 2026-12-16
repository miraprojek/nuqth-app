<?php

namespace App\Filament\Resources\Sop;

use App\Actions\Mutu\SimpanSop;
use App\Actions\Mutu\TerbitkanVersiSop;
use App\Enums\StatusSop;
use App\Filament\Resources\Sop\Pages\ManageSop;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Models\DokumenResmi;
use App\Models\Sop;
use App\Mutu\Bidang;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** SOP berversi (SPEC §6.9): identitas SOP + riwayat versi; versi baru tidak menimpa versi lama. */
class SopResource extends Resource
{
    protected static ?string $model = Sop::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQueueList;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sdm;

    protected static ?string $navigationLabel = 'SOP';

    protected static ?string $modelLabel = 'SOP';

    protected static ?string $pluralModelLabel = 'Standar Operasional Prosedur';

    protected static ?string $slug = 'mutu/sop';

    protected static ?int $navigationSort = 63;

    /** @return array<int, Component> */
    private static function isian(): array
    {
        return [
            TextInput::make('kode')->label('Kode')->required()->maxLength(30)->placeholder('mis. SOP-KES-01'),
            TextInput::make('judul')->label('Judul')->required()->maxLength(191),
            Select::make('bidang')->label('Bidang')->options(Bidang::DAFTAR)->required(),
            Pilihan::pengguna('pemilik_user_id', 'Pemilik proses'),
            Select::make('unit_id')->label('Unit')->options(fn (): array => Pilihan::unit())->placeholder('Seluruh pondok'),
        ];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('kode')
            ->modifyQueryUsing(fn (Builder $query) => $query->with('pemilik')->withCount('versi'))
            ->emptyStateIcon(Heroicon::OutlinedQueueList)
            ->emptyStateHeading('Belum ada SOP')
            ->emptyStateDescription('Buat SOP, lalu terbitkan versi pertama agar berlaku.')
            ->columns([
                TextColumn::make('kode')->label('Kode')->searchable()->extraAttributes(['class' => 'nq-kode']),
                TextColumn::make('judul')->label('Judul')->searchable()->wrap(),
                TextColumn::make('bidang')->label('Bidang')->formatStateUsing(fn (string $state): string => Bidang::DAFTAR[$state] ?? $state),
                TextColumn::make('versi_berlaku')->label('Versi berlaku')->alignEnd()->extraAttributes(['class' => 'nq-angka'])->placeholder('—')
                    ->formatStateUsing(fn (?int $state): string => $state === null ? '—' : 'v'.$state),
                TextColumn::make('versi_count')->label('Riwayat')->alignEnd()->extraAttributes(['class' => 'nq-angka'])->suffix(' versi'),
                TextColumn::make('status')->label('Status')->badge(),
                TextColumn::make('pemilik.name')->label('Pemilik')->placeholder('—')->toggleable(),
            ])
            ->filters([
                SelectFilter::make('bidang')->label('Bidang')->options(Bidang::DAFTAR),
                SelectFilter::make('status')->label('Status')->options(StatusSop::class),
            ])
            ->headerActions([
                Action::make('tambah')->label('SOP baru')->icon(Heroicon::OutlinedPlus)->visible(fn (): bool => Aksi::bisa('mutu.kelola'))
                    ->schema(self::isian())
                    ->action(fn (array $data) => Aksi::modal(app(SimpanSop::class), Aksi::polos($data))),
            ])
            ->recordActions([
                Action::make('versi')->label('Terbitkan versi')->icon(Heroicon::OutlinedDocumentPlus)
                    ->visible(fn (Sop $record): bool => $record->status !== StatusSop::Dicabut && Aksi::bisa('mutu.kelola'))
                    ->modalDescription('Versi baru langsung berlaku; versi lama tetap tersimpan sebagai riwayat.')
                    ->fillForm(fn (Sop $record): array => ['isi' => $record->versi()->orderByDesc('versi')->value('isi'), 'berlaku_mulai' => today()->toDateString()])
                    ->schema([
                        Textarea::make('isi')->label('Langkah-langkah')->rows(12)->required()->maxLength(20000),
                        TextInput::make('catatan_perubahan')->label('Catatan perubahan')->maxLength(500),
                        DatePicker::make('berlaku_mulai')->label('Berlaku mulai')->native(false)->displayFormat('d/m/Y')->required(),
                        Select::make('dokumen_resmi_id')->label('Dokumen pengesahan (opsional)')->searchable()
                            ->options(fn (): array => DokumenResmi::query()->latest('tanggal')->limit(200)->pluck('judul', 'id')->all()),
                    ])->modalWidth('4xl')
                    ->action(fn (array $data, Sop $record) => Aksi::modal(app(TerbitkanVersiSop::class), [...Aksi::polos($data), 'sop_id' => $record->id,
                        'berlaku_mulai' => substr((string) $data['berlaku_mulai'], 0, 10)])),
                Action::make('riwayat')->label('Riwayat')->icon(Heroicon::OutlinedClock)->color('gray')
                    ->visible(fn (Sop $record): bool => $record->versi_berlaku !== null)
                    ->modalHeading(fn (Sop $record): string => $record->kode.' · '.$record->judul)
                    ->modalContent(fn (Sop $record) => view('filament.mutu.sop-riwayat', ['sop' => $record, 'versi' => $record->versi()->with('pengesah')->orderByDesc('versi')->get()]))
                    ->modalSubmitAction(false)->modalCancelActionLabel('Tutup')->modalWidth('4xl'),
                Action::make('ubah')->label('Ubah')->icon(Heroicon::OutlinedPencilSquare)->color('gray')->visible(fn (): bool => Aksi::bisa('mutu.kelola'))
                    ->fillForm(fn (Sop $record): array => ['kode' => $record->kode, 'judul' => $record->judul, 'bidang' => $record->bidang,
                        'pemilik_user_id' => $record->pemilik_user_id, 'unit_id' => $record->unit_id])
                    ->schema(self::isian())
                    ->action(fn (array $data, Sop $record) => Aksi::modal(app(SimpanSop::class), [...Aksi::polos($data), 'sop_id' => $record->id])),
                Action::make('cabut')->label('Cabut')->icon(Heroicon::OutlinedNoSymbol)->color('danger')
                    ->visible(fn (Sop $record): bool => $record->status === StatusSop::Berlaku && Aksi::bisa('mutu.kelola'))
                    ->requiresConfirmation()->modalDescription('SOP dicabut dan tidak berlaku lagi; riwayat versinya tetap tersimpan.')
                    ->action(fn (Sop $record) => Aksi::jalankanAtauBeritahu(app(SimpanSop::class), ['sop_id' => $record->id, 'kode' => $record->kode, 'judul' => $record->judul,
                        'bidang' => $record->bidang, 'unit_id' => $record->unit_id, 'pemilik_user_id' => $record->pemilik_user_id, 'cabut' => true])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageSop::route('/')];
    }
}
