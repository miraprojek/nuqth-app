<?php

namespace App\Livewire\Cbt;

use App\Actions\Action;
use App\Actions\Cbt\CatatPelanggaran;
use App\Actions\Cbt\KumpulkanUjian;
use App\Actions\Cbt\MulaiUjian;
use App\Actions\Cbt\SinkronUjian;
use App\Agent\ActionResult;
use App\Agent\ActionRunner;
use App\Enums\StatusPeserta;
use App\Models\Santri;
use App\Models\UjianPeserta;
use App\Queries\Cbt\PaketSoal;
use App\Queries\Cbt\UjianSantri;
use App\Support\Cbt\JendelaSesi;
use App\Support\Dokumen\DokumenCbt;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Renderless;
use Livewire\Attributes\Title;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Ruang ujian CBT mesin baru (Tahap 12C-1, D-146): pilih ujian → siap (token) → mengerjakan → selesai.
 * Keadaan komponen hanya id peserta dan tahap; paket soal dirender tanpa kunci, dan `resume_key` hidup di cookie
 * HttpOnly. Semua penulisan lewat Action.
 */
#[Layout('layouts.cbt')]
#[Title('Ujian')]
final class Ruang extends Component
{
    #[Locked]
    public int $pesertaId = 0;

    /** pilih|siap|kerja|selesai */
    #[Locked]
    public string $tahap = 'pilih';

    public string $token = '';

    public function mount(?int $peserta = null): void
    {
        if ($peserta === null) {
            if ($this->daftar() === []) {
                $this->redirectRoute('cbt.masuk', navigate: false);
            }

            return;
        }

        $p = UjianPeserta::query()->with('ujian')->find($peserta);

        if ($p === null || $p->ujian->bank_soal_id === null || ! $this->milikSaya($p)) {
            $this->redirectRoute('cbt.masuk', navigate: false);

            return;
        }

        $this->pesertaId = $p->id;
        $this->tahap = match (true) {
            in_array($p->status, [StatusPeserta::Selesai, StatusPeserta::Dikick], true) => 'selesai',
            $p->status === StatusPeserta::Dikunci && $p->perangkatDikenal($this->kunci()) => 'kerja',
            default => 'siap',
        };

        // Refresh di perangkat yang sama: lanjut tanpa token.
        if ($p->status === StatusPeserta::Mengerjakan && $p->perangkatDikenal($this->kunci())) {
            $this->mulai();
        }
    }

    public function mulai(): void
    {
        $batas = "cbt-token:{$this->pesertaId}";

        if (RateLimiter::tooManyAttempts($batas, 10)) {
            $this->addError('token', 'Terlalu banyak percobaan. Tunggu '.RateLimiter::availableIn($batas).' detik.');

            return;
        }

        try {
            $hasil = $this->kerjakan(app(MulaiUjian::class), ['token' => $this->token]);
        } catch (ValidationException $e) {
            RateLimiter::hit($batas, 60);
            $this->addError('token', (string) collect($e->errors())->flatten()->first());

            return;
        }

        if (isset($hasil->data['resume_key'])) {
            Cookie::queue($this->namaCookie(), $hasil->data['resume_key'], 720);
        }

        $this->token = '';
        $this->tahap = $hasil->data['status'] === StatusPeserta::Mengerjakan->value ? 'kerja' : 'selesai';
    }

    /**
     * @param  array<int, mixed>  $jawaban  soal_id => jawaban (kode tampil), hanya yang berubah
     * @param  array<int, bool>  $ragu
     * @return array<string, mixed>
     */
    #[Renderless]
    public function sinkron(array $jawaban = [], array $ragu = [], int $pelanggaran = 0, int $pelReset = 0): array
    {
        return $this->kirim(app(SinkronUjian::class), $jawaban, $ragu, $pelanggaran, $pelReset);
    }

    /**
     * @param  array<int, mixed>  $jawaban
     * @param  array<int, bool>  $ragu
     * @return array<string, mixed>
     */
    #[Renderless]
    public function langgar(string $jenis, array $jawaban = [], array $ragu = [], int $pelanggaran = 0, int $pelReset = 0): array
    {
        return $this->kirim(app(CatatPelanggaran::class), $jawaban, $ragu, $pelanggaran, $pelReset, ['jenis' => $jenis]);
    }

    /**
     * @param  array<int, mixed>  $jawaban
     * @param  array<int, bool>  $ragu
     * @return array<string, mixed>
     */
    public function kumpulkan(array $jawaban = [], array $ragu = [], int $pelanggaran = 0, int $pelReset = 0): array
    {
        $hasil = $this->kirim(app(KumpulkanUjian::class), $jawaban, $ragu, $pelanggaran, $pelReset);

        // Gagal: layar pengerjaan dibiarkan apa adanya, browser yang mencoba lagi.
        $hasil['ok'] ? $this->tutup() : $this->skipRender();

        return $hasil;
    }

    /** Pindah ke layar selesai setelah server menutup sesi (waktu habis, dikumpulkan paksa). */
    public function tutup(): void
    {
        if (in_array($this->peserta()->status, [StatusPeserta::Selesai, StatusPeserta::Dikick], true)) {
            $this->tahap = 'selesai';
            Cookie::queue(Cookie::forget($this->namaCookie()));
        }
    }

    /** Bukti selesai (PDF) bila jadwal mengizinkannya; kepemilikan dicek ulang karena sesi bisa berganti. */
    public function unduhBukti(DokumenCbt $dokumen): StreamedResponse
    {
        $p = $this->peserta();
        abort_unless($p->ujian->izinkan_cetak && in_array($p->status, [StatusPeserta::Selesai, StatusPeserta::Dikick], true) && $this->milikSaya($p), 403);

        return response()->streamDownload(fn () => print ($dokumen->buktiSelesai($p)), 'bukti-ujian-'.Str::slug($p->ujian->judul).'.pdf', ['Content-Type' => 'application/pdf']);
    }

    public function keluar(): void
    {
        $portal = auth()->check();
        SesiCbt::keluar();
        $this->redirectRoute($portal ? 'portal' : 'cbt.masuk', navigate: false);
    }

    /**
     * @param  array<int, mixed>  $jawaban
     * @param  array<int, bool>  $ragu
     * @param  array<string, mixed>  $tambahan
     * @return array<string, mixed>
     */
    private function kirim(Action $action, array $jawaban, array $ragu, int $pelanggaran, int $pelReset, array $tambahan = []): array
    {
        try {
            $hasil = $this->kerjakan($action, [
                'jawaban_peserta' => $jawaban, 'ragu' => $ragu, 'pelanggaran' => min(1000, max(0, $pelanggaran)), 'pel_reset' => max(0, $pelReset), ...$tambahan,
            ]);

            return ['ok' => $hasil->isOk(), 'terputus' => false, ...(array) $hasil->data];
        } catch (ValidationException $e) {
            return ['ok' => false, 'terputus' => isset($e->errors()['resume_key']), 'pesan' => collect($e->errors())->flatten()->first()];
        }
    }

    /** @param  array<string, mixed>  $input */
    private function kerjakan(Action $action, array $input): ActionResult
    {
        return app(ActionRunner::class)->run($action, SesiCbt::peserta($this->pesertaId), ['peserta_id' => $this->pesertaId, 'resume_key' => $this->kunci(), ...$input]);
    }

    private function namaCookie(): string
    {
        return "cbt_lanjut_{$this->pesertaId}";
    }

    private function kunci(): ?string
    {
        $k = request()->cookie($this->namaCookie());

        return is_string($k) ? $k : null;
    }

    private function peserta(): UjianPeserta
    {
        return UjianPeserta::query()->with(['ujian.mapel', 'ujian.event', 'santri', 'kelas', 'ruang', 'pesertaEvent'])->findOrFail($this->pesertaId);
    }

    /** Dibuka dengan kode kartu di browser ini, atau akun santri pemiliknya. Wali tidak bisa mengerjakan. */
    private function milikSaya(UjianPeserta $p): bool
    {
        return in_array($p->id, SesiCbt::diizinkan(), true) || ($this->santriAkun() !== null && $p->santri_id === $this->santriAkun());
    }

    private function santriAkun(): ?int
    {
        $id = auth()->id();

        return $id === null ? null : Santri::query()->withoutGlobalScopes()->whereNull('deleted_at')->where('user_id', $id)->value('id');
    }

    /** @return list<array{id: int, judul: string, mapel: string, waktu: string, keadaan: string, lencana: string, aksi: string}> */
    private function daftar(): array
    {
        $santri = $this->santriAkun();

        return SesiCbt::diizinkan() !== [] ? app(UjianSantri::class)->pilihan(SesiCbt::diizinkan()) : ($santri === null ? [] : app(UjianSantri::class)->milik($santri));
    }

    public function render(): View
    {
        if ($this->tahap === 'pilih') {
            return view('livewire.cbt.ruang', ['daftar' => $this->daftar()]);
        }

        $p = $this->peserta();
        $data = ['p' => $p, 'ujian' => $p->ujian, 'sesi' => JendelaSesi::ke($p->ujian, $p->sesi_ke)];

        if ($this->tahap === 'kerja') {
            $soal = app(PaketSoal::class)->untuk($p);
            $data += ['soal' => $soal, 'awal' => [
                'peserta' => $p->id, 'mulai' => $p->mulai_pada?->getTimestamp(), 'sisa' => $p->sisaDetik(), 'status' => $p->status->value,
                'pelanggaran' => $p->pelanggaran, 'pelReset' => $p->pel_reset, 'maks' => $p->ujian->max_pelanggaran,
                'soal' => array_map(fn (array $s): array => ['id' => $s['id'], 'jenis' => $s['jenis']], $soal),
                ...app(PaketSoal::class)->jawaban($p),
            ]];
        }

        return view('livewire.cbt.ruang', $data);
    }
}
