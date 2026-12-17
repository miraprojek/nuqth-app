<?php

namespace App\Filament\Resources\SpmbPendaftar;

use App\Actions\Spmb\CatatNilaiTesSpmb;
use App\Actions\Spmb\DaftarUlangSpmb;
use App\Actions\Spmb\TetapkanKelulusanSpmb;
use App\Actions\Spmb\VerifikasiDokumenSpmb;
use App\Actions\Spmb\VerifikasiPendaftar;
use App\Enums\StatusDokumenSpmb;
use App\Enums\StatusPendaftar;
use App\Filament\Resources\SpmbPendaftar\Pages\ManageSpmbPendaftar;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\PenandaMenu;
use App\Filament\Support\Pilihan;
use App\Models\Kamar;
use App\Models\SpmbDokumen;
use App\Models\SpmbGelombang;
use App\Models\SpmbJalur;
use App\Models\SpmbKomponenTes;
use App\Models\SpmbPendaftar;
use App\Support\AksesUnit;
use App\Support\Masker;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;
use Illuminate\View\ComponentAttributeBag;
use UnitEnum;

/**
 * Pendaftar SPMB (SPEC §6.2): antrean verifikasi berkas, nilai tes, hasil, dan daftar ulang yang mengonversi
 * pendaftar diterima menjadi santri aktif. Berkas dibuka lewat URL bertanda tangan 10 menit; NIK hanya 4 digit akhir.
 */
class SpmbPendaftarResource extends Resource
{
    use PenandaMenu;

    protected static ?string $model = SpmbPendaftar::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserPlus;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Akademik;

    protected static ?string $navigationLabel = 'Pendaftar SPMB';

    protected static ?string $modelLabel = 'pendaftar SPMB';

    protected static ?string $pluralModelLabel = 'Pendaftar SPMB';

    protected static ?string $slug = 'spmb/pendaftar';

    protected static ?int $navigationSort = 90;

    protected static function kunciPenanda(): array
    {
        return ['spmb_pendaftar'];
    }

    public static function getEloquentQuery(): Builder
    {
        $unit = AksesUnit::idsTerbatasSaatIni();

        return parent::getEloquentQuery()->with(['gelombang', 'jalur', 'dokumen'])
            ->when($unit !== null, fn (Builder $q) => $q->whereIn('unit_id', $unit));
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Calon')->columns(3)->schema([
                TextEntry::make('nomor')->label('Nomor')->fontFamily('mono')->weight('bold'),
                TextEntry::make('nama')->label('Nama'),
                TextEntry::make('status')->label('Status')->badge(),
                TextEntry::make('jk')->label('Jenis kelamin'),
                TextEntry::make('ttl')->label('Tempat, tanggal lahir')->state(fn (SpmbPendaftar $r): string => trim(($r->tempat_lahir ? $r->tempat_lahir.', ' : '').$r->tanggal_lahir->translatedFormat('j F Y'))),
                TextEntry::make('nik')->label('NIK')->state(fn (SpmbPendaftar $r): ?string => $r->nikSamaran())->placeholder('—'),
                TextEntry::make('nisn')->label('NISN')->placeholder('—'),
                TextEntry::make('asal_sekolah')->label('Asal sekolah')->placeholder('—'),
                TextEntry::make('tipe_asrama')->label('Tipe asrama')->formatStateUsing(fn (string $state): string => SpmbPendaftar::TIPE_ASRAMA[$state] ?? $state),
                TextEntry::make('alamat')->label('Alamat')->placeholder('—')->columnSpanFull(),
            ]),
            Section::make(istilah('wali'))->columns(3)->schema([
                TextEntry::make('wali_nama')->label('Nama'),
                TextEntry::make('wali_hubungan')->label('Hubungan'),
                TextEntry::make('wali_phone')->label('WhatsApp')->formatStateUsing(fn (string $state): string => (string) Masker::phone($state)),
                TextEntry::make('catatan_pendaftar')->label('Catatan pendaftar')->placeholder('—')->columnSpanFull(),
            ]),
            Section::make('Berkas')->schema([
                TextEntry::make('berkas')->hiddenLabel()->html()->state(fn (SpmbPendaftar $r): HtmlString => self::daftarBerkas($r)),
            ]),
            Section::make('Seleksi')->columns(3)->schema([
                TextEntry::make('nilai_akhir')->label('Nilai akhir')->numeric(2)->placeholder('—'),
                TextEntry::make('peringkat')->label('Peringkat jalur')->placeholder('—'),
                TextEntry::make('catatan_panitia')->label('Catatan panitia')->placeholder('—'),
            ]),
        ]);
    }

    private static function daftarBerkas(SpmbPendaftar $r): HtmlString
    {
        $wajib = $r->jalur->dokumen_wajib ?? [];
        $baris = collect(SpmbJalur::DOKUMEN)->map(function (string $label, string $jenis) use ($r, $wajib): ?string {
            $d = $r->dokumenTerkini()[$jenis] ?? null;
            if ($d === null && ! in_array($jenis, $wajib, true)) {
                return null;
            }
            $status = $d === null ? '<span class="nq-lencana nq-l-merah"><span class="nq-lencana-simbol" aria-hidden="true">✕</span>Belum ada</span>'
                : view('components.nq.status', ['jenis' => $d->status->lencana(), 'slot' => e($d->status->getLabel()), 'attributes' => new ComponentAttributeBag])->render();
            $tautan = $d === null ? '' : ' · <a class="nq-tautan" target="_blank" rel="noopener" href="'.e($d->urlSementara()).'">Buka berkas</a>';

            return '<li><strong>'.e($label).'</strong>'.(in_array($jenis, $wajib, true) ? ' (wajib)' : '').' — '.$status.$tautan
                .($d?->catatan ? '<br><small>'.e($d->catatan).'</small>' : '').'</li>';
        })->filter()->implode('');

        return new HtmlString('<ul class="nq-daftar-berkas" style="display:grid;gap:8px">'.($baris ?: '<li>Belum ada berkas.</li>').'</ul>');
    }

    /** @return array<int, Component> */
    private static function isianNilai(SpmbPendaftar $r): array
    {
        return $r->gelombang->komponen->map(fn (SpmbKomponenTes $k): TextInput => TextInput::make('nilai.'.$k->id)
            ->label("{$k->nama} (bobot {$k->bobot}%)".($k->nilai_minimal !== null ? " · min {$k->nilai_minimal}" : ''))
            ->numeric()->minValue(0)->maxValue(100)->step(0.01)->extraInputAttributes(['class' => 'nq-angka']))->all();
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->emptyStateIcon(Heroicon::OutlinedUserPlus)
            ->emptyStateHeading('Belum ada pendaftar')
            ->emptyStateDescription('Pendaftar masuk dari formulir publik /daftar selama gelombang dibuka.')
            ->columns([
                TextColumn::make('nomor')->label('Nomor')->fontFamily('mono')->searchable()->copyable(),
                TextColumn::make('nama')->label('Nama')->searchable()->weight('bold')
                    ->description(fn (SpmbPendaftar $r): string => $r->jalur->nama.' · '.(SpmbPendaftar::TIPE_ASRAMA[$r->tipe_asrama] ?? $r->tipe_asrama)),
                TextColumn::make('gelombang.nama')->label('Gelombang')->toggleable(),
                TextColumn::make('status')->label('Status')->badge(),
                TextColumn::make('berkas')->label('Berkas sah')->alignEnd()->extraAttributes(['class' => 'nq-angka'])
                    ->state(function (SpmbPendaftar $r): string {
                        $wajib = $r->jalur->dokumen_wajib ?? [];
                        $sah = collect($r->dokumenTerkini())->filter(fn (SpmbDokumen $d): bool => $d->status === StatusDokumenSpmb::Sah && in_array($d->jenis, $wajib, true))->count();

                        return $sah.'/'.count($wajib);
                    }),
                TextColumn::make('nilai_akhir')->label('Nilai')->numeric(2)->alignEnd()->extraAttributes(['class' => 'nq-angka'])->placeholder('—')->sortable(),
                TextColumn::make('peringkat')->label('Rank')->alignEnd()->extraAttributes(['class' => 'nq-angka'])->placeholder('—')->sortable(),
                TextColumn::make('created_at')->label('Daftar')->date('d/m/Y')->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')->options(StatusPendaftar::class),
                SelectFilter::make('spmb_gelombang_id')->label('Gelombang')->options(fn (): array => SpmbGelombang::query()->orderByDesc('buka')->pluck('nama', 'id')->all()),
                SelectFilter::make('spmb_jalur_id')->label('Jalur')->options(fn (): array => SpmbJalur::query()->orderBy('nama')->pluck('nama', 'id')->all()),
            ])
            ->recordActions([
                Action::make('periksa')->label('Periksa berkas')->icon(Heroicon::OutlinedDocumentMagnifyingGlass)->color('gray')
                    ->visible(fn (SpmbPendaftar $r): bool => Aksi::bisa('spmb.verifikasi') && in_array($r->status, [StatusPendaftar::Baru, StatusPendaftar::Perbaikan, StatusPendaftar::Terverifikasi], true) && $r->dokumen->isNotEmpty())
                    ->modalDescription(fn (SpmbPendaftar $r): HtmlString => self::daftarBerkas($r))
                    ->schema(fn (SpmbPendaftar $r): array => [
                        Select::make('spmb_dokumen_id')->label('Berkas')->required()
                            ->options(collect($r->dokumenTerkini())->mapWithKeys(fn (SpmbDokumen $d): array => [$d->id => $d->label().' — '.$d->status->getLabel()])->all()),
                        Radio::make('status')->label('Hasil pemeriksaan')->required()->inline()
                            ->options([StatusDokumenSpmb::Sah->value => 'Sah', StatusDokumenSpmb::Perbaiki->value => 'Minta diganti']),
                        TextInput::make('catatan')->label('Catatan untuk pendaftar')->maxLength(255)->requiredIf('status', StatusDokumenSpmb::Perbaiki->value),
                    ])
                    ->action(fn (array $data) => Aksi::modal(app(VerifikasiDokumenSpmb::class), ['spmb_dokumen_id' => (int) $data['spmb_dokumen_id'], 'status' => $data['status'], 'catatan' => $data['catatan'] ?? null])),
                Action::make('verifikasi')->label('Verifikasi')->icon(Heroicon::OutlinedShieldCheck)
                    ->visible(fn (SpmbPendaftar $r): bool => Aksi::bisa('spmb.verifikasi') && in_array($r->status, [StatusPendaftar::Baru, StatusPendaftar::Perbaikan], true))
                    ->schema([
                        Radio::make('keputusan')->label('Keputusan')->required()->options([
                            StatusPendaftar::Terverifikasi->value => 'Terverifikasi — berkas wajib sah, lanjut tes',
                            StatusPendaftar::Perbaikan->value => 'Perlu perbaikan — kirim catatan ke pendaftar',
                            StatusPendaftar::Batal->value => 'Batalkan pendaftaran',
                        ]),
                        Textarea::make('catatan')->label('Catatan')->rows(2)->maxLength(1000)->requiredIf('keputusan', StatusPendaftar::Perbaikan->value),
                    ])
                    ->action(fn (array $data, SpmbPendaftar $r) => Aksi::modal(app(VerifikasiPendaftar::class), ['spmb_pendaftar_id' => $r->id, 'keputusan' => $data['keputusan'], 'catatan' => $data['catatan'] ?? null])),
                Action::make('nilai')->label('Nilai tes')->icon(Heroicon::OutlinedPencil)
                    ->visible(fn (SpmbPendaftar $r): bool => Aksi::bisa('spmb.seleksi') && $r->status === StatusPendaftar::Terverifikasi && $r->gelombang->komponen()->exists())
                    ->fillForm(fn (SpmbPendaftar $r): array => ['nilai' => $r->nilai()->pluck('nilai', 'spmb_komponen_tes_id')->map(fn ($n): float => (float) $n)->all()])
                    ->schema(fn (SpmbPendaftar $r): array => self::isianNilai($r))
                    ->action(fn (array $data, SpmbPendaftar $r) => Aksi::modal(app(CatatNilaiTesSpmb::class), ['spmb_pendaftar_id' => $r->id, 'nilai' => (array) ($data['nilai'] ?? [])])),
                Action::make('hasil')->label('Ubah hasil')->icon(Heroicon::OutlinedArrowsUpDown)->color('gray')
                    ->visible(fn (SpmbPendaftar $r): bool => Aksi::bisa('spmb.tetapkan') && in_array($r->status, [StatusPendaftar::Terverifikasi, StatusPendaftar::Diterima, StatusPendaftar::Cadangan, StatusPendaftar::Ditolak], true))
                    ->modalDescription('Penetapan manual (mis. cadangan naik menjadi diterima). Diterima memicu notifikasi WhatsApp ke wali.')
                    ->schema([Radio::make('hasil')->label('Hasil')->required()->options([
                        StatusPendaftar::Diterima->value => 'Diterima', StatusPendaftar::Cadangan->value => 'Cadangan', StatusPendaftar::Ditolak->value => 'Tidak diterima',
                    ])])
                    ->action(fn (array $data, SpmbPendaftar $r) => Aksi::modal(app(TetapkanKelulusanSpmb::class), ['spmb_pendaftar_ids' => [$r->id], 'hasil' => $data['hasil']])),
                Action::make('daftarUlang')->label('Daftar ulang')->icon(Heroicon::OutlinedAcademicCap)->color('primary')
                    ->visible(fn (SpmbPendaftar $r): bool => Aksi::bisa('spmb.daftar_ulang') && $r->status === StatusPendaftar::Diterima)
                    ->modalDescription(fn (SpmbPendaftar $r): string => "Mengonversi {$r->nama} menjadi ".mb_strtolower(istilah('santri')).' aktif: data induk, '.mb_strtolower(istilah('wali')).', akun portal (tautan atur sandi dikirim ke WhatsApp), kelas/kamar awal, dan tagihan daftar ulang bila diatur.')
                    ->schema(fn (SpmbPendaftar $r): array => [
                        TextInput::make('nis')->label('NIS')->placeholder('otomatis')->maxLength(30),
                        Select::make('kelas_id')->label('Kelas awal')->options(fn (): array => Pilihan::kelas($r->unit_id))->searchable(),
                        Select::make('kamar_id')->label('Kamar awal')->searchable()->visible($r->tipe_asrama === 'mukim')
                            ->options(fn (): array => Kamar::query()->where('is_aktif', true)->whereHas('gedung', fn (Builder $q) => $q->where(fn (Builder $w) => $w->whereNull('jk')->orWhere('jk', $r->jk->value)))
                                ->orderBy('nama')->pluck('nama', 'id')->all()),
                        Toggle::make('buat_akun')->label('Buat akun portal & kirim tautan atur sandi')->default(true),
                    ])
                    ->action(fn (array $data, SpmbPendaftar $r) => Aksi::modal(app(DaftarUlangSpmb::class), [...Aksi::polos([
                        'nis' => $data['nis'] ?? null, 'kelas_id' => isset($data['kelas_id']) ? (int) $data['kelas_id'] : null,
                        'kamar_id' => isset($data['kamar_id']) ? (int) $data['kamar_id'] : null,
                    ]), 'spmb_pendaftar_id' => $r->id, 'buat_akun' => (bool) ($data['buat_akun'] ?? true)])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageSpmbPendaftar::route('/')];
    }
}
