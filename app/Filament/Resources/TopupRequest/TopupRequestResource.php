<?php

namespace App\Filament\Resources\TopupRequest;

use App\Actions\Koperasi\AjukanTopup;
use App\Actions\Koperasi\AturBatasBelanja;
use App\Actions\Koperasi\VerifikasiTopup;
use App\Enums\StatusDokumen;
use App\Filament\Resources\TopupRequest\Pages\ManageTopupRequest;
use App\Filament\Support\Aksi;
use App\Filament\Support\AksiKeuangan;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Filament\Support\PilihanKeuangan;
use App\Models\TopupRequest;
use App\Support\FeatureFlags;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Top-up saldo koperasi santri (D-091): diajukan wali/loket → diverifikasi bendahara (jurnal + saldo bertambah).
 */
class TopupRequestResource extends Resource
{
    protected static ?string $model = TopupRequest::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCreditCard;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Keuangan;

    protected static ?string $navigationLabel = 'Top-up Saldo';

    protected static ?string $modelLabel = 'top-up';

    protected static ?string $pluralModelLabel = 'Top-up Saldo';

    protected static ?string $slug = 'keuangan/topup';

    protected static ?int $navigationSort = 62;

    public static function canAccess(): bool
    {
        return app(FeatureFlags::class)->enabled('koperasi') && parent::canAccess();
    }

    public static function getNavigationBadge(): ?string
    {
        $n = TopupRequest::query()->where('status', StatusDokumen::Menunggu->value)->count();

        return $n > 0 ? (string) $n : null;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['santri', 'wali']))
            ->emptyStateIcon(Heroicon::OutlinedCreditCard)
            ->emptyStateHeading('Belum ada permintaan top-up')
            ->columns([
                TextColumn::make('nomor')->label('Nomor')->fontFamily('mono')->searchable(),
                TextColumn::make('created_at')->label('Diajukan')->dateTime('d/m/Y H:i')->sortable(),
                TextColumn::make('santri.nama')->label(istilah('santri'))->searchable()->description(fn (TopupRequest $r): ?string => $r->wali?->nama),
                TextColumn::make('metode')->label('Metode')->formatStateUsing(fn (string $state): string => ucfirst($state))
                    ->description(fn (TopupRequest $r): ?string => $r->tanggal_transfer?->format('d/m/Y')),
                AksiKeuangan::kolomRupiah('jumlah', 'Jumlah'),
                TextColumn::make('status')->label('Status')->badge()->description(fn (TopupRequest $r): ?string => $r->alasan_tolak),
            ])
            ->filters([SelectFilter::make('status')->label('Status')->options([
                StatusDokumen::Menunggu->value => 'Menunggu', StatusDokumen::Diverifikasi->value => 'Diverifikasi', StatusDokumen::Ditolak->value => 'Ditolak',
            ])->default(StatusDokumen::Menunggu->value)])
            ->headerActions([
                Action::make('batas')->label('Batas belanja')->icon(Heroicon::OutlinedAdjustmentsVertical)->color('gray')
                    ->visible(fn (): bool => Aksi::bisa('koperasi.kelola'))
                    ->modalDescription('Kosongkan batas untuk kembali ke bawaan pondok; isi 0 untuk tanpa batas.')
                    ->schema([Pilihan::santri()->required(), PilihanKeuangan::rupiah('batas_harian', 'Batas harian')->minValue(0), TextInput::make('catatan')->label('Catatan')->maxLength(255)])
                    ->action(function (array $data) {
                        $input = Aksi::polos($data);

                        if (isset($input['batas_harian'])) {
                            $input['batas_harian'] = (int) $input['batas_harian'];
                        } elseif (($data['batas_harian'] ?? null) === '0' || ($data['batas_harian'] ?? null) === 0) {
                            $input['batas_harian'] = 0;
                        }

                        return Aksi::modal(app(AturBatasBelanja::class), $input);
                    }),
                Action::make('loket')->label('Top-up di loket')->icon(Heroicon::OutlinedPlus)
                    ->visible(fn (): bool => Aksi::bisa('koperasi.topup_verifikasi'))
                    ->schema([
                        Pilihan::santri()->required(),
                        PilihanKeuangan::rupiah('jumlah')->required()->minValue(10000),
                        Select::make('metode')->label('Metode')->options(['tunai' => 'Tunai', 'transfer' => 'Transfer'])->default('tunai')->required(),
                        DatePicker::make('tanggal_transfer')->label('Tanggal transfer')->maxDate(now())->native(false)->displayFormat('d/m/Y'),
                    ])
                    ->action(fn (array $data) => Aksi::modal(app(AjukanTopup::class), [...Aksi::polos($data), 'jumlah' => (int) $data['jumlah']])),
            ])
            ->recordActions([
                Action::make('verifikasi')->label('Verifikasi')->icon(Heroicon::OutlinedCheck)->color('success')
                    ->visible(fn (TopupRequest $r): bool => Aksi::bisa('koperasi.topup_verifikasi') && $r->status === StatusDokumen::Menunggu)
                    ->modalDescription('Pastikan dana sudah diterima di rekening/kas. Saldo bertambah dan jurnal diposting.')
                    ->schema([Select::make('akun_kas_id')->label('Dana diterima di')->options(fn (): array => PilihanKeuangan::kasBank())])
                    ->action(fn (TopupRequest $r, array $data) => Aksi::modal(app(VerifikasiTopup::class), [...Aksi::polos($data), 'id' => $r->id, 'setujui' => true])),
                Action::make('tolak')->label('Tolak')->icon(Heroicon::OutlinedXMark)->color('danger')
                    ->visible(fn (TopupRequest $r): bool => Aksi::bisa('koperasi.topup_verifikasi') && $r->status === StatusDokumen::Menunggu)
                    ->schema([Textarea::make('alasan')->label('Alasan penolakan')->required()->maxLength(255)])
                    ->action(fn (TopupRequest $r, array $data) => Aksi::modal(app(VerifikasiTopup::class), ['id' => $r->id, 'setujui' => false, 'alasan' => $data['alasan']])),
                AksiKeuangan::ajukanVoid('topup_request', fn (TopupRequest $r): bool => $r->status === StatusDokumen::Diverifikasi, 'Batalkan'),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageTopupRequest::route('/')];
    }
}
