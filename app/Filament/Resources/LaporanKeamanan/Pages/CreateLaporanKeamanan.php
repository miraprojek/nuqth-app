<?php

namespace App\Filament\Resources\LaporanKeamanan\Pages;

use App\Actions\Absensi\LaporKeamananKelas;
use App\Filament\Resources\LaporanKeamanan\LaporanKeamananResource;
use App\Filament\Support\Aksi;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class CreateLaporanKeamanan extends CreateRecord
{
    protected static string $resource = LaporanKeamananResource::class;

    protected static ?string $title = 'Laporan keamanan kelas';

    protected function handleRecordCreation(array $data): Model
    {
        $input = [
            'kelas_id' => $data['kelas_id'],
            'jadwal_id' => $data['jadwal_id'] ?? null,
            'tanggal' => substr((string) $data['tanggal'], 0, 10),
            'jam' => substr((string) $data['jam'], 0, 5),
            'catatan' => $data['catatan'] ?? null,
            'santri' => array_map(fn (mixed $id): array => ['santri_id' => (int) $id], $data['santri_ids'] ?? []),
        ];

        try {
            return Aksi::jalankan(app(LaporKeamananKelas::class), $input)->subject ?? throw new Halt;
        } catch (ValidationException $e) {
            // Galat per santri (santri.N.santri_id) ditampilkan di kolom pilihan santri.
            throw ValidationException::withMessages(collect($e->errors())
                ->mapToGroups(fn (array $pesan, string $kunci): array => [str_starts_with($kunci, 'data.santri') ? 'data.santri_ids' : $kunci => $pesan])
                ->map(fn ($g) => $g->flatten()->unique()->values()->all())->all());
        }
    }

    protected function getRedirectUrl(): string
    {
        return LaporanKeamananResource::getUrl();
    }
}
