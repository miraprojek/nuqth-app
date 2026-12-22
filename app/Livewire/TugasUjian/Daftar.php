<?php

namespace App\Livewire\TugasUjian;

use App\Actions\Ujian\CatatHadirPengawas;
use App\Queries\Ujian\TugasSaya;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Daftar tugas ujian milik pengguna di HP (Tahap 12C-2, D-151): check-in pengawas dan pintu ke Mode Pengawas.
 */
#[Layout('layouts.tugas')]
#[Title('Tugas Ujian')]
final class Daftar extends Component
{
    use JalankanAksi;

    public function hadir(int $id): void
    {
        $this->aksi(app(CatatHadirPengawas::class), ['ujian_sesi_pengawas_id' => $id]);
    }

    public function render(): View
    {
        $user = auth()->user();
        $pegawai = $user?->pegawai;

        return view('livewire.tugas-ujian.daftar', [
            'pengawas' => $pegawai ? TugasSaya::pengawas($pegawai->id) : [],
            'penguji' => $user ? TugasSaya::penguji($user) : [],
            'nama' => $user?->name,
        ]);
    }
}
