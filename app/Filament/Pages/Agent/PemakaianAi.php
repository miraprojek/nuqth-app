<?php

namespace App\Filament\Pages\Agent;

use App\Actions\Ai\UbahPengaturanAi;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Queries\Ai\RingkasanPemakaianAi;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * Pemakaian & Pengaturan AI (Fase 12, D-128): KPI bento (panggilan, token, biaya Rp, sisa anggaran), rincian per fitur &
 * penyedia, status sirkuit; tombol "Ubah pengaturan" (UbahPengaturanAi, R3) untuk pemegang ai.atur. Kunci API tidak tampil.
 */
class PemakaianAi extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sistem;

    protected static ?string $navigationLabel = 'Pemakaian & Pengaturan AI';

    protected static ?string $title = 'Pemakaian & Pengaturan AI';

    protected static ?string $slug = 'agent/pemakaian-ai';

    protected static ?int $navigationSort = 13;

    protected string $view = 'filament.pages.agent.pemakaian-ai';

    public static function canAccess(): bool
    {
        return Aksi::bisa('ai.pantau') || Aksi::bisa('ai.atur');
    }

    public function getSubheading(): string
    {
        return 'Biaya adalah estimasi rupiah dari tarif per model. Kunci API penyedia hanya diatur di berkas .env server.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('atur')->label('Ubah pengaturan')->icon(Heroicon::OutlinedAdjustmentsHorizontal)
                ->visible(fn (): bool => Aksi::bisa('ai.atur'))
                ->modalHeading('Pengaturan AI')
                ->modalWidth('2xl')
                ->fillForm(fn (): array => [
                    'urutan_penyedia' => (string) pengaturan('ai.urutan_penyedia', ''),
                    'tutor_aktif' => (bool) pengaturan('ai.tutor_aktif', true),
                    'pemandu_aktif' => (bool) pengaturan('ai.pemandu_aktif', true),
                    'esai_aktif' => (bool) pengaturan('ai.esai_aktif', false),
                    'kuota_esai_harian' => (int) pengaturan('ai.kuota_esai_harian', 200),
                    'kuota_tutor_harian' => (int) pengaturan('ai.kuota_tutor_harian', 20),
                    'kuota_pemandu_harian' => (int) pengaturan('ai.kuota_pemandu_harian', 30),
                    'kuota_bantuan_harian' => (int) pengaturan('ai.kuota_bantuan_harian', 0),
                    'anggaran_bulanan' => (int) pengaturan('ai.anggaran_bulanan', 0),
                    'batas_per_menit' => (int) pengaturan('ai.batas_per_menit', 10),
                ])
                ->schema([
                    TextInput::make('urutan_penyedia')->label('Urutan penyedia (utama, lalu ≤ 3 cadangan)')
                        ->placeholder('groq,openai,gemini')->helperText('Pisahkan dengan koma. Kosong = AI_URUTAN di .env. Pilihan: '.implode(', ', array_keys((array) config('nuqth_ai.penyedia')))),
                    Grid::make(2)->schema([
                        Toggle::make('tutor_aktif')->label('AI Tutor aktif'),
                        Toggle::make('pemandu_aktif')->label('Pemandu AI aktif'),
                        Toggle::make('esai_aktif')->label('Saran skor esai CBT aktif')->helperText('Soal, rubrik, dan jawaban dikirim tanpa nama.'),
                        TextInput::make('kuota_esai_harian')->label('Kuota saran esai / guru / hari')->numeric()->minValue(0)->maxValue(2000)->helperText('0 = tanpa batas'),
                        TextInput::make('kuota_tutor_harian')->label('Kuota AI Tutor / '.mb_strtolower(istilah('santri')).' / hari')->numeric()->minValue(0)->maxValue(500)->helperText('0 = tanpa batas'),
                        TextInput::make('kuota_pemandu_harian')->label('Kuota Pemandu / pengguna / hari')->numeric()->minValue(0)->maxValue(500),
                        TextInput::make('kuota_bantuan_harian')->label('Kuota Pusat Bantuan / pelapor / hari')->numeric()->minValue(0)->maxValue(500),
                        TextInput::make('batas_per_menit')->label('Batas per menit per pengguna')->numeric()->minValue(1)->maxValue(120),
                        TextInput::make('anggaran_bulanan')->label('Anggaran bulanan (Rp)')->numeric()->minValue(0)->prefix('Rp')->helperText('0 = tanpa batas'),
                    ]),
                ])
                ->action(fn (array $data) => Aksi::modal(app(UbahPengaturanAi::class), [
                    ...$data,
                    'urutan_penyedia' => (string) ($data['urutan_penyedia'] ?? ''),
                    'tutor_aktif' => (bool) ($data['tutor_aktif'] ?? false),
                    'pemandu_aktif' => (bool) ($data['pemandu_aktif'] ?? false),
                    'esai_aktif' => (bool) ($data['esai_aktif'] ?? false),
                ])),
        ];
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        return ['r' => app(RingkasanPemakaianAi::class)->hitung()];
    }
}
