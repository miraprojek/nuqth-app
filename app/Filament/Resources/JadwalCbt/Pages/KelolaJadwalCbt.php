<?php

namespace App\Filament\Resources\JadwalCbt\Pages;

use App\Actions\Action as ActionBisnis;
use App\Actions\Cbt\BagiSesi;
use App\Actions\Cbt\DuplikatJadwal;
use App\Actions\Cbt\HapusJadwal;
use App\Actions\Cbt\TugaskanPengawas;
use App\Actions\Cbt\UbahStatusJadwal;
use App\Agent\ActionResult;
use App\Enums\StatusPeserta;
use App\Enums\StatusUjian;
use App\Filament\Resources\JadwalCbt\JadwalCbtResource;
use App\Filament\Support\Aksi;
use App\Models\Pegawai;
use App\Models\Ruang;
use App\Models\Ujian;
use App\Models\UjianPengawas;
use App\Models\UjianPeserta;
use App\Support\Cbt\AksesHasil;
use App\Support\Cbt\AksesPantau;
use App\Support\Cbt\JendelaSesi;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/** Ruang kerja satu jadwal CBT: aktivasi, sesi, peserta, dan pengawas (Tahap 12C-1). */
class KelolaJadwalCbt extends Page implements HasTable
{
    use InteractsWithRecord, InteractsWithTable;

    protected static string $resource = JadwalCbtResource::class;

    protected string $view = 'filament.pages.ujian.kelola-jadwal';

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
        abort_unless(Aksi::bisa('ujian.view'), 403);
    }

    public function getTitle(): string|Htmlable
    {
        return $this->ujian()->judul;
    }

    public function getSubheading(): string
    {
        return $this->ujian()->mapel->nama.' · '.($this->ujian()->event->nama ?? 'Jadwal mandiri');
    }

    private function ujian(): Ujian
    {
        /** @var Ujian $u */
        $u = $this->getRecord();

        return $u;
    }

    /** @param  array<string, mixed>  $input */
    private function kerjakan(ActionBisnis $action, array $input = []): ActionResult
    {
        $hasil = Aksi::modal($action, ['ujian_id' => $this->ujian()->id, ...$input]);
        $this->ujian()->refresh();

        return $hasil;
    }

    protected function getHeaderActions(): array
    {
        $kelola = fn (): bool => Aksi::bisa('ujian.kelola');
        $draf = fn (): bool => $kelola() && $this->ujian()->status === StatusUjian::Draft;
        $aktif = fn (): bool => $kelola() && $this->ujian()->status === StatusUjian::Terbit;

        return [
            Action::make('pantau')->label('Pantau ujian')->icon(Heroicon::OutlinedEye)->visible(fn (): bool => $this->ujian()->status !== StatusUjian::Draft && AksesPantau::boleh(Aksi::actor(), $this->ujian()))
                ->url(fn (): string => JadwalCbtResource::getUrl('pantau', ['record' => $this->ujian()])),
            Action::make('hasil')->label('Hasil & koreksi')->icon(Heroicon::OutlinedClipboardDocumentCheck)->color('gray')->visible(fn (): bool => $this->ujian()->status !== StatusUjian::Draft && AksesHasil::boleh(Aksi::actor(), $this->ujian()))
                ->url(fn (): string => JadwalCbtResource::getUrl('hasil', ['record' => $this->ujian()])),
            Action::make('aktifkan')->label('Aktifkan')->icon(Heroicon::OutlinedPlayCircle)->visible($draf)->requiresConfirmation()
                ->modalDescription('Sistem memeriksa bank soal dan bentrok sesi, lalu menyusun peserta dari rombel dan membaginya rata ke tiap sesi.')
                ->action(fn () => $this->kerjakan(app(UbahStatusJadwal::class), ['status' => 'aktif'])),
            ActionGroup::make([
                Action::make('ubah')->label('Ubah jadwal')->icon(Heroicon::OutlinedPencilSquare)->visible($draf)->url(fn (): string => JadwalCbtResource::getUrl('edit', ['record' => $this->ujian()])),
                Action::make('segarkan')->label('Segarkan peserta')->icon(Heroicon::OutlinedArrowPath)->visible($aktif)->requiresConfirmation()
                    ->modalDescription('Menambah anggota rombel baru, menautkan kartu event, dan mengeluarkan yang sudah pindah rombel. Yang sudah mengerjakan tidak tersentuh.')
                    ->action(fn () => $this->kerjakan(app(UbahStatusJadwal::class), ['status' => 'aktif'])),
                Action::make('bagi')->label('Bagi ulang sesi')->icon(Heroicon::OutlinedArrowsRightLeft)->visible(fn (): bool => $aktif() && count($this->ujian()->sesi_json ?? []) > 1)->requiresConfirmation()
                    ->modalDescription('Peserta yang belum mulai dibagi rata per ruang ke tiap sesi. Yang sudah mulai tidak dipindahkan.')
                    ->action(fn () => $this->kerjakan(app(BagiSesi::class))),
                Action::make('pengawas')->label('Tugaskan pengawas')->icon(Heroicon::OutlinedEye)->visible($kelola)->modalWidth('3xl')
                    ->fillForm(fn (): array => ['pengawas' => $this->ujian()->pengawas()->get()->map(fn (UjianPengawas $p): array => ['pegawai_id' => $p->pegawai_id, 'ruang_id' => $p->ruang_id])->all()])
                    ->schema([Repeater::make('pengawas')->label('')->addActionLabel('Tambah pengawas')->reorderable(false)->defaultItems(1)->maxItems(100)->columns(2)->schema([
                        Select::make('pegawai_id')->label('Pengawas')->required()->searchable()
                            ->options(fn (): array => Pegawai::query()->withoutGlobalScopes()->whereNull('deleted_at')->where('is_aktif', true)->with('user')->get()->mapWithKeys(fn (Pegawai $p): array => [$p->id => $p->nama()])->sort()->all()),
                        Select::make('ruang_id')->label('Ruang')->placeholder('Semua ruang')->options(fn (): array => $this->pilihanRuang()),
                    ])])
                    ->action(fn (array $data) => $this->kerjakan(app(TugaskanPengawas::class), ['pengawas' => array_values(array_map(Aksi::polos(...), $data['pengawas'] ?? []))])),
                Action::make('duplikat')->label('Duplikat')->icon(Heroicon::OutlinedDocumentDuplicate)->visible($kelola)
                    ->schema([TextInput::make('judul')->label('Judul baru')->required()->maxLength(150)->default(fn (): string => mb_substr($this->ujian()->judul, 0, 140).' (salinan)')])
                    ->action(function (array $data): void {
                        $this->redirect(JadwalCbtResource::getUrl('kelola', ['record' => $this->kerjakan(app(DuplikatJadwal::class), ['judul' => $data['judul']])->data['id']]));
                    }),
                Action::make('draf')->label('Kembalikan ke draf')->icon(Heroicon::OutlinedArrowUturnLeft)->visible($aktif)->requiresConfirmation()
                    ->modalDescription('Hanya bisa selama belum ada peserta yang mulai.')
                    ->action(fn () => $this->kerjakan(app(UbahStatusJadwal::class), ['status' => 'draft'])),
                Action::make('hapus')->label('Hapus')->icon(Heroicon::OutlinedTrash)->color('danger')->visible($draf)->requiresConfirmation()
                    ->action(function (): void {
                        Aksi::modal(app(HapusJadwal::class), ['ujian_id' => $this->ujian()->id]);
                        $this->redirect(JadwalCbtResource::getUrl('index'));
                    }),
            ])->label('Atur jadwal')->icon(Heroicon::OutlinedWrenchScrewdriver)->button()->color('gray')->visible($kelola),
        ];
    }

    /** @return array<int, string> ruang yang dipakai peserta jadwal ini */
    private function pilihanRuang(): array
    {
        return Ruang::query()->withoutGlobalScopes()->whereIn('id', $this->ujian()->peserta()->whereNotNull('ruang_id')->select('ruang_id'))->orderBy('nama')->pluck('nama', 'id')->all();
    }

    /** @return array<int, string> */
    private function pilihanSesi(): array
    {
        return array_column(array_map(fn (array $j): array => [$j['ke'], "Sesi {$j['ke']} · ".$j['mulai']->translatedFormat('d M H.i')], JendelaSesi::untuk($this->ujian())), 1, 0);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => UjianPeserta::query()->where('ujian_id', $this->ujian()->id)->with(['santri', 'kelas', 'ruang', 'pesertaEvent']))
            ->defaultSort('sesi_ke')
            ->emptyStateIcon(Heroicon::OutlinedUserGroup)->emptyStateHeading('Peserta belum disusun')->emptyStateDescription('Peserta dibuat otomatis dari rombel saat jadwal diaktifkan.')
            ->columns([
                TextColumn::make('santri.nama')->label(istilah('santri'))->weight('semibold')->description(fn (UjianPeserta $p): string => $p->pesertaEvent->no_peserta ?? $p->santri->nis)
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->whereHas('santri', fn (Builder $q) => $q->where('nama', 'like', "%{$search}%")->orWhere('nis', 'like', "%{$search}%"))),
                TextColumn::make('kelas.nama')->label('Rombel'),
                TextColumn::make('ruang.nama')->label('Ruang')->placeholder('—'),
                TextColumn::make('sesi_ke')->label('Sesi')->sortable()->alignEnd()->extraAttributes(['class' => 'nq-angka']),
                TextColumn::make('status')->label('Status')->badge(),
            ])
            ->filters([
                SelectFilter::make('sesi_ke')->label('Sesi')->options(fn (): array => $this->pilihanSesi()),
                SelectFilter::make('ruang_id')->label('Ruang')->options(fn (): array => $this->pilihanRuang()),
                SelectFilter::make('status')->label('Status')->options(StatusPeserta::class),
            ])
            ->toolbarActions([
                BulkAction::make('pindah_sesi')->label('Pindah sesi')->icon(Heroicon::OutlinedArrowsRightLeft)
                    ->visible(fn (): bool => Aksi::bisa('ujian.kelola') && count($this->ujian()->sesi_json ?? []) > 1)
                    ->schema([Select::make('sesi_ke')->label('Ke sesi')->options(fn (): array => $this->pilihanSesi())->required()])
                    ->deselectRecordsAfterCompletion()
                    ->action(fn (Collection $records, array $data) => $this->kerjakan(app(BagiSesi::class), ['peserta_ids' => $records->modelKeys(), 'sesi_ke' => $data['sesi_ke']])),
            ]);
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $ujian = $this->ujian()->loadMissing(['mapel', 'event', 'bank', 'pengawas.pegawai.user', 'pengawas.ruang']);

        return [
            'ujian' => $ujian,
            'keadaan' => JendelaSesi::keadaan($ujian),
            'jendela' => JendelaSesi::untuk($ujian),
            'perSesi' => $ujian->peserta()->selectRaw('sesi_ke, count(*) as n')->groupBy('sesi_ke')->pluck('n', 'sesi_ke')->all(),
            'jumlahSoal' => $ujian->bank?->soal()->count() ?? 0,
        ];
    }
}
