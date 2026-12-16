<?php

namespace App\Filament\Resources\Tiket;

use App\Actions\Komunikasi\Bantuan\AjukanTiket;
use App\Actions\Komunikasi\Bantuan\BalasTiket;
use App\Actions\Komunikasi\Bantuan\NilaiJawabanAi;
use App\Actions\Komunikasi\Bantuan\TanganiTiket;
use App\Enums\StatusLayanan;
use App\Filament\Resources\Tiket\Pages\ManageTiket;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\PenandaMenu;
use App\Filament\Support\Pilihan;
use App\Models\Tiket;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Pusat Bantuan (SPEC §6.12, D-099): tiket bernomor, jawaban AI awal dari Basis Pengetahuan (difilter PII,
 * ditandai yakin/tidak yakin), balasan petugas (publik/internal), penugasan & penutupan. Pelapor hanya melihat tiketnya.
 */
class TiketResource extends Resource
{
    use PenandaMenu;

    protected static function kunciPenanda(): array
    {
        return ['tiket'];
    }

    protected static ?string $model = Tiket::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedLifebuoy;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sdm;

    protected static ?string $navigationLabel = 'Pusat Bantuan';

    protected static ?string $modelLabel = 'tiket';

    protected static ?string $pluralModelLabel = 'Pusat Bantuan';

    protected static ?string $slug = 'layanan/bantuan';

    protected static ?int $navigationSort = 71;

    public static function canViewAny(): bool
    {
        return Aksi::bisa('tiket.view') || Aksi::bisa('tiket.ajukan');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['pelapor', 'petugas', 'balasan.user'])
                ->when(! Aksi::bisa('tiket.tangani'), fn (Builder $w) => $w->where('pelapor_id', auth()->id())))
            ->emptyStateIcon(Heroicon::OutlinedLifebuoy)
            ->emptyStateHeading('Belum ada tiket')
            ->emptyStateDescription('Ajukan pertanyaan — jawaban awal dari Basis Pengetahuan muncul seketika.')
            ->columns([
                TextColumn::make('nomor')->label('Nomor')->fontFamily('mono')->searchable(),
                TextColumn::make('judul')->label('Judul')->searchable()->wrap()
                    ->description(fn (Tiket $r): string => AjukanTiket::KATEGORI[$r->kategori] ?? $r->kategori),
                TextColumn::make('pelapor.name')->label('Pelapor')->visible(fn (): bool => Aksi::bisa('tiket.tangani')),
                IconColumn::make('ai_yakin')->label('AI')->tooltip(fn (Tiket $r): string => $r->ai_jawaban === null ? 'Tanpa jawaban AI' : ($r->ai_yakin ? 'AI yakin' : 'AI tidak yakin — perlu petugas'))
                    ->icon(fn (?bool $state): Heroicon => $state ? Heroicon::OutlinedSparkles : Heroicon::OutlinedQuestionMarkCircle)
                    ->color(fn (?bool $state): string => $state ? 'warning' : 'gray'),
                TextColumn::make('prioritas')->label('Prioritas')->badge()->color(fn (string $state): string => match ($state) {
                    'tinggi' => 'danger', 'sedang' => 'warning', default => 'gray'
                }),
                TextColumn::make('petugas.name')->label('Petugas')->placeholder('—'),
                TextColumn::make('status')->label('Status')->badge(),
                TextColumn::make('created_at')->label('Diajukan')->since()->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')->options(StatusLayanan::class),
                SelectFilter::make('kategori')->label('Kategori')->options(AjukanTiket::KATEGORI),
                TernaryFilter::make('ai_yakin')->label('AI yakin'),
            ])
            ->headerActions([
                Action::make('ajukan')->label('Ajukan pertanyaan')->icon(Heroicon::OutlinedPlus)
                    ->visible(fn (): bool => Aksi::bisa('tiket.ajukan'))
                    ->modalDescription('Jangan menulis NIK, kata sandi, atau OTP. Data pribadi disamarkan sebelum dikirim ke AI.')
                    ->schema([
                        Select::make('kategori')->label('Kategori')->options(AjukanTiket::KATEGORI)->required(),
                        TextInput::make('judul')->label('Judul')->required()->maxLength(191),
                        Textarea::make('isi')->label('Pertanyaan')->required()->rows(5)->maxLength(5000),
                    ])
                    ->action(fn (array $data) => Aksi::modal(app(AjukanTiket::class), Aksi::polos($data))),
            ])
            ->recordActions([
                Action::make('lihat')->label('Buka')->icon(Heroicon::OutlinedChatBubbleLeftRight)
                    ->modalHeading(fn (Tiket $r): string => "{$r->nomor} · {$r->judul}")
                    ->modalContent(fn (Tiket $r) => view('filament.layanan.tiket-percakapan', ['t' => $r, 'petugas' => Aksi::bisa('tiket.tangani')]))
                    ->schema(fn (Tiket $r): array => in_array($r->status, [StatusLayanan::Ditutup], true) ? [] : [
                        Textarea::make('isi')->label('Balasan')->rows(3)->maxLength(5000),
                        Toggle::make('internal')->label('Catatan internal (tidak terlihat pelapor)')->visible(fn (): bool => Aksi::bisa('tiket.tangani')),
                    ])
                    ->modalSubmitActionLabel('Kirim balasan')
                    ->action(function (array $data, Tiket $r): void {
                        if (filled($data['isi'] ?? null)) {
                            Aksi::modal(app(BalasTiket::class), ['tiket_id' => $r->id, 'isi' => $data['isi'], 'internal' => (bool) ($data['internal'] ?? false)]);
                        }
                    }),
                ActionGroup::make([
                    Action::make('membantu')->label('Jawaban AI membantu')->icon(Heroicon::OutlinedHandThumbUp)
                        ->visible(fn (Tiket $r): bool => $r->pelapor_id === auth()->id() && $r->ai_jawaban !== null && $r->ai_membantu === null)
                        ->action(fn (Tiket $r) => Aksi::jalankanAtauBeritahu(app(NilaiJawabanAi::class), ['tiket_id' => $r->id, 'membantu' => true])),
                    Action::make('tidakMembantu')->label('Jawaban AI tidak membantu')->icon(Heroicon::OutlinedHandThumbDown)
                        ->visible(fn (Tiket $r): bool => $r->pelapor_id === auth()->id() && $r->ai_jawaban !== null && $r->ai_membantu === null)
                        ->action(fn (Tiket $r) => Aksi::jalankanAtauBeritahu(app(NilaiJawabanAi::class), ['tiket_id' => $r->id, 'membantu' => false])),
                    Action::make('tugaskan')->label('Tugaskan')->icon(Heroicon::OutlinedUserPlus)
                        ->visible(fn (Tiket $r): bool => Aksi::bisa('tiket.tangani') && ! in_array($r->status, [StatusLayanan::Selesai, StatusLayanan::Ditutup], true))
                        ->schema([Pilihan::pengguna('petugas_id', 'Petugas')->required()])
                        ->action(fn (array $data, Tiket $r) => Aksi::modal(app(TanganiTiket::class), ['tiket_id' => $r->id, 'aksi' => 'tugaskan', 'petugas_id' => (int) $data['petugas_id']])),
                    Action::make('selesai')->label('Tandai selesai')->icon(Heroicon::OutlinedCheckCircle)
                        ->visible(fn (Tiket $r): bool => ! in_array($r->status, [StatusLayanan::Selesai, StatusLayanan::Ditutup], true) && ($r->pelapor_id === auth()->id() || Aksi::bisa('tiket.tangani')))
                        ->requiresConfirmation()
                        ->action(fn (Tiket $r) => Aksi::jalankanAtauBeritahu(app(TanganiTiket::class), ['tiket_id' => $r->id, 'aksi' => 'selesai'])),
                    Action::make('tutup')->label('Tutup')->icon(Heroicon::OutlinedLockClosed)->color('gray')
                        ->visible(fn (Tiket $r): bool => $r->status !== StatusLayanan::Ditutup && ($r->pelapor_id === auth()->id() || Aksi::bisa('tiket.tangani')))
                        ->requiresConfirmation()
                        ->action(fn (Tiket $r) => Aksi::jalankanAtauBeritahu(app(TanganiTiket::class), ['tiket_id' => $r->id, 'aksi' => 'tutup'])),
                    Action::make('buka')->label('Buka kembali')->icon(Heroicon::OutlinedLockOpen)->color('gray')
                        ->visible(fn (Tiket $r): bool => Aksi::bisa('tiket.tangani') && in_array($r->status, [StatusLayanan::Selesai, StatusLayanan::Ditutup], true))
                        ->action(fn (Tiket $r) => Aksi::jalankanAtauBeritahu(app(TanganiTiket::class), ['tiket_id' => $r->id, 'aksi' => 'buka'])),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageTiket::route('/')];
    }
}
