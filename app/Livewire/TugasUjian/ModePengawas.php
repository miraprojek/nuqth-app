<?php

namespace App\Livewire\TugasUjian;

use App\Actions\Ujian\CatatHadirPengawas;
use App\Actions\Ujian\CatatInsiden;
use App\Actions\Ujian\FinalkanBeritaAcara;
use App\Actions\Ujian\SimpanBeritaAcara;
use App\Enums\JenisInsiden;
use App\Enums\TingkatInsiden;
use App\Models\UjianAmplop;
use App\Models\UjianInsiden;
use App\Models\UjianRuangSesi;
use App\Models\UjianSesiPengawas;
use App\Queries\Ujian\RosterRuang;
use App\Support\Ujian\AksesNaskah;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Mode Pengawas di HP, 375 px (Tahap 12C-2, D-151/D-155): daftar hadir dengan pindai QR atau tandai manual, check-in,
 * amplop, berita acara bertanda tangan, dan insiden. Presensi & amplop lewat antrean offline (`tugas-ujian.js`);
 * yang lain langsung. Akses = pengawas yang bertugas di ruang-sesi ini atau panitia.
 */
#[Layout('layouts.tugas')]
#[Title('Mode Pengawas')]
final class ModePengawas extends Component
{
    use JalankanAksi;

    #[Locked]
    public int $rsId = 0;

    public string $catatan = '';

    public string $mulaiAktual = '';

    public string $selesaiAktual = '';

    /** @var array{jenis: string, tingkat: string, kronologi: string, peserta: int|string|null} */
    public array $insiden = ['jenis' => 'ketertiban', 'tingkat' => 'ringan', 'kronologi' => '', 'peserta' => null];

    public function mount(int $ruangSesi): void
    {
        $rs = UjianRuangSesi::query()->find($ruangSesi);
        abort_unless($rs !== null && AksesNaskah::bolehAwasi($this->actor(), $rs->id), 403, 'Anda tidak bertugas di ruang ini.');
        $this->rsId = $rs->id;
        $ba = $rs->berita_acara ?? [];
        $this->catatan = (string) ($ba['catatan'] ?? '');
        $this->mulaiAktual = (string) ($ba['mulai_aktual'] ?? $rs->mulai->format('H:i'));
        $this->selesaiAktual = (string) ($ba['selesai_aktual'] ?? $rs->selesai->format('H:i'));
    }

    public function hadirSaya(): void
    {
        if (($tugas = $this->tugasSaya()) !== null) {
            $this->aksi(app(CatatHadirPengawas::class), ['ujian_sesi_pengawas_id' => $tugas->id]);
        }
    }

    public function simpanBa(?string $ttd = null): void
    {
        $this->aksi(app(SimpanBeritaAcara::class), array_filter([
            'ujian_ruang_sesi_id' => $this->rsId, 'catatan' => $this->catatan, 'mulai_aktual' => $this->mulaiAktual ?: null,
            'selesai_aktual' => $this->selesaiAktual ?: null, 'ttd' => $ttd,
        ], fn ($v): bool => $v !== null));
    }

    public function finalkan(): void
    {
        $this->aksi(app(FinalkanBeritaAcara::class), ['ujian_ruang_sesi_id' => $this->rsId]);
    }

    public function laporInsiden(): void
    {
        $hasil = $this->aksi(app(CatatInsiden::class), [
            'ujian_ruang_sesi_id' => $this->rsId, 'jenis' => $this->insiden['jenis'], 'tingkat' => $this->insiden['tingkat'],
            'kronologi' => trim($this->insiden['kronologi']), 'ujian_event_peserta_id' => $this->insiden['peserta'] ? (int) $this->insiden['peserta'] : null,
        ]);

        if ($hasil !== null) {
            $this->insiden['kronologi'] = '';
            $this->insiden['peserta'] = null;
        }
    }

    private function tugasSaya(): ?UjianSesiPengawas
    {
        $pegawai = AksesNaskah::pegawaiId($this->actor());

        return $pegawai === null ? null : UjianSesiPengawas::query()->where('ujian_ruang_sesi_id', $this->rsId)->where('pegawai_id', $pegawai)->where('status', 'bertugas')->first();
    }

    public function render(): View
    {
        $rs = UjianRuangSesi::query()->with(['ruang', 'event:id,nama', 'pengawas' => fn ($q) => $q->where('status', 'bertugas')->with('pegawai.user')])->findOrFail($this->rsId);
        $peserta = RosterRuang::peserta($rs);

        return view('livewire.tugas-ujian.mode-pengawas', [
            'rs' => $rs,
            'jadwal' => RosterRuang::jadwal($rs)->filter(fn ($j) => in_array($j->id, array_column($peserta, 'jadwal_id'), true))->values(),
            'peserta' => $peserta,
            'tugasSaya' => $this->tugasSaya(),
            'amplop' => UjianAmplop::query()->where('ujian_ruang_sesi_id', $rs->id)->with('jadwal.mapel')->get(),
            'daftarInsiden' => UjianInsiden::query()->where('ujian_ruang_sesi_id', $rs->id)->latest('pada')->get(),
            'jenisInsiden' => JenisInsiden::cases(),
            'tingkatInsiden' => TingkatInsiden::cases(),
            'final' => $rs->ba_final_pada !== null,
            'jsqr' => asset('js/nuqth/jsQR.js'),
        ]);
    }
}
