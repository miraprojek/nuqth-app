<?php

namespace App\Filament\Resources\Survei;

use App\Actions\Komunikasi\Survei\IsiSurvei;
use App\Actions\Komunikasi\Survei\SimpanSurvei;
use App\Actions\Komunikasi\Survei\UbahStatusSurvei;
use App\Enums\KategoriSurveiMutu;
use App\Enums\StatusLayanan;
use App\Filament\Resources\Survei\Pages\ManageSurvei;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Models\Survei;
use App\Models\SurveiPertanyaan;
use App\Models\SurveiRespon;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Survei & kuesioner (SPEC §6.12): builder pertanyaan (pilihan/ganda/skala 1–5/teks), sasaran per peran,
 * anonim opsional (satu orang satu respon via hash HMAC), rekap hasil per pertanyaan.
 */
class SurveiResource extends Resource
{
    public const JENIS = ['pilihan' => 'Pilihan tunggal', 'ganda' => 'Pilihan ganda', 'skala' => 'Skala 1–5', 'teks' => 'Isian teks'];

    protected static ?string $model = Survei::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sdm;

    protected static ?string $navigationLabel = 'Survei';

    protected static ?string $modelLabel = 'survei';

    protected static ?string $pluralModelLabel = 'Survei';

    protected static ?string $slug = 'layanan/survei';

    protected static ?int $navigationSort = 77;

    public static function canViewAny(): bool
    {
        return Aksi::bisa('survei.view') || Aksi::bisa('survei.isi');
    }

    /** @return array<int, Component> */
    private static function isian(): array
    {
        return [Grid::make(2)->schema([
            TextInput::make('judul')->label('Judul')->required()->maxLength(191)->columnSpanFull(),
            Textarea::make('deskripsi')->label('Pengantar')->rows(2)->maxLength(3000)->columnSpanFull(),
            CheckboxList::make('target_peran')->label('Responden (peran)')->options(fn (): array => Pilihan::peran())->columns(3)->required()->columnSpanFull(),
            Toggle::make('anonim')->label('Anonim (nama responden tidak disimpan)')->default(true),
            Select::make('unit_id')->label('Unit')->options(fn (): array => Pilihan::unit())->placeholder('Yayasan'),
            Select::make('kategori_mutu')->label('Sumber Rapor Pondok')->options(KategoriSurveiMutu::class)->placeholder('Bukan survei mutu')
                ->helperText('Pertanyaan skala 1–5 pada survei bertanda ini dihitung sebagai indikator Rapor Pondok.'),
            DatePicker::make('mulai')->label('Mulai')->native(false)->displayFormat('d/m/Y'),
            DatePicker::make('selesai')->label('Selesai')->native(false)->displayFormat('d/m/Y'),
            Repeater::make('pertanyaan')->label('Pertanyaan')->required()->minItems(1)->maxItems(50)->columnSpanFull()->reorderable()
                ->itemLabel(fn (array $state): ?string => $state['teks'] ?? null)->collapsible()
                ->schema([
                    TextInput::make('teks')->label('Pertanyaan')->required()->maxLength(500),
                    Grid::make(2)->schema([
                        Select::make('jenis')->label('Jenis')->options(self::JENIS)->required()->default('pilihan')->live(),
                        Toggle::make('wajib')->label('Wajib')->default(true)->inline(false),
                    ]),
                    TagsInput::make('opsi')->label('Opsi jawaban')->placeholder('Ketik lalu Enter')
                        ->visible(fn (Get $get): bool => in_array($get('jenis'), ['pilihan', 'ganda'], true))
                        ->required(fn (Get $get): bool => in_array($get('jenis'), ['pilihan', 'ganda'], true)),
                ]),
        ])];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function input(array $data): array
    {
        return [...Aksi::polos($data), 'anonim' => (bool) ($data['anonim'] ?? false), 'target_peran' => array_values((array) $data['target_peran']),
            'pertanyaan' => array_values(array_map(fn (array $p): array => ['teks' => $p['teks'], 'jenis' => $p['jenis'], 'wajib' => (bool) ($p['wajib'] ?? false),
                'opsi' => in_array($p['jenis'], ['pilihan', 'ganda'], true) ? array_values((array) ($p['opsi'] ?? [])) : null], (array) $data['pertanyaan']))];
    }

    private static function sudahIsi(Survei $s): bool
    {
        return SurveiRespon::query()->where('survei_id', $s->id)->where('responden_hash', IsiSurvei::hashResponden($s->id, (int) auth()->id()))->exists();
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->withCount('respon')
                ->when(! Aksi::bisa('survei.kelola'), fn (Builder $w) => $w->where('status', StatusLayanan::Dibuka->value)))
            ->emptyStateIcon(Heroicon::OutlinedClipboardDocumentList)
            ->emptyStateHeading('Belum ada survei')
            ->columns([
                TextColumn::make('judul')->label('Survei')->searchable()->wrap()
                    ->description(fn (Survei $r): string => collect((array) ($r->target['peran'] ?? []))->map(fn (string $p): string => Pilihan::peran()[$p] ?? $p)->implode(', ')),
                IconColumn::make('anonim')->label('Anonim')->boolean(),
                TextColumn::make('kategori_mutu')->label('Bidang mutu')->badge()->color('gray')->placeholder('—')->toggleable(),
                TextColumn::make('selesai')->label('Sampai')->date('d/m/Y')->placeholder('—'),
                TextColumn::make('respon_count')->label('Respon')->extraAttributes(['class' => 'nq-angka'])->alignEnd(),
                TextColumn::make('status')->label('Status')->badge(),
            ])
            ->headerActions([
                Action::make('buat')->label('Buat survei')->icon(Heroicon::OutlinedPlus)->visible(fn (): bool => Aksi::bisa('survei.kelola'))
                    ->schema(self::isian())->modalWidth('4xl')
                    ->action(fn (array $data) => Aksi::modal(app(SimpanSurvei::class), self::input($data), 'Survei disimpan sebagai draf')),
            ])
            ->recordActions([
                Action::make('isi')->label('Isi survei')->icon(Heroicon::OutlinedPencil)
                    ->visible(fn (Survei $r): bool => $r->status === StatusLayanan::Dibuka && Aksi::bisa('survei.isi') && ! self::sudahIsi($r))
                    ->modalDescription(fn (Survei $r): string => ($r->deskripsi ? $r->deskripsi.' ' : '').($r->anonim ? 'Survei ini anonim — nama Anda tidak disimpan.' : ''))
                    ->schema(fn (Survei $r): array => $r->pertanyaan()->orderBy('urutan')->get()->map(fn (SurveiPertanyaan $p) => match ($p->jenis) {
                        'pilihan' => Radio::make("jawaban.{$p->id}")->label($p->teks)->options(array_combine((array) $p->opsi, (array) $p->opsi))->required($p->wajib),
                        'ganda' => CheckboxList::make("jawaban.{$p->id}")->label($p->teks)->options(array_combine((array) $p->opsi, (array) $p->opsi))->required($p->wajib),
                        'skala' => ToggleButtons::make("jawaban.{$p->id}")->label($p->teks)->options([1 => '1', 2 => '2', 3 => '3', 4 => '4', 5 => '5'])->inline()->required($p->wajib)
                            ->helperText('1 = sangat rendah · 5 = sangat tinggi'),
                        default => Textarea::make("jawaban.{$p->id}")->label($p->teks)->rows(2)->maxLength(2000)->required($p->wajib),
                    })->all())
                    ->action(fn (array $data, Survei $r) => Aksi::modal(app(IsiSurvei::class), ['survei_id' => $r->id,
                        'jawaban' => array_map(fn (mixed $v): mixed => is_int($v) ? (string) $v : $v, (array) ($data['jawaban'] ?? []))])),
                Action::make('hasil')->label('Hasil')->icon(Heroicon::OutlinedChartBar)->color('gray')
                    ->visible(fn (): bool => Aksi::bisa('survei.view'))
                    ->modalContent(fn (Survei $r) => view('filament.layanan.survei-hasil', ['s' => $r->load('pertanyaan')]))
                    ->modalSubmitAction(false)->modalCancelActionLabel('Tutup')->modalWidth('3xl'),
                Action::make('buka')->label('Buka')->icon(Heroicon::OutlinedPlay)
                    ->visible(fn (Survei $r): bool => $r->status === StatusLayanan::Draf && Aksi::bisa('survei.kelola'))
                    ->requiresConfirmation()->modalDescription('Responden diberi tahu lewat in-app & push.')
                    ->action(fn (Survei $r) => Aksi::jalankanAtauBeritahu(app(UbahStatusSurvei::class), ['survei_id' => $r->id, 'aksi' => 'buka'])),
                Action::make('tutup')->label('Tutup')->icon(Heroicon::OutlinedStop)->color('gray')
                    ->visible(fn (Survei $r): bool => $r->status === StatusLayanan::Dibuka && Aksi::bisa('survei.kelola'))
                    ->requiresConfirmation()
                    ->action(fn (Survei $r) => Aksi::jalankanAtauBeritahu(app(UbahStatusSurvei::class), ['survei_id' => $r->id, 'aksi' => 'tutup'])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageSurvei::route('/')];
    }
}
