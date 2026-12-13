<?php

namespace App\Filament\Resources\Santri\Pages;

use App\Actions\Santri\BuatSantri;
use App\Filament\Resources\Santri\SantriResource;
use App\Filament\Support\Aksi;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;

class CreateSantri extends CreateRecord
{
    protected static string $resource = SantriResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        return Aksi::jalankan(app(BuatSantri::class), self::buangKosongRahasia($data))->subject ?? throw new Halt;
    }

    protected function getRedirectUrl(): string
    {
        return SantriResource::getUrl('view', ['record' => $this->getRecord()]);
    }

    /**
     * Kolom rahasia yang dikosongkan tidak perlu dikirim (mengirimnya butuh izin khusus).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function buangKosongRahasia(array $data): array
    {
        foreach (['nik', 'catatan_kesehatan_terbatas'] as $key) {
            if (array_key_exists($key, $data) && blank($data[$key])) {
                unset($data[$key]);
            }
        }

        return $data;
    }
}
