<?php

namespace App\Filament\Pages\Agent;

use App\Actions\Agent\PutuskanAksiAgent;
use App\Agent\Actor;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Models\AgentAksi;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Support\Arr;
use Livewire\Attributes\Url;
use Livewire\WithPagination;
use UnitEnum;

/**
 * Antrean Persetujuan Agent (Fase 12, D-127): aksi R2 yang diajukan AI agent menunggu keputusan manusia.
 * Kartu bento per aksi: lencana risiko, ringkasan, agent & penanggung jawab, alasan agent (teks tak tepercaya),
 * pratinjau dry-run, dampak (orang & rupiah), hitung mundur 72 jam. Setujui/Tolak → PutuskanAksiAgent (R3, manusia saja).
 */
class AntreanPersetujuanAgent extends Page
{
    use WithPagination;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInboxStack;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sistem;

    protected static ?string $navigationLabel = 'Persetujuan AI Agent';

    protected static ?string $title = 'Antrean Persetujuan AI Agent';

    protected static ?string $slug = 'agent/antrean';

    protected static ?int $navigationSort = 10;

    protected string $view = 'filament.pages.agent.antrean';

    #[Url]
    public string $tab = 'menunggu';

    /** Disorot dari tautan notifikasi `?aksi=ID`. */
    #[Url]
    public ?int $aksi = null;

    public static function canAccess(): bool
    {
        return Aksi::bisa('agent.view') || Aksi::bisa('agent.setujui');
    }

    public function getSubheading(): string
    {
        return 'AI agent tidak pernah menjalankan tindakan berisiko (R2) sendiri. Tinjau pratinjau & dampaknya, lalu setujui atau tolak. Pengajuan kedaluwarsa setelah '.AgentAksi::MASA_TUNGGU_JAM.' jam.';
    }

    public static function jumlahMenunggu(): int
    {
        $user = auth()->user();

        return $user instanceof User ? once(fn (): int => AgentAksi::query()->dapatDiputuskan(Actor::fromUser($user))->count()) : 0;
    }

    public static function getNavigationBadge(): ?string
    {
        $n = self::jumlahMenunggu();

        return $n > 0 ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Aksi AI agent menunggu persetujuan Anda';
    }

    public function pilihTab(string $tab): void
    {
        $this->tab = in_array($tab, ['menunggu', 'riwayat'], true) ? $tab : 'menunggu';
        $this->resetPage();
    }

    public function setujuiAction(): Action
    {
        return Action::make('setujui')->label('Setujui & jalankan')->icon(Heroicon::OutlinedCheck)->color('primary')
            ->requiresConfirmation()
            ->modalHeading(fn (array $arguments): string => 'Setujui: '.(AgentAksi::query()->find($arguments['aksi'] ?? 0)->ringkasan ?? 'aksi agent'))
            ->modalDescription('Tindakan dijalankan sekarang atas nama token agent, divalidasi ulang, dan dicatat di audit log bersama nama Anda sebagai penyetuju.')
            ->modalSubmitActionLabel('Setujui & jalankan')
            ->action(fn (array $arguments) => Aksi::jalankanAtauBeritahu(app(PutuskanAksiAgent::class), ['agent_aksi_id' => (int) ($arguments['aksi'] ?? 0), 'keputusan' => 'setuju']));
    }

    public function tolakAction(): Action
    {
        return Action::make('tolak')->label('Tolak')->icon(Heroicon::OutlinedXMark)->color('danger')->outlined()
            ->modalHeading('Tolak pengajuan agent')
            ->modalDescription('Agent akan menerima status ditolak beserta catatan Anda.')
            ->schema([Textarea::make('catatan')->label('Alasan penolakan')->required()->maxLength(1000)->rows(3)])
            ->modalSubmitActionLabel('Tolak pengajuan')
            ->action(fn (array $arguments, array $data) => Aksi::jalankanAtauBeritahu(app(PutuskanAksiAgent::class),
                ['agent_aksi_id' => (int) ($arguments['aksi'] ?? 0), 'keputusan' => 'tolak', 'catatan' => (string) $data['catatan']]));
    }

    /**
     * Baris pratinjau dry-run yang ringkas (kunci bertitik → nilai), maks. 24 baris.
     *
     * @return array<string, string>
     */
    public static function barisPratinjau(AgentAksi $a): array
    {
        $data = is_array($a->pratinjau['data'] ?? null) ? $a->pratinjau['data'] : [];
        $baris = [];

        foreach (Arr::dot($data) as $k => $v) {
            if (count($baris) >= 24) {
                break;
            }
            $baris[(string) $k] = is_scalar($v) || $v === null ? (string) json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '…';
            $baris[(string) $k] = trim($baris[(string) $k], '"');
        }

        return $baris;
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        /** @var User $user */
        $user = auth()->user();
        $actor = Actor::fromUser($user);
        $bolehPutus = $actor->can('agent.setujui');

        $menunggu = AgentAksi::query()->with(['token.penanggungJawab'])
            ->when($bolehPutus, fn ($q) => $q->dapatDiputuskan($actor), fn ($q) => $q->menunggu())
            ->orderBy('kedaluwarsa_pada');

        /** @var Paginator<int, AgentAksi> $daftar */
        $daftar = $this->tab === 'riwayat'
            ? AgentAksi::query()->with(['token.penanggungJawab', 'pemutus'])->where(fn ($q) => $q->where('status', '!=', AgentAksi::MENUNGGU)->orWhere('kedaluwarsa_pada', '<=', now()))
                ->latest('id')->simplePaginate(12)
            : $menunggu->simplePaginate(12);

        return [
            'daftar' => $daftar,
            'jumlahMenunggu' => (clone $menunggu)->count(),
            'bolehPutus' => $bolehPutus,
        ];
    }
}
