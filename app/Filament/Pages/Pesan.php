<?php

namespace App\Filament\Pages;

use App\Actions\Komunikasi\Pesan\BuatGrupKelas;
use App\Actions\Komunikasi\Pesan\KirimPesan;
use App\Actions\Komunikasi\Pesan\LaporkanPesan;
use App\Actions\Komunikasi\Pesan\MulaiPercakapan;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Models\Pesan as ModelPesan;
use App\Models\PesanAnggota;
use App\Models\PesanThread;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * Pesan internal (SPEC §6.12): percakapan 1-1 dan grup kelas, aturan jam kirim, lapor pesan ke moderator.
 * Semua penulisan lewat Action (KirimPesan, MulaiPercakapan, BuatGrupKelas, LaporkanPesan).
 */
class Pesan extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftRight;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sdm;

    protected static ?string $navigationLabel = 'Pesan';

    protected static ?string $title = 'Pesan';

    protected static ?string $slug = 'layanan/pesan';

    protected static ?int $navigationSort = 69;

    protected string $view = 'filament.pages.layanan.pesan';

    #[Url(as: 'percakapan')]
    public ?int $threadId = null;

    public string $isi = '';

    public static function canAccess(): bool
    {
        return Aksi::bisa('pesan.kirim') || Aksi::bisa('pesan.grup');
    }

    public static function getNavigationBadge(): ?string
    {
        $n = self::belumDibaca();

        return $n > 0 ? (string) $n : null;
    }

    private static function belumDibaca(): int
    {
        $uid = auth()->id();
        if ($uid === null) {
            return 0;
        }

        return PesanAnggota::query()->where('pesan_anggota.user_id', $uid)
            ->join('pesan_thread', 'pesan_thread.id', '=', 'pesan_anggota.pesan_thread_id')
            ->where(fn ($q) => $q->whereNull('pesan_anggota.terakhir_dibaca')->orWhereColumn('pesan_thread.terakhir_pada', '>', 'pesan_anggota.terakhir_dibaca'))
            ->whereExists(fn ($q) => $q->from('pesan')->whereColumn('pesan.pesan_thread_id', 'pesan_anggota.pesan_thread_id'))
            ->count();
    }

    public function mount(): void
    {
        if ($this->threadId !== null && ! $this->anggota($this->threadId)) {
            $this->threadId = null;
        }
        $this->tandaiDibaca();
    }

    private function anggota(int $threadId): bool
    {
        return PesanAnggota::query()->where('pesan_thread_id', $threadId)->where('user_id', auth()->id())->exists();
    }

    public function pilih(int $id): void
    {
        if ($this->anggota($id)) {
            $this->threadId = $id;
            $this->isi = '';
            $this->tandaiDibaca();
        }
    }

    /** Penanda baca (R0, bukan data bisnis): hanya untuk lencana "belum dibaca". */
    private function tandaiDibaca(): void
    {
        if ($this->threadId !== null) {
            PesanAnggota::query()->where('pesan_thread_id', $this->threadId)->where('user_id', auth()->id())->update(['terakhir_dibaca' => now()]);
        }
    }

    public function kirim(): void
    {
        if ($this->threadId === null || trim($this->isi) === '') {
            return;
        }
        if (Aksi::jalankanAtauBeritahu(app(KirimPesan::class), ['pesan_thread_id' => $this->threadId, 'isi' => $this->isi]) !== null) {
            $this->isi = '';
        }
    }

    public function laporAction(): Action
    {
        return Action::make('lapor')->label('Laporkan')->icon(Heroicon::OutlinedFlag)->color('gray')->size('xs')->link()
            ->modalHeading('Laporkan pesan')->modalDescription('Moderator akan meninjau pesan ini. Identitas pelapor tidak ditampilkan ke pengirim.')
            ->schema([Textarea::make('alasan')->label('Alasan')->required()->maxLength(255)])
            ->action(fn (array $data, array $arguments) => Aksi::modal(app(LaporkanPesan::class), ['pesan_id' => (int) $arguments['pesan'], 'alasan' => $data['alasan']], 'Laporan terkirim'));
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('baru')->label('Percakapan baru')->icon(Heroicon::OutlinedPlus)->visible(fn (): bool => Aksi::bisa('pesan.kirim'))
                ->schema([Pilihan::pengguna('user_id', 'Kepada')->required()])
                ->action(function (array $data): void {
                    $r = Aksi::modal(app(MulaiPercakapan::class), ['user_id' => (int) $data['user_id']]);
                    $this->pilih((int) ($r->data['id'] ?? 0));
                }),
            Action::make('grup')->label('Grup kelas')->icon(Heroicon::OutlinedUserGroup)->color('gray')->visible(fn (): bool => Aksi::bisa('pesan.grup'))
                ->modalDescription('Anggota: wali kelas, ustadz pengampu, dan wali '.istilah('santri').' kelas tersebut. Hanya pengelola yang dapat menulis.')
                ->schema([
                    Select::make('kelas_id')->label('Kelas')->options(fn (): array => Pilihan::kelas())->searchable()->required(),
                    TextInput::make('judul')->label('Nama grup')->maxLength(150),
                ])
                ->action(function (array $data): void {
                    $r = Aksi::modal(app(BuatGrupKelas::class), Aksi::polos($data));
                    $this->pilih((int) ($r->data['id'] ?? 0));
                }),
        ];
    }

    /** @return Collection<int, PesanThread> */
    private function daftar(): Collection
    {
        $uid = auth()->id();

        return PesanThread::query()
            ->whereHas('anggota', fn ($q) => $q->where('user_id', $uid))
            ->with(['anggota.user', 'pesan' => fn ($q) => $q->latest('id')->limit(1)])
            ->orderByDesc('terakhir_pada')->orderByDesc('id')->limit(100)->get();
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $uid = (int) auth()->id();
        $daftar = $this->daftar();
        $aktif = $this->threadId !== null ? $daftar->firstWhere('id', $this->threadId) : null;

        return [
            'uid' => $uid,
            'daftar' => $daftar,
            'aktif' => $aktif,
            'pesan' => $aktif === null ? collect() : ModelPesan::query()->where('pesan_thread_id', $aktif->id)->with('pengirim')->latest('id')->limit(100)->get()->reverse()->values(),
            'bisaTulis' => $aktif !== null && (! $aktif->dikunci || Aksi::bisa('pesan.moderasi') || $aktif->anggota->firstWhere('user_id', $uid)?->peran === 'pengelola'),
            'jamKirim' => pengaturan('pesan.jam_kirim_mulai', '05:00').'–'.pengaturan('pesan.jam_kirim_selesai', '21:00'),
        ];
    }

    public static function judulThread(PesanThread $t, int $uid): string
    {
        if ($t->jenis !== 'pribadi') {
            return (string) ($t->judul ?? 'Grup');
        }

        return (string) ($t->anggota->firstWhere('user_id', '!=', $uid)?->user->name ?? 'Percakapan');
    }
}
