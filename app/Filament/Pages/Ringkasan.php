<?php

namespace App\Filament\Pages;

use App\Actions\Mutu\PerbaruiRaporPondok;
use App\Agent\Actor;
use App\Checkers\HasilKerja;
use App\Checkers\PenandaKerja;
use App\Filament\Pages\Agent\AntreanPersetujuanAgent;
use App\Filament\Pages\Mutu\KesiapanData;
use App\Filament\Pages\Mutu\RaporPondokPage;
use App\Filament\Support\Aksi;
use App\Models\AgentAksi;
use App\Models\TahunAjaran;
use App\Models\User;
use App\Mutu\HasilRapor;
use App\Mutu\KonteksRapor;
use App\Mutu\RaporPondok;
use App\Queries\Dasbor\RingkasanDasbor;
use App\Queries\IdentitasPondok;
use App\Support\Peran;
use App\Support\Tur\RegistriTur;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Dashboard;
use Filament\Support\Icons\Heroicon;

/**
 * Dasbor "Ringkasan" per peran (SPEC §8.1, D-106). Isi dijaga izin:
 * - semua pengguna: sapaan, Akses Cepat, "Yang Perlu Anda Kerjakan" (mesin penanda kerja, §8.3);
 * - pemegang mutu.view: Skor Kesehatan Pondok + 8 kartu bidang + tombol Perbarui (Action yang sama dengan Rapor Pondok);
 * - staf seunit: kartu angka, grafik kehadiran 14 hari, antrean kerja, survei berjalan;
 * - peran operasional (ustadz, wali kelas, musyrif, bendahara): ringkasan sesuai tugasnya.
 *
 * Tampilan UI v2 (SPEC v1.3 §15A.5, D-113): desktop = sapaan di kanvas terang + bento putih;
 * HP = header gelap melengkung (sapaan, pil peran, skor) + Akses Cepat 4×2 + kartu sorotan.
 * Seluruh angka dibaca dari cache 5 menit per pengguna (RingkasanDasbor, PenandaKerja, RaporPondok).
 */
class Ringkasan extends Dashboard
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHome;

    protected static ?string $title = 'Ringkasan';

    protected static ?string $navigationLabel = 'Ringkasan';

    protected string $view = 'filament.pages.ringkasan';

    public function getWidgets(): array
    {
        return [];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('muatUlang')->label('Muat ulang')->icon(Heroicon::OutlinedArrowPath)->color('gray')
                ->tooltip('Angka di dasbor disimpan sementara 5 menit. Tekan untuk menghitung sekarang.')
                ->action(function (): void {
                    $user = auth()->user();
                    if ($user instanceof User) {
                        RingkasanDasbor::lupakan($user);
                    }
                }),
        ];
    }

    /** Tombol "Perbarui skor" di kartu Skor Kesehatan & header HP: logika sama persis dengan aksi Perbarui di Rapor Pondok. */
    public function perbaruiSkorAction(): Action
    {
        return Action::make('perbaruiSkor')->label('Perbarui skor')->icon(Heroicon::OutlinedArrowPath)
            ->visible(fn (): bool => RaporPondokPage::canAccess())
            ->extraAttributes(['class' => 'nq-pil-perbarui'])
            ->action(fn () => Aksi::jalankanAtauBeritahu(app(PerbaruiRaporPondok::class), []));
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        /** @var User $user */
        $user = auth()->user();
        $actor = Actor::fromUser($user);
        $kerja = app(PenandaKerja::class)->untuk($actor);
        $rapor = $user->can('mutu.view') ? app(RaporPondok::class)->hasil(KonteksRapor::untuk($actor)) : null;

        return [
            'data' => app(RingkasanDasbor::class)->untuk($user),
            'kerja' => $kerja,
            'adaKerja' => array_filter($kerja, fn (HasilKerja $h): bool => $h->adaPekerjaan()),
            'lampuKerja' => PenandaKerja::lampuRingkas($kerja),
            'rapor' => $rapor,
            'urlRapor' => $rapor instanceof HasilRapor ? RaporPondokPage::getUrl() : null,
            'urlKesiapan' => $rapor instanceof HasilRapor ? KesiapanData::getUrl() : null,
            'sapaan' => $this->sapaan($user),
            'agent' => $this->agentMenunggu($actor),
            'tawaranTur' => RegistriTur::perluDitawarkan($user, 'admin'),
            // Pemegang pengaturan.update sudah melihat banner di semua halaman (render hook); pemegang view-saja melihatnya di sini.
            'identitasKurang' => $user->can('pengaturan.view') && ! $user->can('pengaturan.update') ? app(IdentitasPondok::class)->belumLengkap() : [],
        ];
    }

    /**
     * Kartu "Persetujuan AI Agent" (Fase 12): hanya untuk pemegang agent.setujui; jumlah + 3 pengajuan teratas.
     *
     * @return array{jumlah: int, teratas: list<AgentAksi>, url: string}|null
     */
    private function agentMenunggu(Actor $actor): ?array
    {
        if (! $actor->can('agent.setujui') || ! AntreanPersetujuanAgent::canAccess()) {
            return null;
        }

        $kueri = AgentAksi::query()->with('token')->dapatDiputuskan($actor);

        return [
            'jumlah' => (clone $kueri)->count(),
            'teratas' => $kueri->orderBy('kedaluwarsa_pada')->limit(3)->get()->all(),
            'url' => AntreanPersetujuanAgent::getUrl(),
        ];
    }

    /**
     * Data tampilan sapaan (bukan logika bisnis): nama, peran (label dari pengaturan), avatar, pondok, tanggal, tahun ajaran.
     *
     * @return array{nama: string, peran: ?string, avatar: string, pondok: string, tanggal: string, tahunAjaran: ?string}
     */
    private function sapaan(User $user): array
    {
        $slug = $user->getRoleNames()->first();

        $unit = $user->units->first()?->getKey();
        $ta = TahunAjaran::query()->where('is_aktif', true)
            ->when($unit !== null, fn ($q) => $q->orderByRaw('unit_id = ? desc', [$unit]))
            ->orderBy('id')
            ->value('nama');

        return [
            'nama' => (string) $user->name,
            'peran' => is_string($slug) ? Peran::label($slug) : null,
            'avatar' => filament()->getUserAvatarUrl($user),
            'pondok' => (string) pengaturan('pondok.nama', config('app.name')),
            'tanggal' => now()->translatedFormat('l, j F Y'),
            'tahunAjaran' => is_string($ta) ? $ta : null,
        ];
    }
}
