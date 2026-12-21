<?php

namespace App\Filament\Resources\Soal;

use App\Actions\Akademik\Ujian\HapusSoal;
use App\Actions\Cbt\SalinSoalLama;
use App\Enums\BahasaPengantar;
use App\Enums\JenisSoal;
use App\Enums\Kesulitan;
use App\Filament\Resources\Soal\Pages\CreateSoal;
use App\Filament\Resources\Soal\Pages\EditSoal;
use App\Filament\Resources\Soal\Pages\ListSoal;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Models\BankSoal;
use App\Models\Mapel;
use App\Models\Soal;
use App\Support\Akademik\TeksSoal;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\HtmlString;
use UnitEnum;

/**
 * Bank soal per mapel (SPEC §6.3): PG, PG kompleks, isian, uraian, menjodohkan. Teks mendukung
 * Arab (RTL otomatis, Amiri ≥ 20 px) dan rumus `$…$` / `$$…$$` yang dirender MathML.
 */
class SoalResource extends Resource
{
    protected static ?string $model = Soal::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQuestionMarkCircle;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Akademik;

    protected static ?string $navigationLabel = 'Soal Lama';

    protected static ?string $modelLabel = 'soal';

    protected static ?string $pluralModelLabel = 'Soal Lama';

    protected static ?string $slug = 'bank-soal';

    protected static ?int $navigationSort = 28;

    /** @return array<int, string> */
    public static function pilihanMapel(): array
    {
        return Mapel::query()->with('unit')->orderBy('nama')->get()
            ->mapWithKeys(fn (Mapel $m): array => [$m->id => $m->nama.' — '.$m->unit->kode])->all();
    }

    public static function pratinjau(?string $teks): HtmlString
    {
        $teks = trim((string) $teks);

        return new HtmlString($teks === ''
            ? '<span style="color:var(--nuqth-ink-muted)">Pratinjau tampil di sini saat Anda mengetik.</span>'
            : '<div class="nq-soal-pratinjau" dir="'.TeksSoal::arah($teks).'">'.TeksSoal::html($teks).'</div>');
    }

    private static function jenis(Get $get): ?JenisSoal
    {
        $j = $get('jenis');

        return $j instanceof JenisSoal ? $j : JenisSoal::tryFrom((string) $j);
    }

    public static function form(Schema $schema): Schema
    {
        $bantuanTeks = 'Arab otomatis kanan-ke-kiri. Rumus: $x^2$ (sebaris) atau $$\\frac{a}{b}$$ (blok).';

        return $schema->components([
            Section::make('Soal')->columns(3)->schema([
                Select::make('mapel_id')->label('Mata pelajaran')->options(fn (): array => self::pilihanMapel())->searchable()->required(),
                Select::make('jenis')->label('Jenis')->options(JenisSoal::opsiLama())->required()->live()->disabledOn('edit'),
                Select::make('kesulitan')->label('Kesulitan')->options(Kesulitan::class)->default(Kesulitan::Sedang->value),
                Select::make('bahasa')->label('Bahasa')->options(BahasaPengantar::class)->default(BahasaPengantar::Indonesia->value),
                TextInput::make('bab')->label('Bab / KD')->maxLength(100),
                Toggle::make('is_aktif')->label('Aktif')->default(true)->inline(false),
                Textarea::make('pertanyaan')->label('Pertanyaan')->required()->rows(5)->maxLength(10000)->live(debounce: 400)
                    ->extraInputAttributes(['dir' => 'auto', 'class' => 'nq-teks-soal'])->helperText($bantuanTeks)->columnSpan(2),
                TextEntry::make('pratinjau_pertanyaan')->label('Pratinjau')->state(fn (Get $get): HtmlString => self::pratinjau($get('pertanyaan')))->html(),
            ]),
            Section::make('Opsi jawaban')
                ->visible(fn (Get $get): bool => self::jenis($get)?->pakaiOpsi() ?? false)
                ->schema([
                    Repeater::make('opsi')->label('')
                        ->schema([
                            Textarea::make('teks')->label(fn (Get $get): string => self::jenis($get) === JenisSoal::Menjodohkan ? 'Pernyataan' : 'Teks opsi')
                                ->required()->rows(2)->maxLength(2000)->live(debounce: 400)->extraInputAttributes(['dir' => 'auto']),
                            TextInput::make('pasangan')->label('Pasangan')->maxLength(2000)->extraInputAttributes(['dir' => 'auto'])
                                ->visible(fn (Get $get): bool => self::jenis($get) === JenisSoal::Menjodohkan)->required(fn (Get $get): bool => self::jenis($get) === JenisSoal::Menjodohkan),
                            Toggle::make('is_benar')->label('Kunci benar')->inline(false)
                                ->visible(fn (Get $get): bool => self::jenis($get) !== JenisSoal::Menjodohkan),
                            TextEntry::make('pratinjau_opsi')->label('Pratinjau')->state(fn (Get $get): HtmlString => self::pratinjau($get('teks')))->html(),
                        ])
                        ->columns(4)->minItems(2)->maxItems(10)->defaultItems(4)->addActionLabel('Tambah opsi')->reorderable(),
                ]),
            Section::make('Kunci jawaban isian')
                ->visible(fn (Get $get): bool => self::jenis($get) === JenisSoal::Isian)
                ->schema([
                    TagsInput::make('kunci')->label('Jawaban yang diterima')->helperText('Tekan Enter setelah tiap alternatif. Pencocokan tidak membedakan huruf besar/kecil & spasi.')->required(),
                ]),
            Section::make('Pembahasan')->collapsed()->schema([
                Textarea::make('pembahasan')->label('Pembahasan')->rows(3)->maxLength(5000)->extraInputAttributes(['dir' => 'auto']),
            ]),
        ]);
    }

    /** Soal di bank CBT punya layarnya sendiri. */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->whereNull('bank_soal_id');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('mapel.nama')->label('Mapel')->sortable(),
                TextColumn::make('jenis')->label('Jenis')->badge()->color('gray'),
                TextColumn::make('pertanyaan')->label('Pertanyaan')->limit(80)->searchable()->wrap()
                    ->extraAttributes(fn (Soal $r): array => TeksSoal::dominanArab($r->pertanyaan) ? ['dir' => 'rtl', 'lang' => 'ar', 'class' => 'nq-arab'] : []),
                TextColumn::make('bab')->label('Bab')->placeholder('—')->toggleable(),
                TextColumn::make('kesulitan')->label('Kesulitan')->badge(),
                TextColumn::make('indeks_kesukaran')->label('p')->numeric(2)->alignEnd()->placeholder('—')->tooltip('Indeks kesukaran dari analisis butir terakhir'),
                TextColumn::make('daya_beda')->label('D')->numeric(2)->alignEnd()->placeholder('—')->tooltip('Daya beda dari analisis butir terakhir'),
                TextColumn::make('jumlah_dipakai')->label('Dipakai')->alignEnd()->extraAttributes(['class' => 'nq-angka']),
                IconColumn::make('is_aktif')->label('Aktif')->boolean(),
            ])
            ->filters([
                SelectFilter::make('mapel_id')->label('Mapel')->options(fn (): array => self::pilihanMapel())->searchable(),
                SelectFilter::make('jenis')->label('Jenis')->options(JenisSoal::opsiLama()),
                SelectFilter::make('kesulitan')->label('Kesulitan')->options(Kesulitan::class),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('hapus')
                    ->label('Hapus')
                    ->icon(Heroicon::OutlinedTrash)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalDescription('Soal diarsipkan (soft delete); ujian yang sudah memakainya tetap utuh.')
                    ->visible(fn (Soal $record): bool => auth()->user()?->can('delete', $record) ?? false)
                    ->action(fn (Soal $record) => Aksi::jalankanAtauBeritahu(app(HapusSoal::class), ['soal_id' => $record->id])),
            ])
            ->toolbarActions([
                BulkAction::make('salin_ke_bank')->label('Salin ke bank CBT')->icon(Heroicon::OutlinedRectangleStack)->visible(fn (): bool => Aksi::bisa('bank_soal.kelola'))
                    ->modalDescription('Soal asli tetap ada. Isian singkat menjadi esai berkata kunci.')
                    ->schema([Select::make('bank_soal_id')->label('Bank tujuan')->required()->searchable()
                        ->options(fn (): array => BankSoal::query()->whereNull('dikunci_pada')->with('mapel')->orderBy('nama')->get()->mapWithKeys(fn (BankSoal $b): array => [$b->id => "{$b->nama} · {$b->mapel->nama}"])->all())])
                    ->deselectRecordsAfterCompletion()
                    ->action(fn (Collection $records, array $data) => Aksi::modal(app(SalinSoalLama::class), ['bank_soal_id' => $data['bank_soal_id'], 'soal_ids' => $records->modelKeys()])),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSoal::route('/'),
            'create' => CreateSoal::route('/tambah'),
            'edit' => EditSoal::route('/{record}/ubah'),
        ];
    }
}
