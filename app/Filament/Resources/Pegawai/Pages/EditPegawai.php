<?php

namespace App\Filament\Resources\Pegawai\Pages;

use App\Actions\Kepegawaian\UbahPegawai;
use App\Filament\Resources\Pegawai\PegawaiResource;
use App\Filament\Support\Aksi;
use App\Models\Pegawai;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

class EditPegawai extends EditRecord
{
    protected static string $resource = PegawaiResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var Pegawai $pegawai */
        $pegawai = $this->getRecord();
        $data['name'] = $pegawai->user->name;
        $data['email'] = $pegawai->user->email;
        $data['phone'] = $pegawai->user->phone;

        if (PegawaiResource::bolehRahasia()) {
            $data['nik'] = $pegawai->nik;
            $data['rekening'] = $pegawai->rekening ?? ['bank' => null, 'nomor' => null, 'atas_nama' => null];
        }

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $hasil = Aksi::jalankan(app(UbahPegawai::class), [
            'pegawai_id' => $record->getKey(),
            ...self::rapikanRahasia(Arr::except($data, ['email', 'jenis'])),
        ]);

        if (! $hasil->isOk()) {
            throw new Halt;
        }

        return $record->refresh();
    }

    /**
     * Rekening yang semua kolomnya kosong dikirim sebagai null.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function rapikanRahasia(array $data): array
    {
        if (array_key_exists('rekening', $data) && is_array($data['rekening'])
            && array_filter($data['rekening'], fn (mixed $v): bool => filled($v)) === []) {
            $data['rekening'] = null;
        }

        return $data;
    }
}
