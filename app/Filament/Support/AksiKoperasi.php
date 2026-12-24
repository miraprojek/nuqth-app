<?php

namespace App\Filament\Support;

use App\Models\KoperasiOpname;
use App\Models\KoperasiPo;
use App\Models\KoperasiShift;
use App\Models\KoperasiShu;
use App\Support\Koperasi\DokumenKoperasi;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Icons\Heroicon;

/** Tombol cetak PDF ber-QR dan ekspor Excel di layar shift, pesanan, dan opname (D-211). */
final class AksiKoperasi
{
    public static function cetak(string $jenis): Action
    {
        return Action::make('cetak')->label('Cetak PDF')->icon(Heroicon::OutlinedPrinter)->color('gray')
            ->visible(fn (KoperasiShift|KoperasiPo|KoperasiOpname|KoperasiShu $record): bool => DokumenKoperasi::siap($record) && Aksi::bisa(DokumenKoperasi::JENIS[$jenis]['izin']))
            ->url(fn (KoperasiShift|KoperasiPo|KoperasiOpname|KoperasiShu $record): string => route('filament.admin.koperasi.dokumen', ['jenis' => $jenis, 'id' => $record->getKey()]), shouldOpenInNewTab: true);
    }

    public static function ekspor(string $jenis, string $izin = 'koperasi.view'): Action
    {
        return Action::make('ekspor')->label('Ekspor Excel')->icon(Heroicon::OutlinedArrowDownTray)->color('gray')
            ->visible(fn (): bool => Aksi::bisa($izin))
            ->schema([
                DatePicker::make('dari')->label('Dari')->native(false)->displayFormat('d/m/Y')->default(today()->startOfMonth())->required(),
                DatePicker::make('sampai')->label('Sampai')->native(false)->displayFormat('d/m/Y')->default(today())->afterOrEqual('dari')->required(),
            ])
            ->modalSubmitActionLabel('Unduh')
            ->action(fn (array $data, ManageRecords $livewire) => $livewire->redirect(route('filament.admin.koperasi.ekspor', ['jenis' => $jenis, 'dari' => substr((string) $data['dari'], 0, 10), 'sampai' => substr((string) $data['sampai'], 0, 10)])));
    }
}
