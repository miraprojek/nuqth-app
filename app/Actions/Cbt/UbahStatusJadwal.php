<?php

namespace App\Actions\Cbt;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusUjian;
use App\Models\Ujian;
use App\Queries\Cbt\BentrokSesi;
use App\Support\Cbt\JendelaSesi;
use App\Support\Cbt\PesertaJadwal;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Mengaktifkan jadwal CBT (cek bank, waktu, dan bentrok per sesi; peserta disusun dan dibagi ke sesi) atau
 * mengembalikannya ke draf selama belum ada yang mulai. Status `aktif` pada jadwal aktif = segarkan daftar peserta. R2.
 */
final class UbahStatusJadwal extends Action
{
    use KelolaJadwal;

    public function __construct(private readonly BentrokSesi $bentrok) {}

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Ubah status jadwal CBT';
    }

    public function permission(): string
    {
        return 'ujian.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehJadwal($actor, $input);
    }

    public function rules(array $input): array
    {
        return ['ujian_id' => ['required', 'integer', self::jadwalAda()], 'status' => ['required', Rule::in(['aktif', 'draft'])]];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $ujian = self::jadwalTerkunci((int) $input['ujian_id']);
        $lama = $ujian->status;

        if ($input['status'] === 'draft') {
            self::pastikanBelumDikerjakan($ujian);
            $ujian->update(['status' => StatusUjian::Draft]);

            return ActionResult::ok(data: ['status' => 'draft'], subject: $ujian, before: ['status' => $lama->value], after: ['status' => StatusUjian::Draft->value], message: "Jadwal {$ujian->judul} kembali ke draf.");
        }

        $lama === StatusUjian::Terbit ?: $this->pastikanSiap($ujian);
        $hasil = PesertaJadwal::selaraskan($ujian);

        if ($hasil['total'] === 0) {
            throw ValidationException::withMessages(['ujian_id' => 'Rombel peserta belum memiliki '.mb_strtolower(istilah('santri')).' aktif.']);
        }

        $ujian->update(['status' => StatusUjian::Terbit]);

        return ActionResult::ok(
            data: ['status' => 'aktif', ...$hasil],
            subject: $ujian,
            before: ['status' => $lama->value],
            after: ['status' => StatusUjian::Terbit->value, ...$hasil],
            warnings: $hasil['tanpa_kartu'] > 0 ? ["Jadwal aktif, tetapi {$hasil['tanpa_kartu']} peserta belum terdaftar di event sehingga belum bisa masuk. Daftarkan di halaman event, lalu Segarkan peserta."] : [],
            message: $lama === StatusUjian::Terbit ? "Daftar peserta disegarkan: {$hasil['baru']} baru, {$hasil['dikeluarkan']} dikeluarkan." : "Jadwal {$ujian->judul} aktif dengan {$hasil['total']} peserta.",
        );
    }

    private function pastikanSiap(Ujian $ujian): void
    {
        $jendela = JendelaSesi::untuk($ujian);
        $jumlah = $ujian->bank?->trashed() === false ? $ujian->bank->soal()->count() : 0;

        $pesan = match (true) {
            $jumlah === 0 => 'Bank soal jadwal ini masih kosong.',
            $ujian->jumlah_soal_tampil > $jumlah => "Soal yang ditampilkan ({$ujian->jumlah_soal_tampil}) melebihi isi bank ({$jumlah}).",
            $jendela === [], $jendela[count($jendela) - 1]['batas_masuk']->isPast() => 'Semua sesi sudah lewat. Perbarui waktu sesi dulu.',
            default => null,
        };

        if ($pesan !== null) {
            throw ValidationException::withMessages(['ujian_id' => $pesan]);
        }

        if (($bentrok = $this->bentrok->cari($ujian)) !== []) {
            throw ValidationException::withMessages(['ujian_id' => $bentrok]);
        }
    }
}
