<?php

namespace App\Actions\Kinerja;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusAdministrasi;
use App\Kinerja\ButirAdministrasi;
use App\Kinerja\PegawaiAktor;
use App\Kinerja\TahunAjaranPegawai;
use App\Models\AdministrasiUstadz;
use App\Models\Pegawai;
use Illuminate\Validation\ValidationException;

/**
 * Ustadz mengisi checklist administrasi semester aktif (perangkat ajar): tautan atau berkas. Mengisi ulang butir
 * yang ditolak/diverifikasi mengembalikannya ke "Diunggah" untuk diperiksa lagi (SPEC §6.8). R1.
 */
final class IsiAdministrasiUstadz extends Action
{
    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Isi checklist administrasi';
    }

    public function permission(): string
    {
        return 'kinerja.mandiri';
    }

    public function rules(array $input): array
    {
        return [
            'butir' => ['required', 'in:'.implode(',', ButirAdministrasi::kunci())],
            'tautan' => ['nullable', 'url', 'max:255', 'required_without:berkas'],
            'berkas' => ['nullable', 'string', 'max:255', 'required_without:tautan'],
            'catatan' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $pegawaiId = PegawaiAktor::id($actor);
        if ($pegawaiId === null) {
            return ActionResult::rejected('Akun Anda belum terhubung dengan data pegawai.');
        }
        $pegawai = Pegawai::query()->withoutGlobalScopes()->findOrFail($pegawaiId);
        $ta = TahunAjaranPegawai::aktif($pegawai) ?? throw ValidationException::withMessages(['butir' => 'Belum ada tahun ajaran aktif.']);

        $kunci = ['pegawai_id' => $pegawai->id, 'tahun_ajaran_id' => $ta->id, 'semester' => $ta->semester_aktif->value, 'butir' => $input['butir']];
        $baris = AdministrasiUstadz::query()->firstOrNew($kunci);
        $before = $baris->exists ? ['status' => $baris->status->value, 'tautan' => $baris->tautan, 'berkas' => $baris->berkas] : [];
        $baris->fill([
            'tautan' => $input['tautan'] ?? null, 'berkas' => $input['berkas'] ?? null, 'catatan' => $input['catatan'] ?? null,
            'status' => StatusAdministrasi::Diunggah, 'diverifikasi_oleh' => null, 'diverifikasi_pada' => null,
        ])->save();

        return ActionResult::ok(data: ['id' => $baris->id], subject: $baris, before: $before, after: ['status' => 'diunggah', 'butir' => $input['butir']],
            message: ButirAdministrasi::DAFTAR[$input['butir']].' terkirim untuk diverifikasi.');
    }
}
