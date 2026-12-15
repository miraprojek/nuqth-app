<?php

namespace App\Filament\Resources\Pengumuman;

use App\Actions\Komunikasi\Pengumuman\BatalkanPengumuman;
use App\Actions\Komunikasi\Pengumuman\SimpanPengumuman;
use App\Actions\Komunikasi\Pengumuman\TerbitkanPengumuman;
use App\Enums\KanalNotifikasi;
use App\Enums\StatusLayanan;
use App\Filament\Resources\Pengumuman\Pages\ManagePengumuman;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Models\Pengumuman;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Pengumuman bertarget (SPEC §6.12, D-100): peran × unit × kelas × wali, kanal in-app/WA/push/email, jadwal tayang.
 * Draf → terbit (langsung atau terjadwal) → tayang → selesai.
 */
class PengumumanResource extends Resource
{
    protected static ?string $model = Pengumuman::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMegaphone;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sdm;

    protected static ?string $navigationLabel = 'Pengumuman';

    protected static ?string $modelLabel = 'pengumuman';

    protected static ?string $pluralModelLabel = 'Pengumuman';

    protected static ?string $slug = 'layanan/pengumuman';

    protected static ?int $navigationSort = 70;

    /** @return array<int, Component> */
    private static function isian(): array
    {
        return [
            Section::make('Isi')->schema([
                TextInput::make('judul')->label('Judul')->required()->maxLength(150),
                Textarea::make('isi')->label('Isi pengumuman')->required()->rows(5)->maxLength(5000),
            ]),
            Section::make('Sasaran')->description('Gabungan peran dan/atau '.istilah('wali').'; unit & kelas mempersempit sasaran.')->columns(2)->schema([
                CheckboxList::make('target.peran')->label('Peran')->options(fn (): array => Pilihan::peran())->columns(2)->columnSpanFull(),
                Toggle::make('target.wali')->label('Kirim ke '.istilah('wali').' '.istilah('santri'))->columnSpanFull(),
                Select::make('target.unit_ids')->label('Unit')->multiple()->options(fn (): array => Pilihan::unit())->placeholder('Semua unit'),
                Select::make('target.kelas_ids')->label('Kelas ('.istilah('wali').')')->multiple()->searchable()->options(fn (): array => Pilihan::kelas())->placeholder('Semua kelas'),
            ]),
            Section::make('Pengiriman')->columns(2)->schema([
                CheckboxList::make('kanal')->label('Kanal')->options(KanalNotifikasi::class)->default(['inapp'])->columns(4)->required()->columnSpanFull()
                    ->helperText('In-app selalu ikut. WhatsApp mengikuti jam tenang & Mode Uji.'),
                DateTimePicker::make('tayang_mulai')->label('Terbit pada')->seconds(false)->native(false)->helperText('Kosong = saat diterbitkan.'),
                DateTimePicker::make('tayang_selesai')->label('Tayang sampai')->seconds(false)->native(false),
                Toggle::make('tampil_layar')->label('Tampilkan di Layar Bel/Kiosk'),
                Select::make('unit_id')->label('Milik unit')->options(fn (): array => Pilihan::unit())->placeholder('Yayasan'),
            ]),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function input(array $data): array
    {
        $polos = fn (mixed $v): mixed => $v instanceof BackedEnum ? $v->value : $v;
        $t = (array) ($data['target'] ?? []);

        return [...Aksi::polos($data),
            'target' => ['peran' => array_values((array) ($t['peran'] ?? [])), 'wali' => (bool) ($t['wali'] ?? false),
                'unit_ids' => array_map('intval', (array) ($t['unit_ids'] ?? [])), 'kelas_ids' => array_map('intval', (array) ($t['kelas_ids'] ?? []))],
            'kanal' => array_values(array_map(fn (mixed $k): string => (string) $polos($k), (array) ($data['kanal'] ?? ['inapp']))),
            'tampil_layar' => (bool) ($data['tampil_layar'] ?? false),
        ];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->emptyStateIcon(Heroicon::OutlinedMegaphone)
            ->emptyStateHeading('Belum ada pengumuman')
            ->columns([
                TextColumn::make('judul')->label('Judul')->searchable()->wrap()->description(fn (Pengumuman $r): string => str($r->isi)->limit(80)->toString()),
                TextColumn::make('kanal')->label('Kanal')->badge()->color('gray')->formatStateUsing(fn (string $state): string => KanalNotifikasi::tryFrom($state)?->getLabel() ?? $state),
                TextColumn::make('tayang_mulai')->label('Tayang')->dateTime('d/m/Y H:i')->placeholder('Saat terbit'),
                TextColumn::make('jumlah_penerima')->label('Penerima')->extraAttributes(['class' => 'nq-angka'])->alignEnd(),
                TextColumn::make('status')->label('Status')->badge(),
            ])
            ->filters([SelectFilter::make('status')->label('Status')->options(StatusLayanan::class)])
            ->headerActions([
                Action::make('buat')->label('Buat pengumuman')->icon(Heroicon::OutlinedPlus)
                    ->visible(fn (): bool => Aksi::bisa('pengumuman.create'))
                    ->schema(self::isian())
                    ->action(fn (array $data) => Aksi::modal(app(SimpanPengumuman::class), self::input($data), 'Draf pengumuman disimpan')),
            ])
            ->recordActions([
                Action::make('terbitkan')->label('Terbitkan')->icon(Heroicon::OutlinedPaperAirplane)
                    ->visible(fn (Pengumuman $r): bool => $r->status === StatusLayanan::Draf && Aksi::bisa('pengumuman.publish'))
                    ->requiresConfirmation()
                    ->modalDescription(fn (Pengumuman $r): string => $r->tayang_mulai?->isFuture() ? 'Pengumuman dijadwalkan tayang '.$r->tayang_mulai->translatedFormat('j F Y H:i').'.' : 'Pengumuman dikirim sekarang ke semua sasaran.')
                    ->action(fn (Pengumuman $r) => Aksi::jalankanAtauBeritahu(app(TerbitkanPengumuman::class), ['pengumuman_id' => $r->id])),
                Action::make('ubah')->label('Ubah')->icon(Heroicon::OutlinedPencilSquare)->color('gray')
                    ->visible(fn (Pengumuman $r): bool => $r->status === StatusLayanan::Draf && Aksi::bisa('pengumuman.create'))
                    ->fillForm(fn (Pengumuman $r): array => [...$r->only(['judul', 'isi', 'target', 'kanal', 'tayang_mulai', 'tayang_selesai', 'tampil_layar', 'unit_id'])])
                    ->schema(self::isian())
                    ->action(fn (array $data, Pengumuman $r) => Aksi::modal(app(SimpanPengumuman::class), [...self::input($data), 'pengumuman_id' => $r->id])),
                Action::make('batalkan')->label(fn (Pengumuman $r): string => $r->status === StatusLayanan::Tayang ? 'Akhiri' : 'Batalkan')
                    ->icon(Heroicon::OutlinedXCircle)->color('danger')
                    ->visible(fn (Pengumuman $r): bool => in_array($r->status, [StatusLayanan::Draf, StatusLayanan::Terjadwal, StatusLayanan::Tayang], true) && Aksi::bisa('pengumuman.publish'))
                    ->requiresConfirmation()
                    ->action(fn (Pengumuman $r) => Aksi::jalankanAtauBeritahu(app(BatalkanPengumuman::class), ['pengumuman_id' => $r->id])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManagePengumuman::route('/')];
    }
}
