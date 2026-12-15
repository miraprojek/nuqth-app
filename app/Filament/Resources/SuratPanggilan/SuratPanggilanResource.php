<?php

namespace App\Filament\Resources\SuratPanggilan;

use App\Actions\Bk\BatalkanSuratPanggilan;
use App\Actions\Bk\BuatDrafSuratPanggilan;
use App\Actions\Bk\CatatHasilPanggilan;
use App\Actions\Bk\KirimSuratPanggilan;
use App\Actions\Bk\TerbitkanSuratPanggilan;
use App\Enums\StatusSuratPanggilan;
use App\Filament\Resources\SuratPanggilan\Pages\ManageSuratPanggilan;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Models\SuratPanggilan;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Surat Panggilan Wali (SPEC §6.7 BK): otomatis saat ambang poin terlewati, atau manual (draf → terbit).
 * Terbit = bernomor + PDF tersimpan; lalu dikirim dan dicatat hasil pertemuannya.
 */
class SuratPanggilanResource extends Resource
{
    protected static ?string $model = SuratPanggilan::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedEnvelope;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Pembinaan;

    protected static ?string $navigationParentItem = 'BK & Disiplin';

    protected static ?string $navigationLabel = 'Surat Panggilan';

    protected static ?string $modelLabel = 'surat panggilan';

    protected static ?string $pluralModelLabel = 'Surat Panggilan Wali';

    protected static ?string $slug = 'surat-panggilan';

    protected static ?int $navigationSort = 72;

    public static function getNavigationBadge(): ?string
    {
        $n = SuratPanggilan::query()->where('status', StatusSuratPanggilan::Terbit->value)->count();

        return $n > 0 ? (string) $n : null;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->emptyStateIcon(Heroicon::OutlinedEnvelope)
            ->emptyStateHeading('Belum ada surat panggilan')
            ->emptyStateDescription('Surat terbit otomatis saat poin '.mb_strtolower(istilah('santri')).' melewati ambang, atau buat draf secara manual.')
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with('santri.kelas'))
            ->columns([
                TextColumn::make('nomor')->label('Nomor')->fontFamily('mono')->placeholder('Draf')->searchable(),
                TextColumn::make('santri.nama')->label(istilah('santri'))->searchable()->description(fn (SuratPanggilan $r): string => $r->santri->kelas->nama ?? ''),
                TextColumn::make('perihal')->label('Perihal')->wrap()->limit(60),
                TextColumn::make('poin')->label('Poin')->alignEnd()->placeholder('—'),
                TextColumn::make('jadwal_panggil')->label('Jadwal')->dateTime('d/m/Y H:i')->sortable(),
                TextColumn::make('status')->label('Status')->badge(),
                IconColumn::make('otomatis')->label('Otomatis')->boolean()->trueIcon(Heroicon::OutlinedBolt)->falseIcon(Heroicon::OutlinedPencil)->tooltip(fn (SuratPanggilan $r): string => $r->otomatis ? 'Diterbitkan otomatis oleh ambang poin' : 'Dibuat manual'),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')->options(StatusSuratPanggilan::class),
                SelectFilter::make('otomatis')->label('Sumber')->options([1 => 'Otomatis', 0 => 'Manual']),
            ])
            ->headerActions([
                Action::make('draf')->label('Buat draf surat')->icon(Heroicon::OutlinedPlus)
                    ->visible(fn (): bool => Aksi::bisa('bk.surat'))
                    ->schema([
                        Pilihan::santri()->required(),
                        TextInput::make('perihal')->label('Perihal')->default('Panggilan '.istilah('wali'))->required()->maxLength(200),
                        Textarea::make('alasan')->label('Alasan pemanggilan')->rows(3)->required()->minLength(5)->maxLength(2000),
                        DateTimePicker::make('jadwal_panggil')->label('Jadwal pertemuan')->seconds(false)->minDate(now())->helperText('Kosongkan untuk jadwal bawaan (hari kerja berikutnya).'),
                        TextInput::make('tempat')->label('Tempat')->maxLength(150),
                    ])
                    ->action(fn (array $data) => Aksi::modal(app(BuatDrafSuratPanggilan::class), Aksi::polos($data))),
            ])
            ->recordActions([
                Action::make('pdf')->label('PDF')->icon(Heroicon::OutlinedDocumentArrowDown)->color('gray')
                    ->url(fn (SuratPanggilan $r): string => route('filament.admin.pembinaan.surat-panggilan', $r->id), shouldOpenInNewTab: true),
                Action::make('terbitkan')->label('Terbitkan')->icon(Heroicon::OutlinedDocumentCheck)
                    ->visible(fn (SuratPanggilan $r): bool => $r->status === StatusSuratPanggilan::Draf && Aksi::bisa('bk.surat'))
                    ->requiresConfirmation()->modalDescription('Surat diberi nomor dan PDF-nya disimpan. Tidak dapat diubah setelah terbit.')
                    ->action(fn (SuratPanggilan $r) => Aksi::modal(app(TerbitkanSuratPanggilan::class), ['id' => $r->id])),
                Action::make('kirim')->label('Tandai terkirim')->icon(Heroicon::OutlinedPaperAirplane)
                    ->visible(fn (SuratPanggilan $r): bool => $r->status === StatusSuratPanggilan::Terbit && Aksi::bisa('bk.kirim'))
                    ->schema([Radio::make('saluran')->label('Cara pengiriman')->options(['diserahkan' => 'Diserahkan langsung', 'whatsapp' => 'WhatsApp', 'pos' => 'Pos', 'email' => 'Email'])->default('diserahkan')->required()])
                    ->action(fn (SuratPanggilan $r, array $data) => Aksi::modal(app(KirimSuratPanggilan::class), ['id' => $r->id, 'saluran' => $data['saluran']])),
                ActionGroup::make([
                    Action::make('hasil')->label('Catat hasil pertemuan')->icon(Heroicon::OutlinedChatBubbleLeftRight)
                        ->visible(fn (SuratPanggilan $r): bool => in_array($r->status, [StatusSuratPanggilan::Terbit, StatusSuratPanggilan::Terkirim], true) && Aksi::bisa('bk.surat'))
                        ->schema([
                            Radio::make('kehadiran_wali')->label('Kehadiran '.mb_strtolower(istilah('wali')))->options(['hadir' => 'Hadir', 'diwakilkan' => 'Diwakilkan', 'tidak_hadir' => 'Tidak hadir'])->inline()->required(),
                            Textarea::make('hasil_pertemuan')->label('Hasil pertemuan / kesepakatan')->rows(4)->required()->minLength(5)->maxLength(3000),
                        ])
                        ->action(fn (SuratPanggilan $r, array $data) => Aksi::modal(app(CatatHasilPanggilan::class), ['id' => $r->id, ...$data])),
                    Action::make('batal')->label('Batalkan surat')->icon(Heroicon::OutlinedNoSymbol)->color('danger')
                        ->visible(fn (SuratPanggilan $r): bool => $r->status->berjalan() && Aksi::bisa('bk.surat'))
                        ->schema([TextInput::make('alasan')->label('Alasan pembatalan')->required()->minLength(5)->maxLength(255)])
                        ->action(fn (SuratPanggilan $r, array $data) => Aksi::modal(app(BatalkanSuratPanggilan::class), ['id' => $r->id, 'alasan' => $data['alasan']])),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageSuratPanggilan::route('/')];
    }
}
