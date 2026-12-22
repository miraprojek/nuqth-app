<?php

namespace App\Filament\Resources\UjianEvent\Pages;

use App\Actions\Action as ActionBisnis;
use App\Actions\Ujian\AturRuangEvent;
use App\Actions\Ujian\DaftarkanPesertaEvent;
use App\Actions\Ujian\PerbaruiQrPeserta;
use App\Actions\Ujian\SalinEvent;
use App\Actions\Ujian\SimpanAgenda;
use App\Actions\Ujian\SimpanKepanitiaan;
use App\Actions\Ujian\TempatkanPeserta;
use App\Actions\Ujian\UbahKelayakanPeserta;
use App\Actions\Ujian\UbahStatusEvent;
use App\Enums\JenisKelamin;
use App\Enums\StatusEvent;
use App\Enums\StatusKelayakan;
use App\Filament\Resources\UjianEvent\UjianEventResource;
use App\Filament\Support\Aksi;
use App\Filament\Support\Pilihan;
use App\Models\Ruang;
use App\Models\UjianAgenda;
use App\Models\UjianEvent;
use App\Models\UjianEventPeserta;
use App\Models\UjianKepanitiaan;
use App\Models\UjianRuangEvent;
use App\Queries\Ujian\KesiapanEvent;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/** Ruang kerja satu event ujian: tahap, peserta & kelayakan, ruang, dan kartu QR (Tahap 12C-1, D-144). */
class KelolaUjianEvent extends Page implements HasTable
{
    use InteractsWithRecord, InteractsWithTable;

    protected static string $resource = UjianEventResource::class;

    protected string $view = 'filament.pages.ujian.kelola-event';

    protected static ?string $navigationLabel = 'Ringkasan';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedSquares2x2;

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
        abort_unless(Aksi::bisa('ujian_event.view'), 403);
    }

    public function getTitle(): string|Htmlable
    {
        return $this->event()->nama;
    }

    private function event(): UjianEvent
    {
        /** @var UjianEvent $e */
        $e = $this->getRecord();

        return $e;
    }

    /** @param  array<string, mixed>  $input */
    private function kerjakan(ActionBisnis $action, array $input = []): void
    {
        Aksi::modal($action, ['ujian_event_id' => $this->event()->id, ...$input]);
        $this->event()->refresh();
    }

    protected function getHeaderActions(): array
    {
        $kelola = fn (): bool => Aksi::bisa('ujian_event.kelola');
        $susun = fn (): bool => $kelola() && $this->event()->status->bisaDisusun();

        return [
            Action::make('maju')->visible(fn (): bool => $kelola() && $this->event()->status->berikut() !== null)
                ->label(fn (): string => 'Lanjut ke '.$this->event()->status->berikut()?->getLabel())->icon(Heroicon::OutlinedArrowRight)
                ->requiresConfirmation()
                ->modalDescription(fn (): string => $this->event()->status === StatusEvent::Selesai ? 'Arsip bersifat final: event tidak dapat dibuka lagi.' : 'Tahap bisa dimundurkan satu langkah bila perlu.')
                ->action(fn () => $this->kerjakan(app(UbahStatusEvent::class), ['status' => $this->event()->status->berikut()?->value])),
            Action::make('kartu')->label('Cetak kartu')->icon(Heroicon::OutlinedQrCode)->color('gray')
                ->visible(fn (): bool => Aksi::bisa('ujian_event.kartu') && $this->event()->status->kartuBerlaku())
                ->modalDescription('Kartu memuat QR identitas dan kode akses pribadi. Peserta yang ditangguhkan tidak ikut dicetak.')
                ->schema([Select::make('kelas_id')->label('Rombel')->placeholder('Semua rombel')->options(fn (): array => $this->pilihanKelas())])
                ->modalSubmitActionLabel('Buka PDF')
                ->action(fn (array $data) => $this->js('window.open('.json_encode(route('filament.admin.akademik.kartu-event', array_filter(['ujianEvent' => $this->event()->id, 'kelas' => $data['kelas_id'] ?? null])), JSON_THROW_ON_ERROR).', "_blank")')),
            ActionGroup::make([
                Action::make('daftarkan')->label('Daftarkan peserta')->icon(Heroicon::OutlinedUserPlus)->visible(fn (): bool => $this->terbuka())
                    ->requiresConfirmation()->modalDescription('Semua '.mb_strtolower(istilah('santri')).' aktif di rombel event yang belum terdaftar mendapat nomor peserta, QR, dan kode akses.')
                    ->action(fn () => $this->kerjakan(app(DaftarkanPesertaEvent::class))),
                Action::make('ruang')->label('Atur ruang')->icon(Heroicon::OutlinedBuildingOffice2)->visible($susun)->modalWidth('4xl')
                    ->fillForm(fn (): array => ['ruang' => $this->event()->ruang()->get()->map(fn (UjianRuangEvent $r): array => ['ruang_id' => $r->ruang_id, 'baris' => $r->baris, 'kolom' => $r->kolom, 'jk_khusus' => $r->jk_khusus?->value])->all()])
                    ->schema([self::isianRuang()])
                    ->action(fn (array $data) => $this->kerjakan(app(AturRuangEvent::class), ['ruang' => array_values(array_map(Aksi::polos(...), $data['ruang'] ?? []))])),
                Action::make('tempatkan')->label('Tempatkan peserta')->icon(Heroicon::OutlinedMapPin)->visible(fn (): bool => $this->terbuka())
                    ->schema([Toggle::make('ulang')->label('Susun ulang dari awal')->helperText('Mati = hanya peserta yang belum punya kursi.')->visible($susun)])
                    ->action(fn (array $data) => $this->kerjakan(app(TempatkanPeserta::class), ['ulang' => (bool) ($data['ulang'] ?? false)])),
                Action::make('agenda')->label('Timeline persiapan')->icon(Heroicon::OutlinedChartBarSquare)->visible(fn (): bool => $this->terbuka())->modalWidth('5xl')
                    ->fillForm(fn (): array => ['agenda' => UjianAgenda::query()->where('ujian_event_id', $this->event()->id)->orderBy('urutan')->get()
                        ->map(fn (UjianAgenda $a): array => ['judul' => $a->judul, 'mulai' => $a->mulai->toDateString(), 'selesai' => $a->selesai->toDateString(), 'pic_pegawai_id' => $a->pic_pegawai_id, 'progres' => $a->progres])->all()])
                    ->schema([Repeater::make('agenda')->label('')->addActionLabel('Tambah butir')->reorderable()->defaultItems(0)->maxItems(60)->columns(6)->schema([
                        TextInput::make('judul')->label('Kegiatan')->required()->maxLength(150)->columnSpan(2),
                        DatePicker::make('mulai')->label('Mulai')->required(),
                        DatePicker::make('selesai')->label('Selesai')->required()->afterOrEqual('mulai'),
                        Select::make('pic_pegawai_id')->label('PIC')->options(fn (): array => Pilihan::pegawai(false))->searchable(),
                        TextInput::make('progres')->label('Progres %')->numeric()->minValue(0)->maxValue(100)->default(0),
                    ])])
                    ->action(fn (array $data) => $this->kerjakan(app(SimpanAgenda::class), ['agenda' => array_values(array_map(Aksi::polos(...), $data['agenda'] ?? []))])),
                Action::make('panitia')->label('Kepanitiaan')->icon(Heroicon::OutlinedUserGroup)->visible(fn (): bool => $this->terbuka())->modalWidth('5xl')
                    ->modalDescription('Sumber draf SK Panitia dan Surat Tugas. Nomor resmi diberikan di modul persuratan.')
                    ->fillForm(fn (): array => ['panitia' => UjianKepanitiaan::query()->where('ujian_event_id', $this->event()->id)->orderBy('urutan')->get()
                        ->map(fn (UjianKepanitiaan $p): array => $p->only(['pegawai_id', 'jabatan', 'seksi', 'uraian']))->all()])
                    ->schema([Repeater::make('panitia')->label('')->addActionLabel('Tambah panitia')->reorderable()->defaultItems(0)->maxItems(150)->columns(4)->schema([
                        Select::make('pegawai_id')->label('Nama')->options(fn (): array => Pilihan::pegawai(false))->searchable()->required(),
                        TextInput::make('jabatan')->label('Jabatan')->required()->maxLength(80)->datalist(['Penanggung jawab', 'Ketua', 'Sekretaris', 'Bendahara', 'Koordinator', 'Anggota']),
                        TextInput::make('seksi')->label('Seksi')->maxLength(80),
                        TextInput::make('uraian')->label('Uraian tugas')->maxLength(300),
                    ])])
                    ->action(fn (array $data) => $this->kerjakan(app(SimpanKepanitiaan::class), ['panitia' => array_values(array_map(Aksi::polos(...), $data['panitia'] ?? []))])),
                Action::make('salin')->label('Salin event')->icon(Heroicon::OutlinedDocumentDuplicate)->visible($kelola)
                    ->modalDescription('Pengaturan, rombel, ruang, timeline, panitia, jadwal tulis, pos lisan, dan tugas ikut disalin dengan tanggal digeser. Peserta dan nilai tidak ikut.')
                    ->fillForm(fn (): array => ['nama' => $this->event()->nama.' (salinan)', 'tanggal_mulai' => $this->event()->tanggal_mulai->toDateString()])
                    ->schema([TextInput::make('nama')->label('Nama event baru')->required()->maxLength(150), DatePicker::make('tanggal_mulai')->label('Mulai')->required()])
                    ->action(function (array $data): void {
                        $hasil = Aksi::modal(app(SalinEvent::class), ['ujian_event_id' => $this->event()->id, ...Aksi::polos($data)]);

                        if ($hasil->isOk()) {
                            $this->redirect(UjianEventResource::getUrl('kelola', ['record' => $hasil->data['id']]));
                        }
                    }),
                Action::make('ics')->label('Unduh kalender (.ics)')->icon(Heroicon::OutlinedCalendar)
                    ->url(fn (): string => route('filament.admin.ujian.ics', ['ujianEvent' => $this->event()->id])),
                Action::make('ubah')->label('Ubah event')->icon(Heroicon::OutlinedPencilSquare)->visible($susun)->url(fn (): string => UjianEventResource::getUrl('edit', ['record' => $this->event()])),
                Action::make('mundur')->icon(Heroicon::OutlinedArrowLeft)->visible(fn (): bool => $kelola() && $this->event()->status->sebelumnya() !== null)
                    ->label(fn (): string => 'Kembali ke '.$this->event()->status->sebelumnya()?->getLabel())->requiresConfirmation()
                    ->action(fn () => $this->kerjakan(app(UbahStatusEvent::class), ['status' => $this->event()->status->sebelumnya()?->value])),
            ])->label('Susun event')->icon(Heroicon::OutlinedWrenchScrewdriver)->button()->color('gray')
                ->visible(fn (): bool => $kelola() && $this->event()->status !== StatusEvent::Arsip),
        ];
    }

    private function terbuka(string $izin = 'ujian_event.kelola'): bool
    {
        return Aksi::bisa($izin) && ! in_array($this->event()->status, [StatusEvent::Selesai, StatusEvent::Arsip], true);
    }

    /** @return array<int, string> */
    private function pilihanKelas(): array
    {
        return $this->event()->kelas()->orderBy('nama')->pluck('nama', 'kelas.id')->all();
    }

    private static function isianRuang(): Component
    {
        return Repeater::make('ruang')->label('')->addActionLabel('Tambah ruang')->reorderable()->defaultItems(1)->maxItems(100)->columns(5)
            ->schema([
                Select::make('ruang_id')->label('Ruang')->options(fn (): array => Ruang::query()->orderBy('nama')->pluck('nama', 'id')->all())->searchable()->required()
                    ->disableOptionsWhenSelectedInSiblingRepeaterItems()->columnSpan(2),
                TextInput::make('baris')->label('Baris')->numeric()->minValue(1)->maxValue(30)->default(5)->required(),
                TextInput::make('kolom')->label('Kolom')->numeric()->minValue(1)->maxValue(20)->default(4)->required(),
                Select::make('jk_khusus')->label('Khusus')->options(JenisKelamin::class)->placeholder('Semua'),
            ]);
    }

    /** @return list<Component> */
    private static function isianKelayakan(): array
    {
        return [
            Select::make('status_kelayakan')->label('Status')->options(StatusKelayakan::class)->required()->live(),
            Textarea::make('alasan')->label('Alasan')->rows(2)->maxLength(300)
                ->required(fn (Get $get): bool => ! in_array($get('status_kelayakan'), [StatusKelayakan::Layak, StatusKelayakan::Layak->value], true))
                ->helperText('Tercatat di audit. Tidak pernah tampil di halaman verifikasi publik.'),
        ];
    }

    public function table(Table $table): Table
    {
        $kelayakan = fn (array $ids, array $data) => Aksi::modal(app(UbahKelayakanPeserta::class), ['peserta_ids' => $ids, ...Aksi::polos($data)]);

        return $table
            ->query(fn (): Builder => UjianEventPeserta::query()->where('ujian_event_id', $this->event()->id)->with(['santri', 'kelas', 'ruang']))
            ->defaultSort('no_peserta')
            ->emptyStateIcon(Heroicon::OutlinedUserGroup)->emptyStateHeading('Belum ada peserta')->emptyStateDescription('Pilih Susun event, lalu Daftarkan peserta.')
            ->columns([
                TextColumn::make('no_peserta')->label('No. peserta')->searchable()->sortable()->extraAttributes(['class' => 'nq-kode']),
                TextColumn::make('santri.nama')->label(istilah('santri'))->weight('semibold')->description(fn (UjianEventPeserta $p): string => $p->santri->nis)
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->whereHas('santri', fn (Builder $q) => $q->where('nama', 'like', "%{$search}%")->orWhere('nis', 'like', "%{$search}%"))),
                TextColumn::make('kelas.nama')->label('Rombel'),
                TextColumn::make('ruang.nama')->label('Ruang')->placeholder('Belum ditempatkan')->description(fn (UjianEventPeserta $p): ?string => $p->kursi === null ? null : "Kursi {$p->kursi}"),
                TextColumn::make('status_kelayakan')->label('Kelayakan')->badge()->description(fn (UjianEventPeserta $p): ?string => $p->alasan_kelayakan)->wrap(),
            ])
            ->filters([
                SelectFilter::make('kelas_id')->label('Rombel')->options(fn (): array => $this->pilihanKelas()),
                SelectFilter::make('ruang_id')->label('Ruang')->options(fn (): array => $this->event()->ruang()->with('ruang')->get()->mapWithKeys(fn (UjianRuangEvent $r): array => [$r->ruang_id => $r->ruang->nama])->all()),
                SelectFilter::make('status_kelayakan')->label('Kelayakan')->options(StatusKelayakan::class),
            ])
            ->recordActions([ActionGroup::make([
                Action::make('kelayakan')->label('Ubah kelayakan')->icon(Heroicon::OutlinedShieldCheck)->visible(fn (): bool => $this->terbuka('ujian_event.kelayakan'))
                    ->fillForm(fn (UjianEventPeserta $record): array => ['status_kelayakan' => $record->status_kelayakan->value, 'alasan' => $record->alasan_kelayakan])
                    ->schema(self::isianKelayakan())
                    ->action(fn (UjianEventPeserta $record, array $data) => $kelayakan([$record->id], $data)),
                Action::make('kartu_satu')->label('Cetak kartu')->icon(Heroicon::OutlinedPrinter)
                    ->visible(fn (UjianEventPeserta $record): bool => $this->terbuka('ujian_event.kartu') && $record->status_kelayakan->bolehIkut() && $this->event()->status->kartuBerlaku())
                    ->url(fn (UjianEventPeserta $record): string => route('filament.admin.akademik.kartu-event', ['ujianEvent' => $record->ujian_event_id, 'peserta' => $record->id]), shouldOpenInNewTab: true),
                Action::make('qr')->label('Ganti QR & kode')->icon(Heroicon::OutlinedArrowPath)->color('danger')->visible(fn (): bool => $this->terbuka('ujian_event.kartu'))
                    ->requiresConfirmation()->modalDescription('Untuk kartu yang hilang atau tersebar. Kartu lama langsung tidak berlaku dan harus dicetak ulang.')
                    ->action(fn (UjianEventPeserta $record) => Aksi::modal(app(PerbaruiQrPeserta::class), ['peserta_id' => $record->id])),
            ])])
            ->toolbarActions([
                BulkAction::make('kelayakan_massal')->label('Ubah kelayakan')->icon(Heroicon::OutlinedShieldCheck)->visible(fn (): bool => $this->terbuka('ujian_event.kelayakan'))
                    ->schema(self::isianKelayakan())->deselectRecordsAfterCompletion()
                    ->action(fn (Collection $records, array $data) => $kelayakan($records->modelKeys(), $data)),
            ]);
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $event = $this->event()->loadMissing(['unit', 'tahunAjaran']);
        $terisi = $event->peserta()->whereNotNull('ruang_id')->selectRaw('ruang_id, count(*) as n')->groupBy('ruang_id')->pluck('n', 'ruang_id')->map(fn (mixed $n): int => (int) $n);
        $ruang = $event->ruang()->with('ruang')->get();

        return [
            'event' => $event,
            'tahap' => StatusEvent::cases(),
            'jumlah' => $event->peserta()->count(),
            'kelayakan' => $event->peserta()->selectRaw('status_kelayakan as s, count(*) as n')->groupBy('status_kelayakan')->pluck('n', 's')->all(),
            'ditempatkan' => $terisi->sum(),
            'berkelompok' => $event->peserta()->whereNotNull('lisan_kelompok_id')->count(),
            'jadwal' => $event->jadwalCbt()->with('mapel')->withCount('peserta')->get(),
            'ruang' => $ruang,
            'terisi' => $terisi,
            'kapasitas' => $ruang->sum(fn (UjianRuangEvent $r): int => $r->kapasitas()),
            'kesiapan' => KesiapanEvent::untuk($event),
            'agenda' => UjianAgenda::query()->where('ujian_event_id', $event->id)->with('pic.user')->orderBy('urutan')->get(),
            'panitia' => UjianKepanitiaan::query()->where('ujian_event_id', $event->id)->with('pegawai.user')->orderBy('urutan')->get(),
        ];
    }
}
