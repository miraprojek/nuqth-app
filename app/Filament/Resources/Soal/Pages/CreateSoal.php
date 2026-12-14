<?php

namespace App\Filament\Resources\Soal\Pages;

use App\Actions\Akademik\Ujian\BuatSoal;
use App\Filament\Resources\Soal\SoalResource;
use App\Filament\Support\Aksi;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;

class CreateSoal extends CreateRecord
{
    protected static string $resource = SoalResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        return Aksi::jalankan(app(BuatSoal::class), self::normal($data))->subject ?? throw new Halt;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function normal(array $data): array
    {
        $data = Aksi::polos($data);
        $data['opsi'] = array_values(array_map(fn (array $o): array => [
            'teks' => (string) ($o['teks'] ?? ''),
            'pasangan' => $o['pasangan'] ?? null,
            'is_benar' => (bool) ($o['is_benar'] ?? false),
        ], (array) ($data['opsi'] ?? [])));
        $data['is_aktif'] = (bool) ($data['is_aktif'] ?? true);

        return $data;
    }
}
