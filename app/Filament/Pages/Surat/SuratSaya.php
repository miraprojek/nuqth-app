<?php

namespace App\Filament\Pages\Surat;

use App\Actions\Surat\DisposisikanSurat;
use App\Actions\Surat\TindakLanjutDisposisi;
use App\Enums\JenisSurat;
use App\Enums\StatusLayanan;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\PenandaMenu;
use App\Models\Disposisi;
use App\Models\Divisi;
use App\Models\Pegawai;
use App\Models\SuratKeluar;
use App\Queries\Organisasi\SopPegawai;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** SPA dan disposisi milik akun yang sedang masuk (D-229). Tidak ada parameter pegawai; hak tulis tetap diperiksa Action. */
class SuratSaya extends Page
{
    use PenandaMenu;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInbox;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sdm;

    protected static ?string $navigationLabel = 'Surat & Disposisi Saya';

    protected static ?string $title = 'Surat & Disposisi Saya';

    protected static ?string $slug = 'surat-saya';

    protected static ?int $navigationSort = 3;

    protected string $view = 'filament.pages.surat.surat-saya';

    protected static function kunciPenanda(): array
    {
        return ['disposisi'];
    }

    public static function canAccess(): bool
    {
        return SopPegawai::milik((int) auth()->id()) !== null || Disposisi::query()->where('kepada_user_id', auth()->id())->exists();
    }

    /** @param  array<string, mixed>  $arguments */
    private function disposisi(array $arguments): Disposisi
    {
        return Disposisi::query()->where('kepada_user_id', auth()->id())->findOrFail((int) ($arguments['id'] ?? 0));
    }

    public function teruskanAction(): Action
    {
        return Action::make('teruskan')->label('Teruskan')->icon(Heroicon::OutlinedArrowUturnRight)->color('gray')->size('sm')->modalWidth('lg')
            ->modalDescription('Disposisi Anda baru bisa ditandai selesai setelah semua terusannya selesai.')
            ->schema([
                Select::make('kepada')->label('Pegawai')->multiple()->searchable()->requiredWithout('divisi_id')->maxItems(20)
                    ->getSearchResultsUsing(fn (string $search): array => $this->pegawai()->whereHas('user', fn ($q) => $q->where('name', 'like', "%{$search}%")->where('status', 'aktif'))->limit(30)->get()->mapWithKeys(fn (Pegawai $p): array => [(int) $p->user_id => $p->nama()])->all())
                    ->getOptionLabelsUsing(fn (array $values): array => $this->pegawai()->whereIn('user_id', $values)->get()->mapWithKeys(fn (Pegawai $p): array => [(int) $p->user_id => $p->nama()])->all()),
                Select::make('divisi_id')->label('Atau divisi')->options(fn (): array => Divisi::query()->orderBy('urutan')->pluck('nama', 'id')->all())->helperText('Diterima pejabat teratas divisi itu.'),
                Textarea::make('instruksi')->label('Instruksi')->required()->rows(3)->maxLength(500),
                DatePicker::make('batas_waktu')->label('Batas waktu')->minDate(now()->startOfDay())->native(false)->displayFormat('d/m/Y')->format('Y-m-d'),
            ])
            ->action(function (array $data, array $arguments): void {
                $d = $this->disposisi($arguments);
                $kepada = array_map('intval', $data['kepada'] ?? []);
                Aksi::modal(app(DisposisikanSurat::class), [...Aksi::polos(array_diff_key($data, ['kepada' => 1])), ...($kepada === [] ? [] : ['kepada' => $kepada]), 'surat_masuk_id' => $d->surat_masuk_id, 'induk_id' => $d->id]);
            });
    }

    public function selesaiAction(): Action
    {
        return Action::make('selesai')->label('Tindak lanjut')->icon(Heroicon::OutlinedCheckCircle)->size('sm')->modalWidth('lg')->modalSubmitActionLabel('Tandai selesai')
            ->schema([Textarea::make('catatan')->label('Catatan tindak lanjut')->required()->rows(3)->maxLength(500)])
            ->action(fn (array $data, array $arguments) => Aksi::modal(app(TindakLanjutDisposisi::class), ['disposisi_id' => $this->disposisi($arguments)->id, 'catatan' => $data['catatan']]));
    }

    /** @return Builder<Pegawai> pegawai lain; lintas unit karena surat bisa menyangkut unit mana pun */
    private function pegawai(): Builder
    {
        return Pegawai::query()->withoutGlobalScope('unit')->with('user')->where('is_aktif', true)->where('user_id', '!=', auth()->id());
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $p = SopPegawai::milik((int) auth()->id());

        return [
            'disposisi' => Disposisi::query()->with(['surat', 'dari', 'turunan.kepada'])->where('kepada_user_id', auth()->id())
                ->orderByRaw('status = ?', [StatusLayanan::Selesai->value])->orderByRaw('batas_waktu is null')->orderBy('batas_waktu')->orderByDesc('id')->limit(50)->get(),
            'spa' => $p === null ? collect() : SuratKeluar::query()->withoutGlobalScope('unit')->where('jenis_surat', JenisSurat::Spa->value)->where('status', StatusLayanan::Disahkan->value)->where('pegawai_id', $p->id)->orderByDesc('tanggal')->get(),
        ];
    }
}
