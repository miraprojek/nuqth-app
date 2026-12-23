<?php

namespace App\Filament\Resources\RewardPegawai;

use App\Accounting\Rupiah;
use App\Actions\Reward\AjukanReward;
use App\Actions\Reward\ResetPinPegawai;
use App\Actions\Reward\SetujuiReward;
use App\Enums\StatusDokumen;
use App\Enums\StatusKoperasi;
use App\Filament\Resources\RewardPegawai\Pages\ManageRewardPegawai;
use App\Filament\Support\Aksi;
use App\Filament\Support\AksiKeuangan;
use App\Filament\Support\AksiKoperasi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\PenandaMenu;
use App\Filament\Support\PilihanKeuangan;
use App\Models\KoperasiShu;
use App\Models\Pegawai;
use App\Models\RewardPegawai;
use App\Models\RewardPegawaiItem;
use App\Models\Unit;
use App\Support\FeatureFlags;
use App\Support\Keuangan\SaldoPegawai;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use UnitEnum;

/** Reward kinerja asatidz dan pegawai (D-216): diajukan bendahara, disetujui pimpinan, masuk ke Saldo Pegawai. */
class RewardPegawaiResource extends Resource
{
    use PenandaMenu;

    protected static function kunciPenanda(): array
    {
        return ['reward_menunggu'];
    }

    protected static ?string $model = RewardPegawai::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGift;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sdm;

    protected static ?string $navigationLabel = 'Reward Pegawai';

    protected static ?string $modelLabel = 'reward pegawai';

    protected static ?string $pluralModelLabel = 'Reward Pegawai';

    protected static ?string $slug = 'sdm/reward-pegawai';

    protected static ?int $navigationSort = 80;

    public static function canAccess(): bool
    {
        return app(FeatureFlags::class)->enabled('koperasi') && parent::canAccess();
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['unit', 'item.pegawai.user', 'pengaju', 'pemutus'])->withCount('item'))
            ->emptyStateIcon(Heroicon::OutlinedGift)
            ->emptyStateHeading('Belum ada reward')
            ->emptyStateDescription('Ajukan reward; setelah disetujui, nilainya masuk ke saldo belanja pegawai.')
            ->columns([
                TextColumn::make('nomor')->label('Nomor')->fontFamily('mono')->searchable()->description(fn (RewardPegawai $r): string => $r->tanggal->format('d/m/Y').' · '.$r->unit->nama),
                TextColumn::make('alasan')->label('Alasan')->limit(40)->tooltip(fn (RewardPegawai $r): string => $r->alasan)->description(fn (RewardPegawai $r): string => RewardPegawai::SUMBER[$r->sumber]),
                TextColumn::make('item_count')->label('Penerima')->alignEnd()->suffix(' orang'),
                AksiKeuangan::kolomRupiah('total', 'Total'),
                TextColumn::make('pengaju.name')->label('Pengaju')->placeholder('—')->toggleable(),
                TextColumn::make('status')->label('Status')->badge()->description(fn (RewardPegawai $r): ?string => $r->catatan_putusan === null ? $r->pemutus?->name : Str::limit($r->catatan_putusan, 40)),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')->options(collect([StatusDokumen::Menunggu, StatusDokumen::Disetujui, StatusDokumen::Ditolak, StatusDokumen::Batal])->mapWithKeys(fn (StatusDokumen $s): array => [$s->value => $s->getLabel()])->all()),
                SelectFilter::make('sumber')->label('Sumber')->options(RewardPegawai::SUMBER),
            ])
            ->headerActions([
                AksiKoperasi::ekspor('reward', 'reward.view')->label('Rekap Excel')->fillForm(['dari' => today()->startOfYear()->toDateString(), 'sampai' => today()->toDateString()]),
                Action::make('resetPin')->label('Reset PIN pegawai')->icon(Heroicon::OutlinedLockOpen)->color('gray')
                    ->visible(fn (): bool => Aksi::bisa('koperasi.pin_reset'))
                    ->modalDescription('Pegawai memasang PIN barunya sendiri di halaman Saldo Saya.')
                    ->schema([
                        Select::make('pegawai_id')->label('Pegawai')->options(fn (): array => self::pegawai(null))->searchable()->required(),
                        Select::make('tindakan')->label('Tindakan')->options(ResetPinPegawai::TINDAKAN)->default('buka_kunci')->required(),
                    ])
                    ->action(fn (array $data) => Aksi::modal(app(ResetPinPegawai::class), ['pegawai_id' => (int) $data['pegawai_id'], 'tindakan' => $data['tindakan']])),
                Action::make('ajukan')->label('Ajukan reward')->icon(Heroicon::OutlinedPlus)->modalWidth('3xl')
                    ->visible(fn (): bool => Aksi::bisa('reward.ajukan'))
                    ->schema(self::formulir())
                    ->modalSubmitActionLabel('Ajukan')
                    ->action(fn (array $data) => Aksi::modal(app(AjukanReward::class), ['unit_id' => (int) $data['unit_id'], 'sumber' => $data['sumber'], 'alasan' => $data['alasan'],
                        ...($data['sumber'] === 'shu' ? ['koperasi_shu_id' => (int) $data['koperasi_shu_id']] : []),
                        'item' => array_values(array_map(fn (array $i): array => ['pegawai_id' => (int) $i['pegawai_id'], 'jumlah' => (int) $i['jumlah']], $data['item']))])),
            ])
            ->recordActions([
                Action::make('setujui')->label('Setujui')->icon(Heroicon::OutlinedCheckBadge)->modalWidth('2xl')
                    ->visible(fn (RewardPegawai $r): bool => self::bolehPutuskan($r))
                    ->modalHeading(fn (RewardPegawai $r): string => 'Setujui reward '.$r->nomor)->modalContent(fn (RewardPegawai $r): View => self::rincian($r))
                    ->modalSubmitActionLabel('Setujui dan jurnal')
                    ->action(fn (RewardPegawai $r) => Aksi::modal(app(SetujuiReward::class), ['id' => $r->id, 'setujui' => true])),
                ActionGroup::make([
                    Action::make('rincian')->label('Rincian')->icon(Heroicon::OutlinedEye)->modalWidth('2xl')->modalHeading(fn (RewardPegawai $r): string => 'Reward '.$r->nomor)
                        ->modalContent(fn (RewardPegawai $r): View => self::rincian($r))->modalSubmitAction(false)->modalCancelActionLabel('Tutup'),
                    Action::make('tolak')->label('Tolak')->icon(Heroicon::OutlinedXCircle)->color('danger')
                        ->visible(fn (RewardPegawai $r): bool => self::bolehPutuskan($r))
                        ->schema([Textarea::make('catatan')->label('Alasan penolakan')->required()->minLength(5)->maxLength(255)])
                        ->action(fn (RewardPegawai $r, array $data) => Aksi::modal(app(SetujuiReward::class), ['id' => $r->id, 'setujui' => false, 'catatan' => $data['catatan']])),
                    AksiKeuangan::ajukanVoid('reward_pegawai', fn (RewardPegawai $r): bool => $r->status === StatusDokumen::Disetujui),
                ]),
            ]);
    }

    /** @return list<Component> */
    private static function formulir(): array
    {
        return [
            Grid::make(2)->schema([
                Select::make('unit_id')->label('Unit')->options(fn (): array => Unit::query()->orderBy('nama')->pluck('nama', 'id')->all())->required()->live(),
                Select::make('sumber')->label('Sumber dana')->options(RewardPegawai::SUMBER)->default('kinerja')->required()->live()->selectablePlaceholder(false),
            ]),
            Select::make('koperasi_shu_id')->label('SHU')->visible(fn (Get $get): bool => $get('sumber') === 'shu')->required(fn (Get $get): bool => $get('sumber') === 'shu')
                ->options(fn (Get $get): array => KoperasiShu::query()->where('unit_id', (int) $get('unit_id'))->where('status', StatusKoperasi::Disahkan->value)->orderByDesc('tahun')->get()
                    ->mapWithKeys(fn (KoperasiShu $s): array => [$s->id => "{$s->nomor} · sisa insentif ".Rupiah::format(SaldoPegawai::sisaInsentif($s))])->all()),
            Textarea::make('alasan')->label('Alasan')->rows(2)->required()->minLength(5)->maxLength(255),
            Repeater::make('item')->label('Penerima')->minItems(1)->maxItems(200)->defaultItems(1)->columns(['default' => 1, 'sm' => 2])->addActionLabel('Tambah penerima')->reorderable(false)->schema([
                Select::make('pegawai_id')->label('Pegawai')->options(fn (Get $get): array => self::pegawai((int) $get('../../unit_id')))->searchable()->required()->distinct(),
                PilihanKeuangan::rupiah('jumlah', 'Nominal')->minValue(1)->required(),
            ]),
        ];
    }

    /**
     * Pegawai aktif sebuah unit beserta pegawai yayasan; null = semua dalam cakupan pengguna.
     *
     * @return array<int, string>
     */
    private static function pegawai(?int $unitId): array
    {
        // Unit di luar cakupan pengguna tidak boleh membuka daftar pegawainya.
        if ($unitId !== null && ! Unit::query()->whereKey($unitId)->exists()) {
            return [];
        }

        return Pegawai::query()->when($unitId !== null, fn (Builder $q) => $q->withoutGlobalScopes(['unit'])->where(fn (Builder $w) => $w->where('unit_id', $unitId)->orWhereNull('unit_id')))
            ->where('is_aktif', true)->with('user')->get()->mapWithKeys(fn (Pegawai $p): array => [$p->id => $p->nama().($p->niy ? " ({$p->niy})" : '')])->sort()->all();
    }

    private static function bolehPutuskan(RewardPegawai $r): bool
    {
        return $r->status === StatusDokumen::Menunggu && Aksi::bisa('reward.setujui') && ! in_array(auth()->id(), [$r->created_by, $r->diajukan_oleh], true)
            && ! $r->item->contains(fn (RewardPegawaiItem $i): bool => $i->pegawai->user_id === auth()->id());
    }

    private static function rincian(RewardPegawai $r): View
    {
        return view('filament.keuangan.dampak', [
            'ringkasan' => [
                ['Alasan', $r->alasan], ['Sumber', RewardPegawai::SUMBER[$r->sumber].($r->shu === null ? '' : ' '.$r->shu->nomor)], ['Total', Rupiah::format($r->total), true],
                ...$r->item->sortBy(fn (RewardPegawaiItem $i): string => $i->pegawai->nama())->map(fn (RewardPegawaiItem $i): array => [$i->pegawai->nama(), Rupiah::format($i->jumlah), true])->values()->all(),
            ],
            'dampak' => $r->status !== StatusDokumen::Menunggu ? [] : ['Beban reward dan utang saldo pegawai dijurnal sebesar total di atas.', 'Saldo tiap penerima langsung bisa dibelanjakan di koperasi dengan PIN.',
                ...($r->sumber === 'shu' ? ['Pos insentif SHU berkurang sebesar total ini.'] : [])],
            'catatan' => 'Nilai dicatat bruto, tanpa potongan PPh 21.'.($r->catatan_putusan === null ? '' : ' Catatan putusan: '.$r->catatan_putusan),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageRewardPegawai::route('/')];
    }
}
