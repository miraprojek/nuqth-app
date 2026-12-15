<?php

namespace App\Filament\Resources\Persetujuan;

use App\Accounting\Rupiah;
use App\Actions\Keuangan\PutuskanPersetujuan;
use App\Enums\JenisPersetujuan;
use App\Enums\StatusPersetujuan;
use App\Filament\Resources\Persetujuan\Pages\ManagePersetujuan;
use App\Filament\Support\Aksi;
use App\Filament\Support\AksiKeuangan;
use App\Filament\Support\GrupNavigasi;
use App\Models\Persetujuan;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Antrean persetujuan keuangan (SPEC §9 butir 3–4): transaksi besar (≥ ambang), pembatalan (void), tutup buku.
 * Pemisahan tugas: pengaju tidak dapat memutus pengajuannya sendiri.
 */
class PersetujuanResource extends Resource
{
    protected static ?string $model = Persetujuan::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCheckBadge;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Keuangan;

    protected static ?string $navigationLabel = 'Persetujuan';

    protected static ?string $modelLabel = 'persetujuan';

    protected static ?string $pluralModelLabel = 'Antrean Persetujuan Keuangan';

    protected static ?string $slug = 'keuangan/persetujuan';

    protected static ?int $navigationSort = 70;

    public static function getNavigationBadge(): ?string
    {
        $n = Persetujuan::query()->where('status', StatusPersetujuan::Menunggu->value)->count();

        return $n > 0 ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['pengaju', 'pemutus']))
            ->emptyStateIcon(Heroicon::OutlinedCheckBadge)
            ->emptyStateHeading('Tidak ada pengajuan')
            ->emptyStateDescription('Transaksi besar, pembatalan, dan tutup buku yang diajukan muncul di sini.')
            ->columns([
                TextColumn::make('created_at')->label('Diajukan')->since()->sortable()
                    ->description(fn (Persetujuan $r): string => $r->diajukan_oleh !== null ? $r->pengaju->name : 'Sistem'),
                TextColumn::make('jenis')->label('Jenis')->badge()->color('gray'),
                TextColumn::make('ringkasan')->label('Ringkasan')->wrap()
                    ->description(fn (Persetujuan $r): ?string => $r->alasan ? 'Alasan: '.$r->alasan : null),
                AksiKeuangan::kolomRupiah('nominal', 'Nominal'),
                TextColumn::make('status')->label('Status')->badge()
                    ->description(fn (Persetujuan $r): ?string => $r->pemutus ? $r->pemutus->name.' · '.$r->diputuskan_pada?->format('d/m/Y H:i') : null),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')->options(StatusPersetujuan::class)->default(StatusPersetujuan::Menunggu->value),
                SelectFilter::make('jenis')->label('Jenis')->options(JenisPersetujuan::class),
            ])
            ->recordActions([
                Action::make('setujui')->label('Setujui')->icon(Heroicon::OutlinedCheck)->color('success')
                    ->visible(fn (Persetujuan $r): bool => self::bolehPutus($r))
                    ->modalHeading(fn (Persetujuan $r): string => 'Setujui: '.$r->jenis->getLabel())
                    ->modalContent(fn (Persetujuan $r): View => self::dampak($r))
                    ->schema([Textarea::make('catatan')->label('Catatan (opsional)')->rows(2)->maxLength(500)])
                    ->modalSubmitActionLabel('Setujui & jalankan')
                    ->action(fn (Persetujuan $r, array $data) => Aksi::modal(app(PutuskanPersetujuan::class), ['id' => $r->id, 'keputusan' => 'setujui', ...Aksi::polos($data)])),
                Action::make('tolak')->label('Tolak')->icon(Heroicon::OutlinedXMark)->color('danger')
                    ->visible(fn (Persetujuan $r): bool => self::bolehPutus($r))
                    ->modalContent(fn (Persetujuan $r): View => self::dampak($r))
                    ->schema([Textarea::make('catatan')->label('Alasan penolakan')->rows(2)->required()->maxLength(500)])
                    ->action(fn (Persetujuan $r, array $data) => Aksi::modal(app(PutuskanPersetujuan::class), ['id' => $r->id, 'keputusan' => 'tolak', 'catatan' => $data['catatan']])),
                Action::make('milikSendiri')->label('Menunggu pejabat lain')->icon(Heroicon::OutlinedUserGroup)->color('gray')->disabled()
                    ->visible(fn (Persetujuan $r): bool => $r->status === StatusPersetujuan::Menunggu && $r->diajukan_oleh === auth()->id())
                    ->tooltip('Pemisahan tugas: pengajuan Anda sendiri harus diputus pengguna lain.'),
            ]);
    }

    public static function bolehPutus(Persetujuan $r): bool
    {
        return $r->status === StatusPersetujuan::Menunggu
            && $r->diajukan_oleh !== auth()->id()
            && Aksi::bisa(PutuskanPersetujuan::izinUntuk($r->jenis));
    }

    public static function dampak(Persetujuan $r): View
    {
        return view('filament.keuangan.dampak', [
            'ringkasan' => [
                ['Pengajuan', $r->ringkasan],
                ['Nominal', Rupiah::format($r->nominal), true],
                ['Diajukan oleh', ($r->diajukan_oleh !== null ? $r->pengaju->name : 'Sistem').' · '.$r->created_at->format('d/m/Y H:i')],
            ],
            'dampak' => array_values(array_map('strval', (array) $r->dampak)),
            'catatan' => $r->alasan ? 'Alasan pengaju: '.$r->alasan : null,
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManagePersetujuan::route('/')];
    }
}
