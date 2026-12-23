<?php

namespace App\Filament\Pages;

use App\Actions\Reward\AturPinPegawai;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Models\Pegawai;
use App\Models\PegawaiBelanja;
use App\Models\Penjualan;
use App\Models\PenjualanItem;
use App\Models\RewardPegawai;
use App\Models\SaldoPegawaiMutasi;
use App\Support\FeatureFlags;
use App\Support\Keuangan\SaldoPegawai;
use App\Support\Koperasi\PinBelanja;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/** Saldo belanja milik pegawai yang sedang masuk (D-216, D-217): reward, belanja, dan PIN. Selalu dari akun sendiri; tidak ada parameter pegawai. */
class SaldoSaya extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedWallet;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sdm;

    protected static ?string $navigationLabel = 'Saldo Saya';

    protected static ?string $title = 'Saldo Saya';

    protected static ?string $slug = 'saldo-saya';

    protected static ?int $navigationSort = 81;

    protected string $view = 'filament.pages.keuangan.saldo-saya';

    private const RIWAYAT = 50;

    public static function canAccess(): bool
    {
        return app(FeatureFlags::class)->enabled('koperasi') && self::pegawai() !== null;
    }

    public function getSubheading(): string
    {
        return 'Reward yang bisa dibelanjakan di koperasi dengan kartu dan PIN.';
    }

    protected function getHeaderActions(): array
    {
        $pin = fn (string $nama, string $label): TextInput => TextInput::make($nama)->label($label)->password()->revealable()->required()->rule('digits:6')
            ->extraInputAttributes(['inputmode' => 'numeric', 'maxlength' => 6, 'autocomplete' => 'off']);

        return [
            Action::make('pin')->label(fn (): string => $this->statusPin() === 'belum' ? 'Pasang PIN' : 'Ganti PIN')->icon(Heroicon::OutlinedLockClosed)
                ->modalWidth('md')->modalHeading('PIN belanja')->modalDescription('Enam angka. Kasir tidak pernah boleh menanyakannya; ketik sendiri saat membayar.')
                ->schema([$pin('pin_baru', 'PIN baru'), $pin('pin_baru_confirmation', 'Ulangi PIN baru')->same('pin_baru')])
                ->modalSubmitActionLabel('Simpan PIN')
                ->action(fn (array $data) => Aksi::modal(app(AturPinPegawai::class), $data)),
        ];
    }

    private static function pegawai(): ?Pegawai
    {
        return auth()->id() === null ? null : Pegawai::query()->withoutGlobalScopes(['unit'])->where('user_id', auth()->id())->where('is_aktif', true)->first();
    }

    /** @return 'belum'|'aktif'|'terkunci' */
    private function statusPin(): string
    {
        return PinBelanja::status(PegawaiBelanja::query()->where('pegawai_id', self::pegawai()?->id)->first());
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $id = (int) self::pegawai()?->id;
        $mutasi = SaldoPegawaiMutasi::query()->where('pegawai_id', $id)->latest('id')->limit(self::RIWAYAT)->get();
        $ref = fn (string $tipe): array => $mutasi->where('referensi_type', $tipe)->pluck('referensi_id')->all();
        $reward = RewardPegawai::query()->withoutGlobalScopes(['unit'])->findMany($ref('reward_pegawai'))->keyBy('id');
        $jual = Penjualan::query()->withoutGlobalScopes()->with('item')->findMany($ref('penjualan'))->keyBy('id');

        return [
            'saldo' => SaldoPegawai::saldo($id), 'pin' => $this->statusPin(),
            'riwayat' => $mutasi->map(fn (SaldoPegawaiMutasi $m): array => [
                'tanggal' => $m->tanggal->translatedFormat('j M Y'), 'jumlah' => $m->jumlah, 'saldo' => $m->saldo_setelah,
                'judul' => match (true) {
                    $m->jenis === 'reward' => 'Reward', $m->jenis === 'belanja' => 'Belanja koperasi',
                    $m->jumlah > 0 => 'Pengembalian belanja', default => 'Reward dibatalkan',
                },
                'rinci' => $m->referensi_type === 'reward_pegawai' ? (string) $reward->get($m->referensi_id)?->alasan
                    : (string) $jual->get($m->referensi_id)?->item->map(fn (PenjualanItem $i): string => "{$i->nama} × {$i->qty}")->implode(', '),
            ])->all(),
        ];
    }
}
