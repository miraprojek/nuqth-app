<?php

namespace App\Filament\Resources\CutiPengajuan;

use App\Actions\Kepegawaian\AjukanCuti;
use App\Actions\Kepegawaian\PutuskanCuti;
use App\Actions\Kepegawaian\SimpanCutiJenis;
use App\Enums\StatusDokumen;
use App\Filament\Resources\CutiPengajuan\Pages\ManageCutiPengajuan;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\PenandaMenu;
use App\Filament\Support\Pilihan;
use App\Models\CutiJenis;
use App\Models\CutiPengajuan;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Cuti pegawai (D-084): jenis & kuota, pengajuan → persetujuan (oleh pejabat lain), absensi cuti otomatis.
 */
class CutiPengajuanResource extends Resource
{
    use PenandaMenu;

    protected static function kunciPenanda(): array
    {
        return ['cuti'];
    }

    protected static ?string $model = CutiPengajuan::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSun;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sdm;

    protected static ?string $navigationLabel = 'Cuti';

    protected static ?string $modelLabel = 'pengajuan cuti';

    protected static ?string $pluralModelLabel = 'Cuti';

    protected static ?string $slug = 'sdm/cuti';

    protected static ?int $navigationSort = 32;

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(function (Builder $query): void {
                $query->with(['pegawai.user', 'jenis']);
                $user = auth()->user();

                if ($user !== null && ! $user->can('cuti.setujui') && ! $user->can('cuti.kelola') && ! $user->can('cuti.view')) {
                    $query->whereHas('pegawai', fn (Builder $p) => $p->where('user_id', $user->id));
                }
            })
            ->emptyStateIcon(Heroicon::OutlinedSun)
            ->emptyStateHeading('Belum ada pengajuan cuti')
            ->columns([
                TextColumn::make('pegawai')->label('Pegawai')->state(fn (CutiPengajuan $r): string => (string) $r->pegawai?->nama()),
                TextColumn::make('jenis.nama')->label('Jenis'),
                TextColumn::make('mulai')->label('Mulai')->date('d/m/Y')->sortable(),
                TextColumn::make('selesai')->label('Selesai')->date('d/m/Y'),
                TextColumn::make('hari')->label('Hari kerja')->alignEnd(),
                TextColumn::make('alasan')->label('Alasan')->limit(40)->wrap(),
                TextColumn::make('status')->label('Status')->badge(),
            ])
            ->filters([SelectFilter::make('status')->label('Status')->options(StatusDokumen::class)])
            ->headerActions([
                Action::make('jenis')->label('Jenis cuti')->icon(Heroicon::OutlinedTag)->color('gray')
                    ->visible(fn (): bool => Aksi::bisa('cuti.kelola'))
                    ->schema([Grid::make(2)->schema([
                        TextInput::make('kode')->label('Kode')->required()->maxLength(20),
                        TextInput::make('nama')->label('Nama')->required()->maxLength(100),
                        TextInput::make('kuota_tahunan')->label('Kuota per tahun (hari)')->integer()->minValue(0)->default(12)->required(),
                        Toggle::make('potong_saldo')->label('Memotong kuota')->default(true),
                    ])])
                    ->action(fn (array $data) => Aksi::modal(app(SimpanCutiJenis::class), [...Aksi::polos($data), 'kuota_tahunan' => (int) $data['kuota_tahunan'], 'potong_saldo' => (bool) ($data['potong_saldo'] ?? false)])),
                Action::make('ajukan')->label('Ajukan cuti')->icon(Heroicon::OutlinedPlus)
                    ->visible(fn (): bool => Aksi::bisa('cuti.ajukan'))
                    ->schema([Grid::make(2)->schema([
                        Select::make('pegawai_id')->label('Pegawai (kosongkan = diri sendiri)')->options(fn (): array => Pilihan::pegawai(false))->searchable()
                            ->visible(fn (): bool => Aksi::bisa('cuti.kelola')),
                        Select::make('cuti_jenis_id')->label('Jenis cuti')->options(fn (): array => CutiJenis::query()->where('is_aktif', true)->pluck('nama', 'id')->all())->required(),
                        DatePicker::make('mulai')->label('Mulai')->native(false)->displayFormat('d/m/Y')->required(),
                        DatePicker::make('selesai')->label('Selesai')->native(false)->displayFormat('d/m/Y')->required(),
                        Textarea::make('alasan')->label('Alasan')->required()->maxLength(500)->columnSpanFull(),
                    ])])
                    ->action(fn (array $data) => Aksi::modal(app(AjukanCuti::class), Aksi::polos($data))),
            ])
            ->recordActions([
                Action::make('setujui')->label('Setujui')->icon(Heroicon::OutlinedCheck)->color('success')
                    ->visible(fn (CutiPengajuan $r): bool => Aksi::bisa('cuti.setujui') && $r->status === StatusDokumen::Diajukan)
                    ->requiresConfirmation()->modalDescription('Hari kerja dalam rentang cuti tercatat sebagai "Cuti" di absensi pegawai.')
                    ->action(fn (CutiPengajuan $r) => Aksi::modal(app(PutuskanCuti::class), ['id' => $r->id, 'setujui' => true])),
                Action::make('tolak')->label('Tolak')->icon(Heroicon::OutlinedXMark)->color('danger')
                    ->visible(fn (CutiPengajuan $r): bool => Aksi::bisa('cuti.setujui') && $r->status === StatusDokumen::Diajukan)
                    ->schema([Textarea::make('catatan')->label('Alasan penolakan')->required()->maxLength(500)])
                    ->action(fn (CutiPengajuan $r, array $data) => Aksi::modal(app(PutuskanCuti::class), ['id' => $r->id, 'setujui' => false, 'catatan' => $data['catatan']])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageCutiPengajuan::route('/')];
    }
}
