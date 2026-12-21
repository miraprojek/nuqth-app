<?php

namespace App\Filament\Resources\JadwalCbt\Pages;

use App\Actions\Cbt\AksiMonitor;
use App\Actions\Cbt\CatatHadirUjian;
use App\Actions\Cbt\HapusSesi;
use App\Agent\ActionRunner;
use App\Enums\StatusPeserta;
use App\Enums\StatusUjian;
use App\Filament\Resources\JadwalCbt\JadwalCbtResource;
use App\Filament\Support\Aksi;
use App\Models\Ruang;
use App\Models\Ujian;
use App\Models\UjianKejadian;
use App\Models\UjianPeserta;
use App\Queries\Cbt\DataMonitor;
use App\Support\Cbt\AksesPantau;
use App\Support\Cbt\JendelaSesi;
use App\Support\Cbt\TokenCbt;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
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
use Illuminate\Validation\ValidationException;

/** Pemantauan ujian waktu nyata: token, keadaan tiap peserta, kehadiran QR, dan aksi pengawas (Tahap 12C-1). */
class PantauJadwalCbt extends Page implements HasTable
{
    use InteractsWithRecord, InteractsWithTable;

    protected static string $resource = JadwalCbtResource::class;

    protected string $view = 'filament.pages.ujian.pantau-jadwal';

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
        abort_unless(AksesPantau::boleh(Aksi::actor(), $this->ujian()) && $this->ujian()->status !== StatusUjian::Draft, 403);
    }

    public function getTitle(): string|Htmlable
    {
        return 'Pantau: '.$this->ujian()->judul;
    }

    public function getSubheading(): string
    {
        return $this->ujian()->mapel->nama.' · '.($this->ujian()->event->nama ?? 'Jadwal mandiri');
    }

    /** @return array<string, string> */
    public function getBreadcrumbs(): array
    {
        return [JadwalCbtResource::getUrl('index') => 'Jadwal CBT', JadwalCbtResource::getUrl('kelola', ['record' => $this->ujian()]) => $this->ujian()->judul, 'Pantau'];
    }

    private function ujian(): Ujian
    {
        /** @var Ujian $u */
        $u = $this->getRecord();

        return $u;
    }

    /** @return list<int>|null */
    private function ruang(): ?array
    {
        return AksesPantau::ruang(Aksi::actor(), $this->ujian());
    }

    /** @param  list<int>  $ids */
    private function terapkan(string $aksi, array $ids, ?int $menit = null): void
    {
        Aksi::modal(app(AksiMonitor::class), ['aksi' => $aksi, 'peserta_ids' => $ids, 'menit' => $menit]);
    }

    /** @return array{ok: bool, pesan: string} dipanggil pemindai QR di halaman */
    public function pindaiKartu(string $kode): array
    {
        try {
            $h = app(ActionRunner::class)->run(app(CatatHadirUjian::class), Aksi::actor(), ['ujian_id' => $this->ujian()->id, 'qr' => $kode]);

            return ['ok' => $h->isOk(), 'pesan' => (string) $h->message];
        } catch (ValidationException $e) {
            return ['ok' => false, 'pesan' => (string) collect($e->errors())->flatten()->first()];
        }
    }

    public function table(Table $table): Table
    {
        $berjalan = fn (UjianPeserta $p): bool => in_array($p->status, [StatusPeserta::Mengerjakan, StatusPeserta::Dikunci], true);
        $menit = fn (bool $wajib): TextInput => TextInput::make('menit')->label('Tambahan waktu (menit)')->numeric()->minValue(1)->maxValue(120)->required($wajib)->default($wajib ? 10 : null)
            ->helperText($wajib ? 'Dihitung dari sisa waktu, atau dari sekarang bila sudah habis.' : 'Kosongkan bila tidak perlu tambahan.');

        return $table
            ->query(fn (): Builder => app(DataMonitor::class)->peserta($this->ujian(), $this->ruang())->with(['santri', 'kelas', 'ruang', 'pesertaEvent', 'ujian']))
            ->poll('5s')
            ->defaultSort(fn (Builder $query): Builder => $query->orderByRaw("field(status, 'dikunci', 'mengerjakan', 'belum', 'dikick', 'selesai')")->orderByDesc('pelanggaran')->orderBy('id'))
            ->paginationPageOptions([25, 50, 100])->defaultPaginationPageOption(50)
            ->emptyStateIcon(Heroicon::OutlinedUserGroup)->emptyStateHeading('Tidak ada peserta di ruang Anda')->emptyStateDescription('Panitia menentukan ruang tugas lewat menu Tugaskan pengawas.')
            ->columns([
                TextColumn::make('santri.nama')->label(istilah('santri'))->weight('semibold')->description(fn (UjianPeserta $p): string => ($p->pesertaEvent->no_peserta ?? $p->santri->nis).' · '.$p->kelas->nama)
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->whereHas('santri', fn (Builder $q) => $q->where('nama', 'like', "%{$search}%")->orWhere('nis', 'like', "%{$search}%"))),
                TextColumn::make('sesi_ke')->label('Sesi · ruang')->visibleFrom('md')->formatStateUsing(fn (UjianPeserta $p): string => $p->sesi_ke.' · '.($p->ruang->nama ?? '—'))->extraAttributes(['class' => 'nq-angka']),
                TextColumn::make('hadir_status')->label('Hadir')->visibleFrom('md')->badge()->placeholder('Belum')
                    ->formatStateUsing(fn (string $state): string => CatatHadirUjian::STATUS[$state] ?? $state)->icon(fn (string $state): Heroicon => $state === 'hadir' ? Heroicon::OutlinedCheckCircle : Heroicon::OutlinedMinusCircle)
                    ->color(fn (string $state): string => $state === 'hadir' ? 'success' : 'warning')->tooltip(fn (UjianPeserta $p): ?string => $p->hadir_pada === null ? null : "{$p->hadir_metode}, {$p->hadir_pada->format('H.i')}"),
                TextColumn::make('status')->label('Status')->badge()
                    ->description(fn (UjianPeserta $p): ?string => $p->status === StatusPeserta::Mengerjakan && $p->sinkron_pada?->lt(now()->subSeconds(DataMonitor::LURING)) ? 'Luring sejak '.$p->sinkron_pada->format('H.i') : null),
                TextColumn::make('jumlah_terjawab')->label('Terjawab')->visibleFrom('md')->alignEnd()->extraAttributes(['class' => 'nq-angka'])
                    ->formatStateUsing(fn (UjianPeserta $p): string => $p->urutan_soal_json === null ? '—' : $p->jumlah_terjawab.'/'.$p->getAttribute('jumlah_soal')),
                TextColumn::make('sisa')->label('Sisa')->alignEnd()->extraAttributes(['class' => 'nq-angka'])->state(fn (UjianPeserta $p): string => $berjalan($p) ? (string) ceil($p->sisaDetik() / 60).' mnt' : '—'),
                TextColumn::make('pelanggaran')->label('Pelanggaran')->alignEnd()->extraAttributes(['class' => 'nq-angka'])->badge()
                    ->formatStateUsing(fn (UjianPeserta $p): string => "{$p->pelanggaran}/{$p->ujian->max_pelanggaran}")->icon(fn (int $state): ?Heroicon => $state > 0 ? Heroicon::OutlinedExclamationTriangle : null)
                    ->color(fn (UjianPeserta $p): string => $p->pelanggaran === 0 ? 'gray' : ($p->pelanggaran >= $p->ujian->max_pelanggaran ? 'danger' : 'warning')),
            ])
            ->filters([
                SelectFilter::make('sesi_ke')->label('Sesi')->options(fn (): array => array_column(array_map(fn (array $j): array => [$j['ke'], "Sesi {$j['ke']}"], JendelaSesi::untuk($this->ujian())), 1, 0)),
                SelectFilter::make('ruang_id')->label('Ruang')->options(fn (): array => Ruang::query()->withoutGlobalScopes()->whereIn('id', app(DataMonitor::class)->peserta($this->ujian(), $this->ruang())->whereNotNull('ruang_id')->pluck('ruang_id'))->pluck('nama', 'id')->all()),
                SelectFilter::make('status')->label('Status')->options(StatusPeserta::class),
            ])
            ->recordActions([ActionGroup::make([
                Action::make('riwayat')->label('Riwayat kejadian')->icon(Heroicon::OutlinedClock)->modalSubmitAction(false)->modalCancelActionLabel('Tutup')
                    ->modalContent(fn (UjianPeserta $record) => view('filament.pages.ujian.riwayat-kejadian', ['kejadian' => UjianKejadian::query()->where('ujian_peserta_id', $record->id)->latest('pada')->latest('id')->limit(100)->get()])),
                Action::make('kunci')->label('Kunci')->icon(Heroicon::OutlinedLockClosed)->visible(fn (UjianPeserta $record): bool => $record->status === StatusPeserta::Mengerjakan)
                    ->action(fn (UjianPeserta $record) => $this->terapkan('kunci', [$record->id])),
                Action::make('buka')->label('Buka kunci')->icon(Heroicon::OutlinedLockOpen)->visible(fn (UjianPeserta $record): bool => $record->status === StatusPeserta::Dikunci)->schema([$menit(false)])
                    ->action(fn (UjianPeserta $record, array $data) => $this->terapkan('buka', [$record->id], filled($data['menit'] ?? null) ? (int) $data['menit'] : null)),
                Action::make('tambah_waktu')->label('Tambah waktu')->icon(Heroicon::OutlinedPlusCircle)->visible($berjalan)->schema([$menit(true)])
                    ->action(fn (UjianPeserta $record, array $data) => $this->terapkan('tambah_waktu', [$record->id], (int) $data['menit'])),
                Action::make('hapus_peringatan')->label('Hapus peringatan')->icon(Heroicon::OutlinedShieldCheck)->visible(fn (UjianPeserta $record): bool => $berjalan($record) && $record->pelanggaran > 0)
                    ->action(fn (UjianPeserta $record) => $this->terapkan('hapus_peringatan', [$record->id])),
                Action::make('reset_login')->label('Reset login')->icon(Heroicon::OutlinedArrowPath)->visible($berjalan)->requiresConfirmation()
                    ->modalDescription('Perangkat yang sekarang dipakai berhenti. Peserta masuk lagi dengan token terbaru; jawabannya tetap ada.')
                    ->action(fn (UjianPeserta $record) => $this->terapkan('reset_login', [$record->id])),
                Action::make('kumpulkan')->label('Kumpulkan')->icon(Heroicon::OutlinedInboxArrowDown)->visible($berjalan)->requiresConfirmation()
                    ->modalDescription('Jawaban yang sudah tersimpan dikumpulkan dan dinilai. Peserta tidak bisa melanjutkan.')
                    ->action(fn (UjianPeserta $record) => $this->terapkan('kumpulkan', [$record->id])),
                Action::make('hapus_sesi')->label('Hapus sesi (ulang ujian)')->icon(Heroicon::OutlinedTrash)->color('danger')->visible(fn (UjianPeserta $record): bool => $record->status !== StatusPeserta::Belum && Aksi::bisa('cbt.hapus_sesi'))
                    ->modalDescription('Percobaan ini disalin ke arsip, lalu peserta mulai dari awal selama sesinya masih dibuka.')
                    ->schema([Textarea::make('alasan')->label('Alasan')->required()->minLength(5)->maxLength(300)])
                    ->action(fn (UjianPeserta $record, array $data) => Aksi::modal(app(HapusSesi::class), ['peserta_id' => $record->id, 'alasan' => $data['alasan']])),
            ])->label('Aksi')->icon(Heroicon::OutlinedEllipsisHorizontal)])
            ->toolbarActions([BulkActionGroup::make([
                BulkAction::make('kehadiran')->label('Tandai kehadiran')->icon(Heroicon::OutlinedClipboardDocumentCheck)->deselectRecordsAfterCompletion()
                    ->schema([Select::make('status')->label('Status')->options(CatatHadirUjian::STATUS)->default('hadir')->required()->selectablePlaceholder(false)])
                    ->action(fn (Collection $records, array $data) => Aksi::modal(app(CatatHadirUjian::class), ['ujian_id' => $this->ujian()->id, 'peserta_ids' => $records->modelKeys(), 'status' => $data['status']])),
                BulkAction::make('kunci_massal')->label('Kunci')->icon(Heroicon::OutlinedLockClosed)->requiresConfirmation()->deselectRecordsAfterCompletion()->action(fn (Collection $records) => $this->terapkan('kunci', $records->modelKeys())),
                BulkAction::make('buka_massal')->label('Buka kunci')->icon(Heroicon::OutlinedLockOpen)->schema([$menit(false)])->deselectRecordsAfterCompletion()
                    ->action(fn (Collection $records, array $data) => $this->terapkan('buka', $records->modelKeys(), filled($data['menit'] ?? null) ? (int) $data['menit'] : null)),
                BulkAction::make('waktu_massal')->label('Tambah waktu')->icon(Heroicon::OutlinedPlusCircle)->schema([$menit(true)])->deselectRecordsAfterCompletion()
                    ->action(fn (Collection $records, array $data) => $this->terapkan('tambah_waktu', $records->modelKeys(), (int) $data['menit'])),
                BulkAction::make('kumpulkan_massal')->label('Kumpulkan')->icon(Heroicon::OutlinedInboxArrowDown)->requiresConfirmation()->deselectRecordsAfterCompletion()
                    ->modalDescription('Jawaban yang sudah tersimpan dikumpulkan dan dinilai. Peserta tidak bisa melanjutkan.')
                    ->action(fn (Collection $records) => $this->terapkan('kumpulkan', $records->modelKeys())),
            ])->label('Aksi terpilih')]);
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $ujian = $this->ujian()->loadMissing(['mapel', 'event']);

        return [
            'ujian' => $ujian,
            'token' => TokenCbt::kini($ujian),
            'r' => app(DataMonitor::class)->ringkas($ujian, $this->ruang()),
            'sesi' => collect(JendelaSesi::untuk($ujian))->first(fn (array $j): bool => now()->lte($j['selesai'])),
        ];
    }
}
