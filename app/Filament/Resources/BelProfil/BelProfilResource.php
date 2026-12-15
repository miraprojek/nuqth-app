<?php

namespace App\Filament\Resources\BelProfil;

use App\Actions\Sarpras\Bel\AktifkanProfilBel;
use App\Actions\Sarpras\Bel\BunyikanBel;
use App\Actions\Sarpras\Bel\SimpanJadwalBel;
use App\Actions\Sarpras\Bel\SimpanProfilBel;
use App\Enums\JenisProfilBel;
use App\Filament\Resources\BelProfil\Pages\ManageBelProfil;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Models\BelJadwal;
use App\Models\BelProfil;
use App\Models\BelSuara;
use App\Support\FeatureFlags;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Bel digital (SPEC §6.14): profil reguler/Ramadhan/ujian (satu aktif per unit), jadwal per hari, suara audio
 * atau TTS, bunyikan manual. Dibunyikan oleh Layar Bel (polling 15 detik).
 */
class BelProfilResource extends Resource
{
    public const HARI = [1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Ahad'];

    protected static ?string $model = BelProfil::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBellAlert;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sdm;

    protected static ?string $navigationLabel = 'Bel Digital';

    protected static ?string $modelLabel = 'profil bel';

    protected static ?string $pluralModelLabel = 'Bel Digital';

    protected static ?string $slug = 'sarpras/bel';

    protected static ?int $navigationSort = 86;

    public static function canAccess(): bool
    {
        return app(FeatureFlags::class)->enabled('bel_digital') && parent::canAccess();
    }

    /** @return array<int, Component> */
    private static function isian(): array
    {
        return [Grid::make(2)->schema([
            TextInput::make('nama')->label('Nama profil')->required()->maxLength(100),
            Select::make('jenis')->label('Jenis')->options(JenisProfilBel::class)->required()->default(JenisProfilBel::Reguler->value),
            DatePicker::make('berlaku_mulai')->label('Berlaku mulai')->native(false)->displayFormat('d/m/Y'),
            DatePicker::make('berlaku_selesai')->label('Berlaku sampai')->native(false)->displayFormat('d/m/Y'),
            Select::make('unit_id')->label('Unit')->options(fn (): array => Pilihan::unit())->placeholder('Semua unit'),
        ])];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function input(array $data): array
    {
        $d = Aksi::polos($data);
        foreach (['berlaku_mulai', 'berlaku_selesai'] as $k) {
            if (isset($d[$k])) {
                $d[$k] = substr((string) $d[$k], 0, 10);
            }
        }

        return $d;
    }

    /** @return array<int|string, string> */
    private static function suara(): array
    {
        return BelSuara::query()->orderBy('nama')->pluck('nama', 'id')->all();
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('nama')
            ->modifyQueryUsing(fn (Builder $query) => $query->with('unit')->withCount('jadwal'))
            ->emptyStateIcon(Heroicon::OutlinedBellAlert)
            ->emptyStateHeading('Belum ada profil bel')
            ->emptyStateDescription('Buat profil Reguler lalu isi jadwalnya; pasang perangkat "Layar Bel" agar bel berbunyi.')
            ->columns([
                TextColumn::make('nama')->label('Profil')->searchable(),
                TextColumn::make('jenis')->label('Jenis')->badge(),
                TextColumn::make('unit.nama')->label('Unit')->placeholder('Semua unit'),
                TextColumn::make('berlaku')->label('Berlaku')->placeholder('Selalu')
                    ->state(fn (BelProfil $r): ?string => $r->berlaku_mulai || $r->berlaku_selesai ? ($r->berlaku_mulai?->format('d/m/Y') ?? '…').' – '.($r->berlaku_selesai?->format('d/m/Y') ?? '…') : null),
                TextColumn::make('jadwal_count')->label('Jadwal')->extraAttributes(['class' => 'nq-angka'])->alignEnd(),
                IconColumn::make('aktif')->label('Aktif')->boolean(),
            ])
            ->headerActions([
                Action::make('bunyikan')->label('Bunyikan sekarang')->icon(Heroicon::OutlinedSpeakerWave)->color('warning')
                    ->visible(fn (): bool => Aksi::bisa('bel.bunyikan'))
                    ->modalDescription('Bel berbunyi di Layar Bel dalam ±15 detik.')
                    ->schema([
                        TextInput::make('label')->label('Keterangan')->required()->maxLength(100)->default('Bel manual'),
                        Select::make('bel_suara_id')->label('Suara')->options(fn (): array => self::suara()),
                        Textarea::make('teks_tts')->label('atau Pengumuman suara (TTS)')->rows(2)->maxLength(500),
                        Select::make('unit_id')->label('Unit')->options(fn (): array => Pilihan::unit())->placeholder('Semua unit'),
                    ])
                    ->action(fn (array $data) => Aksi::modal(app(BunyikanBel::class), Aksi::polos($data), 'Bel dikirim ke Layar Bel')),
                Action::make('tambah')->label('Profil baru')->icon(Heroicon::OutlinedPlus)->visible(fn (): bool => Aksi::bisa('bel.kelola'))
                    ->schema(self::isian())
                    ->action(fn (array $data) => Aksi::modal(app(SimpanProfilBel::class), self::input($data))),
            ])
            ->recordActions([
                Action::make('lihat')->label('Jadwal')->icon(Heroicon::OutlinedClock)->color('gray')
                    ->modalHeading(fn (BelProfil $r): string => 'Jadwal bel · '.$r->nama)
                    ->modalContent(fn (BelProfil $r) => view('filament.layanan.bel-jadwal', ['p' => $r->load('jadwal.suara'), 'hari' => self::HARI]))
                    ->modalSubmitAction(false)->modalCancelActionLabel('Tutup')->modalWidth('3xl'),
                Action::make('atur')->label('Atur jadwal')->icon(Heroicon::OutlinedPencilSquare)->visible(fn (): bool => Aksi::bisa('bel.kelola'))
                    ->modalDescription('Pilih hari, lalu isi baris bel. "Ganti" menghapus jadwal lama pada hari terpilih.')
                    ->fillForm(fn (BelProfil $r): array => ['hari' => [1, 2, 3, 4, 6, 7], 'ganti' => true,
                        'baris' => $r->jadwal()->where('hari', 1)->orderBy('jam')->get()
                            ->map(fn (BelJadwal $j): array => ['jam' => substr($j->jam, 0, 5), 'label' => $j->label, 'bel_suara_id' => $j->bel_suara_id, 'teks_tts' => $j->teks_tts, 'aktif' => $j->aktif])->all()])
                    ->schema([
                        CheckboxList::make('hari')->label('Hari')->options(self::HARI)->columns(7)->required(),
                        Toggle::make('ganti')->label('Ganti jadwal lama pada hari terpilih'),
                        Repeater::make('baris')->label('Bel')->required()->minItems(1)->maxItems(60)->columns(4)->reorderable(false)
                            ->schema([
                                TimePicker::make('jam')->label('Jam')->seconds(false)->required(),
                                TextInput::make('label')->label('Keterangan')->required()->maxLength(100),
                                Select::make('bel_suara_id')->label('Suara')->options(fn (): array => self::suara()),
                                Toggle::make('aktif')->label('Aktif')->default(true)->inline(false),
                                TextInput::make('teks_tts')->label('Teks TTS (opsional)')->maxLength(500)->columnSpanFull(),
                            ]),
                    ])->modalWidth('5xl')
                    ->action(fn (array $data, BelProfil $r) => Aksi::modal(app(SimpanJadwalBel::class), [
                        'bel_profil_id' => $r->id, 'hari' => array_map('intval', (array) $data['hari']), 'ganti' => (bool) ($data['ganti'] ?? false),
                        'baris' => array_values(array_map(fn (array $b): array => [...Aksi::polos($b), 'jam' => substr((string) $b['jam'], 0, 5), 'aktif' => (bool) ($b['aktif'] ?? true)], (array) $data['baris'])),
                    ], 'Jadwal bel disimpan')),
                Action::make('aktifkan')->label('Aktifkan')->icon(Heroicon::OutlinedPower)
                    ->visible(fn (BelProfil $r): bool => ! $r->aktif && Aksi::bisa('bel.kelola'))
                    ->requiresConfirmation()->modalDescription('Profil lain pada unit yang sama dinonaktifkan.')
                    ->action(fn (BelProfil $r) => Aksi::jalankanAtauBeritahu(app(AktifkanProfilBel::class), ['bel_profil_id' => $r->id])),
                Action::make('ubah')->label('Ubah')->icon(Heroicon::OutlinedCog6Tooth)->color('gray')->visible(fn (): bool => Aksi::bisa('bel.kelola'))
                    ->fillForm(fn (BelProfil $r): array => ['nama' => $r->nama, 'jenis' => $r->jenis, 'unit_id' => $r->unit_id,
                        'berlaku_mulai' => $r->berlaku_mulai?->toDateString(), 'berlaku_selesai' => $r->berlaku_selesai?->toDateString()])
                    ->schema(self::isian())
                    ->action(fn (array $data, BelProfil $r) => Aksi::modal(app(SimpanProfilBel::class), [...self::input($data), 'bel_profil_id' => $r->id])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageBelProfil::route('/')];
    }
}
