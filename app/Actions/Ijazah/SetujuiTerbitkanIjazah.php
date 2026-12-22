<?php

namespace App\Actions\Ijazah;

use App\Actions\Action;
use App\Actions\Alumni\KonversiAlumni;
use App\Actions\Ijazah\Concerns\MemeriksaPengajuan;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\JenisDokumenVerifikasi;
use App\Enums\JenisIjazah;
use App\Enums\StatusPengajuanIjazah;
use App\Enums\TipeRombel;
use App\Models\Ijazah;
use App\Models\PengaturanIjazah;
use App\Models\Unit;
use App\Queries\Ijazah\DataIjazah;
use App\Queries\Transkrip\DataTranskrip;
use App\Support\Verifikasi\VerifikasiDokumenService;
use Illuminate\Validation\ValidationException;

/** Persetujuan pimpinan yang langsung menerbitkan ijazah pondok (Tahap 12D-2). R2. Syarat dihitung ulang; Serial No, isi, dan QR IJZ. dikunci dalam satu transaksi. */
final class SetujuiTerbitkanIjazah extends Action
{
    use MemeriksaPengajuan;

    public function __construct(private readonly DataIjazah $data, private readonly VerifikasiDokumenService $layanan, private readonly KonversiAlumni $alumni) {}

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Setujui & terbitkan ijazah';
    }

    public function permission(): string
    {
        return 'ijazah.setujui';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehPengajuan($actor, $input);
    }

    public function rules(array $input): array
    {
        return ['pengajuan_id' => self::aturanPengajuan()];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $p = $this->pengajuanBerjalan((int) $input['pengajuan_id']);
        self::bukanPengaju($actor, $p, 'menyetujui');

        if ($p->status !== StatusPengajuanIjazah::Terverifikasi) {
            throw ValidationException::withMessages(['pengajuan_id' => 'Verifikasi keuangan dan akademik harus selesai lebih dulu.']);
        }

        // Tunggakan baru sesudah verifikasi tetap menahan penerbitan.
        self::tolakBilaTertahan($this->segarkan($p));
        $unit = Unit::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($p->unit_id);
        $atur = PengaturanIjazah::untukUnit($unit->id);
        $kurang = DataIjazah::kurangLembaga($atur);

        if ($kurang !== []) {
            throw ValidationException::withMessages(['pengajuan_id' => 'Lengkapi dulu Pengaturan Ijazah: '.implode(', ', $kurang).'.']);
        }

        $santri = $p->santri;
        $lulus = DataTranskrip::tanggalLulus($santri, $unit, TipeRombel::PondokTmi) ?? now();
        $urut = Ijazah::query()->withoutGlobalScopes()->withTrashed()->where('unit_id', $unit->id)->where('jenis', JenisIjazah::Pondok->value)->whereYear('tanggal_lulus', $lulus->year)->count() + 1;
        $serial = DataIjazah::serial($atur, $lulus, $urut);

        if (Ijazah::query()->withoutGlobalScopes()->withTrashed()->where('serial_no', $serial)->exists()) {
            throw ValidationException::withMessages(['pengajuan_id' => "Serial No {$serial} sudah dipakai. Ubah kode serial di Pengaturan Ijazah."]);
        }

        $isi = $this->data->untuk($santri, $unit, $atur, $p->data_arab ?? [], $lulus, now());
        $dok = $this->layanan->terbitkan([
            'jenis' => JenisDokumenVerifikasi::Ijazah, 'jalur' => TipeRombel::PondokTmi, 'unit_id' => $unit->id, 'subjek_type' => 'santri', 'subjek_id' => $santri->id,
            'periode_label' => 'Ijazah Pondok', 'tahun_semester' => ($lulus->year - 1).'-2', 'nomor_dokumen' => $serial, 'final' => true,
            'payload' => ['serial' => $serial, 'isi' => $isi],
            'metadata' => ['lembaga' => $unit->nama, 'pemilik' => VerifikasiDokumenService::samarkanNama($santri->nama), 'cakupan' => 'Lulus tahun '.$lulus->year],
        ], $actor->userId);
        $ijazah = Ijazah::query()->create([
            'santri_id' => $santri->id, 'unit_id' => $unit->id, 'jenis' => JenisIjazah::Pondok, 'serial_no' => $serial, 'daftar_qaid' => $santri->nis,
            'tanggal_lulus' => $lulus, 'tanggal_terbit' => now(), 'data' => $isi, 'diverifikasi_oleh' => $actor->userId, 'diverifikasi_pada' => now(), 'dokumen_verifikasi_id' => $dok->id,
        ]);
        $sebelum = ['status' => $p->status->value];
        $p->fill(['status' => StatusPengajuanIjazah::Terbit, 'disetujui_oleh' => $actor->userId, 'disetujui_pada' => now(), 'ijazah_id' => $ijazah->id])->save();
        $this->alumni->konversi($santri);

        return ActionResult::ok(
            data: ['ijazah_id' => $ijazah->id, 'serial_no' => $serial, 'kode' => $dok->kode], subject: $p, before: $sebelum,
            after: ['status' => $p->status->value, 'serial_no' => $serial, 'kode' => $dok->kode], message: "Ijazah {$santri->nama} terbit ({$serial}).",
        );
    }
}
