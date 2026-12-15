<?php

namespace App\Filament\Resources\Ujian\Pages;

use App\Actions\Akademik\Ujian\BuatUjian;
use App\Filament\Resources\Ujian\UjianResource;
use App\Filament\Support\Aksi;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;

class CreateUjian extends CreateRecord
{
    protected static string $resource = UjianResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        return Aksi::jalankan(app(BuatUjian::class), self::normal($data))->subject ?? throw new Halt;
    }

    protected function getRedirectUrl(): string
    {
        return UjianResource::getUrl('index');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function normal(array $data): array
    {
        $data = Aksi::polos($data);

        foreach (['acak_soal', 'acak_opsi', 'tampilkan_nilai'] as $k) {
            $data[$k] = (bool) ($data[$k] ?? false);
        }

        $data['kelas_ids'] = array_values(array_map('intval', (array) ($data['kelas_ids'] ?? [])));
        $data['soal'] = array_values(array_map(fn (array $s): array => ['soal_id' => (int) $s['soal_id'], 'bobot' => (int) ($s['bobot'] ?? 1)], (array) ($data['soal'] ?? [])));

        return $data;
    }
}
