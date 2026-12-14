<?php

namespace App\Filament\Resources\KomponenNilai\Pages;

use App\Actions\Akademik\BuatKomponenNilai;
use App\Filament\Resources\KomponenNilai\KomponenNilaiResource;
use App\Filament\Support\Aksi;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;

class CreateKomponenNilai extends CreateRecord
{
    protected static string $resource = KomponenNilaiResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        return Aksi::jalankan(app(BuatKomponenNilai::class), self::normal($data))->subject ?? throw new Halt;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function normal(array $data): array
    {
        $data['berlaku_untuk'] = array_values(array_map(fn (mixed $v): string => $v instanceof \BackedEnum ? (string) $v->value : (string) $v, (array) ($data['berlaku_untuk'] ?? [])));
        $data['berlaku_untuk'] = $data['berlaku_untuk'] === [] ? null : $data['berlaku_untuk'];
        $data['is_aktif'] = (bool) ($data['is_aktif'] ?? true);

        return $data;
    }
}
