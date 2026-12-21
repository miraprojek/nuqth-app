<?php

namespace App\Actions\Akademik;

use App\Enums\Hari;
use App\Models\JamPelajaran;
use App\Models\Kelas;
use App\Models\MapelKelas;
use App\Models\Ruang;
use App\Queries\BentrokJadwal;
use App\Support\Akademik\KonteksRombel;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

trait AturanJadwal
{
    /** @return array<string, mixed> */
    protected function aturanJadwal(): array
    {
        return [
            'kelas_id' => ['required', 'integer', Rule::exists('kelas', 'id')->whereNull('deleted_at')],
            'mapel_kelas_id' => ['required', 'integer', Rule::exists('mapel_kelas', 'id')],
            'hari' => ['required', 'integer', Rule::enum(Hari::class)],
            'jam_pelajaran_id' => ['required', 'integer', Rule::exists('jam_pelajaran', 'id')->whereNull('deleted_at')],
            'ruang_id' => ['nullable', 'integer', Rule::exists('ruang', 'id')->whereNull('deleted_at')],
        ];
    }

    /**
     * Periksa konsistensi & bentrok; kembalikan data siap simpan (ruang default = ruang kelas).
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    protected function siapkanJadwal(BentrokJadwal $bentrok, array $input, ?int $kecualiId): array
    {
        $kelas = Kelas::query()->withoutGlobalScopes()->with('tahunAjaran')->findOrFail($input['kelas_id']);
        $mk = MapelKelas::query()->withoutGlobalScopes()->with(['mapel' => fn ($q) => $q->withoutGlobalScopes()])->findOrFail($input['mapel_kelas_id']);
        $jam = JamPelajaran::query()->withoutGlobalScopes()->findOrFail($input['jam_pelajaran_id']);

        if ($kelas->tahunAjaran->isDitutup()) {
            throw ValidationException::withMessages(['kelas_id' => 'Tahun ajaran kelas ini sudah ditutup.']);
        }

        if ($mk->kelas_id !== $kelas->id) {
            throw ValidationException::withMessages(['mapel_kelas_id' => 'Mapel tidak terdaftar di kelas ini.']);
        }

        KonteksRombel::pastikanMurni($kelas, $mk->mapel, 'mapel_kelas_id');
        KonteksRombel::pastikanTerjadwal($mk->mapel);

        if ($jam->unit_id !== $kelas->unit_id) {
            throw ValidationException::withMessages(['jam_pelajaran_id' => 'Jam pelajaran milik unit lain.']);
        }

        if ($jam->is_istirahat) {
            throw ValidationException::withMessages(['jam_pelajaran_id' => 'Jam istirahat tidak dapat diisi pelajaran.']);
        }

        $ruangId = array_key_exists('ruang_id', $input) && $input['ruang_id'] !== null ? (int) $input['ruang_id'] : $kelas->ruang_id;

        if ($ruangId !== null) {
            $ruang = Ruang::query()->withoutGlobalScopes()->findOrFail($ruangId);

            if ($ruang->unit_id !== null && $ruang->unit_id !== $kelas->unit_id) {
                throw ValidationException::withMessages(['ruang_id' => 'Ruang milik unit lain.']);
            }
        }

        $temuan = $bentrok->cari($kelas, (int) $input['hari'], $jam, $mk->pegawai_id, $ruangId, $kecualiId);

        if ($temuan !== []) {
            $kolom = ['kelas' => 'jam_pelajaran_id', 'ustadz' => 'mapel_kelas_id', 'ruang' => 'ruang_id', 'santri' => 'jam_pelajaran_id'];
            $pesan = [];

            foreach ($temuan as $b) {
                $pesan[$kolom[$b['jenis']]][] = $b['pesan'];
            }

            throw ValidationException::withMessages($pesan);
        }

        return [
            'kelas_id' => $kelas->id,
            'mapel_kelas_id' => $mk->id,
            'hari' => (int) $input['hari'],
            'jam_pelajaran_id' => $jam->id,
            'ruang_id' => $ruangId,
        ];
    }
}
