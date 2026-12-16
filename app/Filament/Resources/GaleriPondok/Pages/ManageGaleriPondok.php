<?php

namespace App\Filament\Resources\GaleriPondok\Pages;

use App\Actions\Cms\UrutkanGaleri;
use App\Filament\Resources\GaleriPondok\GaleriPondokResource;
use App\Filament\Support\Aksi;
use Filament\Resources\Pages\ManageRecords;

class ManageGaleriPondok extends ManageRecords
{
    protected static string $resource = GaleriPondokResource::class;

    /**
     * Seret-lepas urutan lewat Action (bukan tulis langsung bawaan Filament), agar teraudit & cache publik dilupakan.
     *
     * @param  array<int|string>  $order
     */
    public function reorderTable(array $order, int|string|null $draggedRecordKey = null): void
    {
        if (! $this->getTable()->isReorderable()) {
            return;
        }

        Aksi::jalankanAtauBeritahu(app(UrutkanGaleri::class), ['urutan' => array_map('intval', array_values($order))]);
    }
}
