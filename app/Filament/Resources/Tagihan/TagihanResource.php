<?php

namespace App\Filament\Resources\Tagihan;

use App\Accounting\Pembatalan;
use App\Accounting\Rupiah;
use App\Actions\Keuangan\AturCicilan;
use App\Actions\Keuangan\BeriPotongan;
use App\Actions\Keuangan\TerbitkanTagihanMassal;
use App\Agent\ActionRunner;
use App\Enums\JenisPotongan;
use App\Enums\StatusTagihan;
use App\Filament\Resources\Tagihan\Pages\ManageTagihan;
use App\Filament\Support\Aksi;
use App\Filament\Support\AksiKeuangan;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Filament\Support\PilihanKeuangan;
use App\Models\Tagihan;
use App\Models\TagihanJenis;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Components\Wizard\Step;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/**
 * Tagihan & piutang santri (SPEC §6.11): terbit massal (dengan ringkasan dampak), diskon/beasiswa/subsidi,
 * cicilan, dan pembatalan lewat persetujuan. Tagihan terposting tidak pernah diedit.
 */
class TagihanResource extends Resource
{
    protected static ?string $model = Tagihan::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Keuangan;

    protected static ?string $navigationLabel = 'Tagihan';

    protected static ?string $modelLabel = 'tagihan';

    protected static ?string $pluralModelLabel = 'Tagihan & Piutang';

    protected static ?string $slug = 'keuangan/tagihan';

    protected static ?int $navigationSort = 20;

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['santri.kelas', 'jenis']))
            ->emptyStateIcon(Heroicon::OutlinedDocumentText)
            ->emptyStateHeading('Belum ada tagihan')
            ->emptyStateDescription('Gunakan "Terbitkan tagihan massal" untuk membuat tagihan seluruh '.mb_strtolower(istilah('santri')).' sekaligus.')
            ->columns([
                TextColumn::make('nomor')->label('Nomor')->fontFamily('mono')->searchable()->toggleable(),
                TextColumn::make('santri.nama')->label(istilah('santri'))->searchable()
                    ->description(fn (Tagihan $r): string => trim($r->santri->nis.' · '.($r->santri->kelas->nama ?? ''), ' ·')),
                TextColumn::make('judul')->label('Tagihan')->state(fn (Tagihan $r): string => $r->judul()),
                AksiKeuangan::kolomRupiah('jumlah', 'Jumlah'),
                AksiKeuangan::kolomRupiah('diskon', 'Potongan')->toggleable(),
                AksiKeuangan::kolomRupiah('terbayar', 'Terbayar'),
                TextColumn::make('sisa')->label('Sisa')->alignEnd()->weight('bold')->extraAttributes(['class' => 'nq-ku-uang'])
                    ->state(fn (Tagihan $r): string => Rupiah::format($r->sisa())),
                TextColumn::make('jatuh_tempo')->label('Jatuh tempo')->date('d/m/Y')->sortable()
                    ->color(fn (Tagihan $r): ?string => $r->sisa() > 0 && $r->status !== StatusTagihan::Batal && $r->jatuh_tempo->isPast() ? 'danger' : null)
                    ->description(fn (Tagihan $r): ?string => $r->sisa() > 0 && $r->status !== StatusTagihan::Batal && $r->jatuh_tempo->isPast() ? 'Lewat '.(int) $r->jatuh_tempo->diffInDays(now()).' hari' : null),
                TextColumn::make('status')->label('Status')->badge(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')->options(StatusTagihan::class),
                SelectFilter::make('tagihan_jenis_id')->label('Jenis')->options(fn (): array => TagihanJenis::query()->orderBy('kode')->pluck('nama', 'id')->all()),
                SelectFilter::make('periode')->label('Periode')->options(fn (): array => Tagihan::query()->distinct()->orderByDesc('periode')->limit(24)->pluck('periode', 'periode')->all()),
                SelectFilter::make('unit_id')->label('Unit')->options(fn (): array => Pilihan::unit()),
                Filter::make('menunggak')->label('Menunggak (lewat jatuh tempo)')
                    ->query(fn (Builder $query) => $query->whereIn('status', [StatusTagihan::Belum->value, StatusTagihan::Sebagian->value])->whereDate('jatuh_tempo', '<', now()->toDateString())),
            ])
            ->headerActions([self::aksiTerbitMassal()])
            ->recordActions([
                ActionGroup::make([
                    Action::make('potongan')->label('Beri diskon/beasiswa')->icon(Heroicon::OutlinedReceiptPercent)
                        ->visible(fn (Tagihan $r): bool => Aksi::bisa('tagihan.kelola') && $r->status !== StatusTagihan::Batal && $r->sisa() > 0)
                        ->modalDescription(fn (Tagihan $r): string => "Sisa tagihan {$r->judul()}: ".Rupiah::format($r->sisa()).'. Potongan langsung dijurnal (diskon → pengurang pendapatan; beasiswa/subsidi → beban).')
                        ->schema([
                            Radio::make('jenis')->label('Jenis')->options(JenisPotongan::class)->default(JenisPotongan::Diskon->value)->inline()->required(),
                            PilihanKeuangan::rupiah('jumlah', 'Jumlah potongan')->required()->minValue(1),
                            TextInput::make('keterangan')->label('Keterangan')->required()->minLength(3)->maxLength(200)->placeholder('Mis. beasiswa tahfidz 50%'),
                        ])
                        ->action(fn (Tagihan $r, array $data) => Aksi::modal(app(BeriPotongan::class), ['tagihan_id' => $r->id, ...Aksi::polos($data), 'jumlah' => (int) $data['jumlah']])),
                    Action::make('cicilan')->label('Atur cicilan')->icon(Heroicon::OutlinedCalendarDays)
                        ->visible(fn (Tagihan $r): bool => Aksi::bisa('tagihan.kelola') && $r->status !== StatusTagihan::Batal && $r->sisa() > 0)
                        ->modalDescription(fn (Tagihan $r): string => 'Jumlah seluruh cicilan harus sama dengan tagihan setelah potongan: '.Rupiah::format($r->jumlah - $r->diskon).'.')
                        ->fillForm(fn (Tagihan $r): array => ['cicilan' => $r->cicilan()->orderBy('ke')->get()->map(fn ($c): array => ['jumlah' => $c->jumlah, 'jatuh_tempo' => $c->jatuh_tempo->toDateString()])->all() ?: [
                            ['jumlah' => intdiv($r->jumlah - $r->diskon, 2) + ($r->jumlah - $r->diskon) % 2, 'jatuh_tempo' => $r->jatuh_tempo->toDateString()],
                            ['jumlah' => intdiv($r->jumlah - $r->diskon, 2), 'jatuh_tempo' => $r->jatuh_tempo->copy()->addMonthNoOverflow()->toDateString()],
                        ]])
                        ->schema([
                            Repeater::make('cicilan')->label('Jadwal cicilan')->minItems(2)->maxItems(12)->columns(2)->schema([
                                PilihanKeuangan::rupiah('jumlah')->required()->minValue(1),
                                DatePicker::make('jatuh_tempo')->label('Jatuh tempo')->required()->native(false)->displayFormat('d/m/Y'),
                            ]),
                        ])
                        ->action(fn (Tagihan $r, array $data) => Aksi::modal(app(AturCicilan::class), [
                            'tagihan_id' => $r->id,
                            'cicilan' => array_values(array_map(fn (array $c): array => ['jumlah' => (int) $c['jumlah'], 'jatuh_tempo' => (string) $c['jatuh_tempo']], $data['cicilan'] ?? [])),
                        ])),
                    AksiKeuangan::ajukanVoid(Pembatalan::TAGIHAN, fn (Tagihan $r): bool => $r->status !== StatusTagihan::Batal && $r->terbayar === 0, 'Batalkan tagihan'),
                ]),
            ]);
    }

    /** Terbit tagihan massal: langkah 1 sasaran, langkah 2 ringkasan dampak (dry-run), lalu eksekusi. */
    public static function aksiTerbitMassal(): Action
    {
        return Action::make('terbitMassal')->label('Terbitkan tagihan massal')->icon(Heroicon::OutlinedDocumentDuplicate)
            ->visible(fn (): bool => Aksi::bisa('tagihan.kelola'))
            ->modalWidth('3xl')
            ->steps([
                Step::make('Sasaran')->icon(Heroicon::OutlinedUsers)->schema([
                    Grid::make(2)->schema([
                        Select::make('unit_id')->label('Unit')->options(fn (): array => Pilihan::unit())->required()->live(),
                        Select::make('tagihan_jenis_id')->label('Jenis tagihan')->required()->live()
                            ->options(fn (Get $get): array => PilihanKeuangan::jenisTagihan($get('unit_id') ? (int) $get('unit_id') : null))
                            ->afterStateUpdated(function (Set $set, mixed $state): void {
                                $j = TagihanJenis::query()->find($state);
                                $set('periode', $j?->periodik === 'sekali' ? now()->format('Y') : now()->format('Y-m'));
                            }),
                        TextInput::make('periode')->label('Periode')->required()->maxLength(20)->default(now()->format('Y-m'))
                            ->helperText('Bulanan: TTTT-BB (mis. '.now()->format('Y-m').'). Sekali: label bebas, mis. tahun ajaran.'),
                        PilihanKeuangan::rupiah('nominal', 'Nominal per '.mb_strtolower(istilah('santri')))->minValue(1)->placeholder('Ikuti nominal bawaan'),
                        DatePicker::make('jatuh_tempo')->label('Jatuh tempo')->native(false)->displayFormat('d/m/Y')->placeholder('Ikuti pengaturan jenis'),
                        Select::make('kelas_ids')->label('Hanya kelas tertentu')->multiple()->placeholder('Semua kelas di unit')
                            ->options(fn (Get $get): array => $get('unit_id') ? Pilihan::kelas((int) $get('unit_id')) : []),
                    ]),
                ]),
                Step::make('Ringkasan dampak')->icon(Heroicon::OutlinedClipboardDocumentCheck)->schema([
                    View::make('filament.keuangan.dampak')->viewData(fn (Get $get): array => self::pratinjauMassal(self::inputMassal([
                        'unit_id' => $get('unit_id'), 'tagihan_jenis_id' => $get('tagihan_jenis_id'), 'periode' => $get('periode'),
                        'nominal' => $get('nominal'), 'jatuh_tempo' => $get('jatuh_tempo'), 'kelas_ids' => $get('kelas_ids'),
                    ]))),
                ]),
            ])
            ->modalSubmitActionLabel('Terbitkan & posting jurnal')
            ->action(fn (array $data) => Aksi::modal(app(TerbitkanTagihanMassal::class), self::inputMassal($data)));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function inputMassal(array $data): array
    {
        $input = Aksi::polos(Arr::only($data, ['unit_id', 'tagihan_jenis_id', 'periode', 'nominal', 'jatuh_tempo']));

        foreach (['unit_id', 'tagihan_jenis_id', 'nominal'] as $k) {
            if (isset($input[$k])) {
                $input[$k] = (int) $input[$k];
            }
        }

        if (! empty($data['kelas_ids'])) {
            $input['kelas_ids'] = array_map('intval', (array) $data['kelas_ids']);
        }

        return $input;
    }

    /**
     * Pratinjau dampak lewat dry-run Action (transaksi di-rollback, tidak ada yang tersimpan).
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function pratinjauMassal(array $input): array
    {
        if (empty($input['unit_id']) || empty($input['tagihan_jenis_id']) || empty($input['periode'])) {
            return ['galat' => 'Lengkapi unit, jenis tagihan, dan periode pada langkah sebelumnya.'];
        }

        try {
            $hasil = app(ActionRunner::class)->run(app(TerbitkanTagihanMassal::class), Aksi::actor(), $input, true);
        } catch (ValidationException $e) {
            return ['galat' => implode(' ', Arr::flatten($e->errors()))];
        } catch (AuthorizationException $e) {
            return ['galat' => $e->getMessage()];
        }

        if (! $hasil->isOk()) {
            return ['galat' => (string) $hasil->message];
        }

        $d = $hasil->data;

        return [
            'ringkasan' => [
                ['Tagihan', (string) $d['label']],
                ['Jumlah '.mb_strtolower(istilah('santri')), number_format((int) $d['jumlah'], 0, ',', '.'), true],
                ['Nominal per tagihan', Rupiah::format((int) $d['nominal']), true],
                ['Total piutang baru', Rupiah::format((int) $d['total']), true],
                ['Jatuh tempo', Carbon::parse((string) $d['jatuh_tempo'])->translatedFormat('j F Y')],
            ],
            'dampak' => [
                "Terbit {$d['jumlah']} tagihan bernomor untuk ".implode(', ', (array) $d['contoh']).((int) $d['jumlah'] > 5 ? ', dan lainnya' : '').'.',
                'Satu jurnal diposting: Piutang '.istilah('santri').' (debit) & Pendapatan (kredit) '.Rupiah::format((int) $d['total']).'.',
                'Tagihan terposting tidak dapat diedit; koreksi lewat potongan atau pembatalan bersetujuan.',
            ],
            'peringatan' => array_values(array_filter([
                (int) $d['dilewati'] > 0 ? "{$d['dilewati']} ".mb_strtolower(istilah('santri')).' dilewati karena sudah punya tagihan yang sama.' : null,
                ...$hasil->warnings,
            ])),
        ];
    }

    public static function getPages(): array
    {
        return ['index' => ManageTagihan::route('/')];
    }
}
