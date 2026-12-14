<?php

namespace App\Filament\Resources\Konseling\Pages;

use App\Filament\Resources\Konseling\KonselingResource;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;

/** Daftar sesi konseling. Catatan rahasia hanya tampil setelah dibuka lewat Action R3 (tercatat di audit, D-068). */
class ManageKonseling extends ManageRecords
{
    protected static string $resource = KonselingResource::class;

    /** @var array{id: int, topik: string, catatan: string, tindak_lanjut: string|null}|null */
    public ?array $catatanTerbuka = null;

    public function tutupCatatan(): void
    {
        $this->catatanTerbuka = null;
    }

    public function content(Schema $schema): Schema
    {
        $dasar = parent::content($schema);

        return $schema->components([
            View::make('filament.pages.pembinaan.catatan-konseling'),
            ...$dasar->getComponents(withHidden: true),
        ]);
    }
}
