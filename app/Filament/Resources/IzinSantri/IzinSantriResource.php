<?php

namespace App\Filament\Resources\IzinSantri;

use App\Actions\Absensi\CatatGerbangIzin;
use App\Actions\Absensi\PutuskanIzinSantri;
use App\Enums\JenisIzinSantri;
use App\Enums\StatusIzinSantri;
use App\Enums\StatusSantri;
use App\Filament\Resources\IzinSantri\Pages\CreateIzinSantri;
use App\Filament\Resources\IzinSantri\Pages\ListIzinSantri;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Models\IzinSantri;
use App\Models\Santri;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Surat izin keluar/pulang/sakit santri dan pencatatan keluar–kembali (SPEC §6.4). */
class IzinSantriResource extends Resource
{
    protected static ?string $model = IzinSantri::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowRightStartOnRectangle;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Pembinaan;

    protected static ?string $navigationLabel = 'Izin Keluar/Masuk';

    protected static ?string $modelLabel = 'izin';

    protected static ?string $pluralModelLabel = 'Izin Keluar/Masuk';

    protected static ?string $slug = 'izin-santri';

    protected static ?int $navigationSort = 10;

    public static function getNavigationBadge(): ?string
    {
        $n = IzinSantri::query()->where('status', StatusIzinSantri::Diajukan->value)->count();

        return $n > 0 ? (string) $n : null;
    }

    public static function form(Schema $schema): Schema
    {
        $label = fn (Santri $s): string => "{$s->nis} — {$s->nama}".($s->kelas ? " ({$s->kelas->nama})" : '');

        return $schema->components([
            Section::make('Surat izin')->columns(2)->schema([
                Select::make('santri_id')->label(istilah('santri'))->required()->searchable()->columnSpanFull()
                    ->getSearchResultsUsing(fn (string $search): array => Santri::query()->with('kelas')
                        ->where('status', StatusSantri::Aktif->value)
                        ->where(fn ($q) => $q->where('nama', 'like', "%{$search}%")->orWhere('nis', 'like', "%{$search}%"))
                        ->orderBy('nama')->limit(30)->get()->mapWithKeys(fn (Santri $s): array => [$s->id => $label($s)])->all())
                    ->getOptionLabelUsing(fn (mixed $value): ?string => ($s = Santri::query()->with('kelas')->find($value)) ? $label($s) : null),
                Select::make('jenis')->label('Jenis izin')->options(JenisIzinSantri::class)->default(JenisIzinSantri::Keluar->value)->required(),
                TextInput::make('keperluan')->label('Keperluan')->required()->minLength(3)->maxLength(255),
                TextInput::make('tujuan')->label('Tujuan')->maxLength(255),
                TextInput::make('penjemput')->label('Penjemput')->maxLength(150),
                DateTimePicker::make('mulai')->label('Mulai')->seconds(false)->default(now()->startOfMinute())->required(),
                DateTimePicker::make('rencana_kembali')->label('Rencana kembali')->seconds(false)->default(now()->startOfMinute()->addHours(3))->required()->after('mulai'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->emptyStateIcon(Heroicon::OutlinedDocumentText)
            ->emptyStateHeading('Belum ada surat izin')
            ->emptyStateDescription('Izin keluar, pulang, atau sakit yang diajukan akan tampil di sini beserta status gerbangnya.')
            ->defaultSort('mulai', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['santri' => fn ($q) => $q->withoutGlobalScope('kelas'), 'santri.kelas']))
            ->columns([
                TextColumn::make('santri.nama')->label(istilah('santri'))->searchable()
                    ->description(fn (IzinSantri $r): string => trim(($r->santri->kelas->nama ?? '').' · '.$r->jenis->getLabel(), ' ·')),
                TextColumn::make('keperluan')->label('Keperluan')->limit(40)->wrap(),
                TextColumn::make('mulai')->label('Mulai')->dateTime('d/m H:i')->sortable(),
                TextColumn::make('rencana_kembali')->label('Rencana kembali')->dateTime('d/m H:i'),
                TextColumn::make('status')->label('Status')->badge()
                    ->description(fn (IzinSantri $r): ?string => $r->isTerlambat() ? 'Terlambat '.$r->menitTerlambat().' menit' : null),
                TextColumn::make('nomor')->label('Nomor')->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')->options(StatusIzinSantri::class),
                SelectFilter::make('jenis')->label('Jenis')->options(JenisIzinSantri::class),
                SelectFilter::make('unit_id')->label('Unit')->options(fn (): array => Pilihan::unit()),
                Filter::make('di_luar')->label('Sedang di luar')->query(fn (Builder $query) => $query->where('status', StatusIzinSantri::Keluar->value)),
                Filter::make('terlambat')->label('Terlambat kembali')->query(fn (Builder $query) => $query
                    ->where('status', StatusIzinSantri::Keluar->value)
                    ->where('rencana_kembali', '<', now()->subMinutes((int) pengaturan('absensi.toleransi_kembali_menit', 15)))),
            ])
            ->recordActions([
                Action::make('setujui')->label('Setujui')->icon(Heroicon::OutlinedCheck)->color('success')
                    ->visible(fn (IzinSantri $r): bool => $r->status === StatusIzinSantri::Diajukan && self::bisa('izin_santri.putuskan'))
                    ->requiresConfirmation()
                    ->action(fn (IzinSantri $r) => Aksi::jalankanAtauBeritahu(app(PutuskanIzinSantri::class), ['izin_id' => $r->id, 'keputusan' => 'setujui'])),
                Action::make('keluar')->label('Catat keluar')->icon(Heroicon::OutlinedArrowRightStartOnRectangle)->color('warning')
                    ->visible(fn (IzinSantri $r): bool => $r->status === StatusIzinSantri::Disetujui && self::bisa('izin_santri.gerbang'))
                    ->requiresConfirmation()
                    ->action(fn (IzinSantri $r) => Aksi::jalankanAtauBeritahu(app(CatatGerbangIzin::class), ['izin_id' => $r->id, 'aksi' => 'keluar'])),
                Action::make('kembali')->label('Catat kembali')->icon(Heroicon::OutlinedArrowLeftEndOnRectangle)->color('success')
                    ->visible(fn (IzinSantri $r): bool => $r->status === StatusIzinSantri::Keluar && self::bisa('izin_santri.gerbang'))
                    ->requiresConfirmation()
                    ->action(fn (IzinSantri $r) => Aksi::jalankanAtauBeritahu(app(CatatGerbangIzin::class), ['izin_id' => $r->id, 'aksi' => 'kembali'])),
                ActionGroup::make([
                    Action::make('cetak')->label('Cetak surat izin')->icon(Heroicon::OutlinedPrinter)
                        ->visible(fn (IzinSantri $r): bool => $r->nomor !== null)
                        ->url(fn (IzinSantri $r): string => route('filament.admin.cetak.surat-izin', $r), shouldOpenInNewTab: true),
                    Action::make('tolak')->label('Tolak')->icon(Heroicon::OutlinedXMark)->color('danger')
                        ->visible(fn (IzinSantri $r): bool => $r->status === StatusIzinSantri::Diajukan && self::bisa('izin_santri.putuskan'))
                        ->schema([TextInput::make('alasan')->label('Alasan penolakan')->required()->maxLength(255)])
                        ->action(fn (IzinSantri $r, array $data) => Aksi::jalankanAtauBeritahu(app(PutuskanIzinSantri::class), ['izin_id' => $r->id, 'keputusan' => 'tolak', 'alasan' => $data['alasan']])),
                    Action::make('batal')->label('Batalkan')->icon(Heroicon::OutlinedNoSymbol)->color('gray')
                        ->visible(fn (IzinSantri $r): bool => in_array($r->status, [StatusIzinSantri::Diajukan, StatusIzinSantri::Disetujui], true) && self::bisa('izin_santri.putuskan'))
                        ->schema([TextInput::make('alasan')->label('Alasan pembatalan')->required()->maxLength(255)])
                        ->action(fn (IzinSantri $r, array $data) => Aksi::jalankanAtauBeritahu(app(PutuskanIzinSantri::class), ['izin_id' => $r->id, 'keputusan' => 'batal', 'alasan' => $data['alasan']])),
                ]),
            ]);
    }

    private static function bisa(string $izin): bool
    {
        return auth()->user()?->can($izin) ?? false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListIzinSantri::route('/'),
            'create' => CreateIzinSantri::route('/tambah'),
        ];
    }
}
