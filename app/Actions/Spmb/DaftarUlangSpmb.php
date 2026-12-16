<?php

namespace App\Actions\Spmb;

use App\Accounting\JurnalPoster;
use App\Accounting\PetaAkun;
use App\Accounting\PostingRules\TagihanTerbit;
use App\Actions\Santri\MenempatkanKelas;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusPendaftar;
use App\Enums\StatusSantri;
use App\Enums\StatusTagihan;
use App\Models\Kamar;
use App\Models\KamarPenghuni;
use App\Models\Santri;
use App\Models\SpmbPendaftar;
use App\Models\Tagihan;
use App\Models\TagihanBatch;
use App\Models\TagihanJenis;
use App\Models\TautanSandi;
use App\Models\User;
use App\Models\Wali;
use App\Support\Keuangan\Penomoran;
use App\Support\Notifikasi\Notifikasi;
use App\Support\Notifikasi\Penerima;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Daftar ulang pendaftar DITERIMA = konversi otomatis menjadi santri aktif (SPEC §6.2). R2. Dalam satu transaksi:
 * santri aktif (NIK ikut terenkripsi), wali (dipakai ulang bila nomor HP sudah terdaftar) + hubungan utama, akun portal
 * wali & santri (sandi acak; pemilik mengatur sendiri lewat tautan sekali pakai yang dikirim WA/email setelah commit),
 * kelas & kamar awal (opsional, cek kapasitas/JK), serta tagihan daftar ulang bila gelombang memakai jenis tagihan.
 * Pola ImporSantri: tanpa ActionRunner bersarang; seluruh turunan tercatat di satu audit.
 *
 * Input: spmb_pendaftar_id, nis?, kelas_id?, kamar_id?, buat_akun? (bawaan true).
 */
final class DaftarUlangSpmb extends AksiSpmb
{
    use MenempatkanKelas;

    public const BERLAKU_HARI = 7;

    public function __construct(private readonly JurnalPoster $poster, private readonly Notifikasi $notifikasi) {}

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Daftar ulang SPMB';
    }

    public function permission(): string
    {
        return 'spmb.daftar_ulang';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehPendaftar($actor, self::id($input, 'spmb_pendaftar_id'));
    }

    public function rules(array $input): array
    {
        return [
            'spmb_pendaftar_id' => ['required', 'integer', Rule::exists('spmb_pendaftar', 'id')->whereNull('deleted_at')],
            'nis' => ['nullable', 'string', 'max:30', 'regex:/^[A-Za-z0-9.\/\-]+$/'],
            'kelas_id' => ['nullable', 'integer', Rule::exists('kelas', 'id')->whereNull('deleted_at')],
            'kamar_id' => ['nullable', 'integer', Rule::exists('kamar', 'id')->whereNull('deleted_at')],
            'buat_akun' => ['nullable', 'boolean'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $p = SpmbPendaftar::query()->with(['gelombang', 'jalur'])->findOrFail((int) $input['spmb_pendaftar_id']);

        if ($p->status !== StatusPendaftar::Diterima) {
            throw ValidationException::withMessages(['spmb_pendaftar_id' => "Hanya pendaftar berstatus Diterima yang dapat daftar ulang ({$p->nomor}: {$p->status->getLabel()})."]);
        }

        $nis = filled($input['nis'] ?? null) ? (string) $input['nis'] : Penomoran::berikut('santri', $p->gelombang->buka->format('Y'), 4, 'nis');
        if (Santri::query()->withoutGlobalScopes()->where('unit_id', $p->unit_id)->where('nis', $nis)->exists()) {
            throw ValidationException::withMessages(['nis' => "NIS {$nis} sudah dipakai."]);
        }

        $kelas = isset($input['kelas_id']) ? $this->kelasUntukSantriBaru((int) $input['kelas_id'], $p->unit_id, 1) : null;
        $kamar = isset($input['kamar_id']) ? $this->periksaKamar((int) $input['kamar_id'], $p) : null;
        $tanggal = today()->toDateString();

        // 1. Santri aktif.
        $santri = Santri::query()->create([
            'unit_id' => $p->unit_id, 'nis' => $nis, 'nisn' => $p->nisn, 'nik' => $p->nik, 'nama' => $p->nama, 'jk' => $p->jk,
            'tempat_lahir' => $p->tempat_lahir, 'tanggal_lahir' => $p->tanggal_lahir, 'alamat' => $p->alamat, 'asal_sekolah' => $p->asal_sekolah,
            'status' => StatusSantri::Aktif, 'tanggal_masuk' => $tanggal,
        ]);
        if ($kelas !== null) {
            $this->masukkanKeKelas($santri, $kelas, $tanggal);
        }
        if ($kamar !== null) {
            KamarPenghuni::query()->create(['kamar_id' => $kamar->id, 'santri_id' => $santri->id, 'mulai' => $tanggal, 'catatan' => "SPMB {$p->nomor}"]);
        }

        // 2. Wali (dipakai ulang bila nomor HP sama, mis. kakak sudah mondok) + hubungan utama.
        $wali = Wali::query()->withoutGlobalScopes()->where('phone', $p->wali_phone)->first()
            ?? Wali::query()->create(['nama' => $p->wali_nama, 'hubungan' => $p->wali_hubungan, 'phone' => $p->wali_phone, 'email' => $p->wali_email]);
        $santri->wali()->syncWithoutDetaching([$wali->id => ['hubungan' => $p->wali_hubungan, 'is_utama' => true, 'boleh_terima_notif' => true]]);

        // 3. Akun portal + tautan atur sandi.
        $tautan = [];
        if ((bool) ($input['buat_akun'] ?? true)) {
            $akunWali = $this->akunWali($wali, $p);
            $akunSantri = User::query()->create([
                'name' => $santri->nama, 'email' => $this->emailUnik(Str::slug($nis, '').'@santri.'.self::domain()),
                'password' => Str::random(40), 'status' => User::STATUS_AKTIF, 'wajib_ganti_sandi' => false,
            ]);
            $akunSantri->syncRoles(['santri']);
            $akunSantri->units()->syncWithoutDetaching([$p->unit_id]);
            $santri->forceFill(['user_id' => $akunSantri->id])->save();
            $tautan = ['wali' => [$akunWali, $this->buatTautan($akunWali)], 'santri' => [$akunSantri, $this->buatTautan($akunSantri)]];
        }

        // 4. Tagihan daftar ulang (bila gelombang memakai jenis tagihan).
        $tagihan = $this->tagihanDaftarUlang($p, $santri, $tanggal);

        $p->update(['status' => StatusPendaftar::MenjadiSantri, 'daftar_ulang_pada' => now(), 'santri_id' => $santri->id, 'wali_id' => $wali->id, 'tagihan_id' => $tagihan?->id]);

        if ($tautan !== []) {
            DB::afterCommit(function () use ($tautan, $p, $santri): void {
                $kedaluwarsa = now()->addDays(self::BERLAKU_HARI)->format('d/m/Y');
                foreach ($tautan as $peran => [$user, $token]) {
                    $url = route('sandi.atur', ['token' => $token]);
                    $this->notifikasi->kirim('akun_portal', [Penerima::nomor($p->wali_phone, $p->wali_nama)],
                        ['nama' => $peran === 'wali' ? $p->wali_nama : $santri->nama.' (akun '.mb_strtolower(istilah('santri')).')', 'nama_santri' => $santri->nama,
                            'kedaluwarsa' => $kedaluwarsa, 'tautan' => $url],
                        ['kunci' => "akun_portal:{$user->id}:".substr(TautanSandi::hash($token), 0, 12), 'tautan' => $url]);
                }
            });
        }

        return ActionResult::ok(
            data: ['santri_id' => $santri->id, 'nis' => $santri->nis, 'wali_id' => $wali->id, 'tagihan_id' => $tagihan?->id,
                'akun' => array_map(fn (array $t): string => $t[0]->email, $tautan)],
            subject: $p,
            before: ['status' => StatusPendaftar::Diterima->value],
            after: ['status' => StatusPendaftar::MenjadiSantri->value, 'santri_id' => $santri->id, 'nis' => $nis, 'wali_id' => $wali->id,
                'kelas_id' => $kelas?->id, 'kamar_id' => $kamar?->id, 'tagihan' => $tagihan?->nomor, 'akun' => array_map(fn (array $t): int => $t[0]->id, $tautan)],
            message: "{$p->nama} kini ".mb_strtolower(istilah('santri'))." aktif (NIS {$nis}).",
        );
    }

    private function periksaKamar(int $kamarId, SpmbPendaftar $p): Kamar
    {
        $kamar = Kamar::query()->with('gedung')->findOrFail($kamarId);

        if (! $kamar->is_aktif || ($kamar->gedung->jk !== null && $kamar->gedung->jk !== $p->jk)
            || ($kamar->gedung->unit_id !== null && $kamar->gedung->unit_id !== $p->unit_id)) {
            throw ValidationException::withMessages(['kamar_id' => "Kamar {$kamar->nama} tidak sesuai (nonaktif, jenis kelamin, atau unit gedung)."]);
        }

        if ($kamar->penghuniAktif()->count() + 1 > $kamar->kapasitas) {
            throw ValidationException::withMessages(['kamar_id' => "Kamar {$kamar->nama} penuh."]);
        }

        return $kamar;
    }

    private function akunWali(Wali $wali, SpmbPendaftar $p): User
    {
        $user = $wali->user_id !== null ? User::query()->find($wali->user_id) : User::query()->where('phone', $p->wali_phone)->first();

        if ($user === null) {
            $email = $p->wali_email !== null && ! User::query()->where('email', $p->wali_email)->exists()
                ? $p->wali_email : $this->emailUnik('wali'.preg_replace('/\D/', '', $p->wali_phone).'@wali.'.self::domain());
            $user = User::query()->create(['name' => $wali->nama, 'email' => $email, 'phone' => $p->wali_phone, 'password' => Str::random(40),
                'status' => User::STATUS_AKTIF, 'wajib_ganti_sandi' => false]);
        }

        $user->assignRole('wali_santri');
        $user->units()->syncWithoutDetaching([$p->unit_id]);
        $wali->forceFill(['user_id' => $user->id])->save();

        return $user;
    }

    private function buatTautan(User $user): string
    {
        $token = Str::random(48);
        TautanSandi::query()->where('user_id', $user->id)->whereNull('dipakai_pada')->update(['kedaluwarsa_pada' => now()]);
        TautanSandi::query()->create(['user_id' => $user->id, 'token_hash' => TautanSandi::hash($token), 'tujuan' => 'spmb',
            'kedaluwarsa_pada' => now()->addDays(self::BERLAKU_HARI)]);

        return $token;
    }

    private function emailUnik(string $email): string
    {
        [$nama, $domain] = explode('@', $email, 2);
        $calon = $email;
        for ($i = 2; User::query()->where('email', $calon)->exists(); $i++) {
            $calon = "{$nama}{$i}@{$domain}";
        }

        return $calon;
    }

    private static function domain(): string
    {
        return (string) config('nuqth_publik.domain_akun', 'akun.nuqth.local');
    }

    private function tagihanDaftarUlang(SpmbPendaftar $p, Santri $santri, string $tanggal): ?Tagihan
    {
        $g = $p->gelombang;
        if ($g->tagihan_jenis_id === null) {
            return null;
        }

        $jenis = TagihanJenis::query()->withoutGlobalScopes()->findOrFail($g->tagihan_jenis_id);
        $nominal = (int) ($g->biaya_daftar_ulang ?? $jenis->nominal_bawaan);
        if ($nominal <= 0) {
            return null;
        }

        $periode = $g->buka->format('Y');
        $batch = TagihanBatch::query()->create(['unit_id' => $p->unit_id, 'tagihan_jenis_id' => $jenis->id, 'periode' => $periode,
            'jumlah_tagihan' => 1, 'total' => $nominal, 'filter' => ['spmb_pendaftar_id' => $p->id]]);
        $tagihan = Tagihan::query()->create([
            'nomor' => Penomoran::berikut('tagihan', 'INV-'.now()->format('Ym').'-', 5), 'unit_id' => $p->unit_id, 'santri_id' => $santri->id,
            'tagihan_jenis_id' => $jenis->id, 'tagihan_batch_id' => $batch->id, 'periode' => $periode, 'keterangan' => "Daftar ulang SPMB {$p->nomor}",
            'dana' => $jenis->dana->value, 'jumlah' => $nominal, 'diskon' => 0, 'terbayar' => 0, 'tanggal' => $tanggal,
            'jatuh_tempo' => now()->addDays(14)->toDateString(), 'status' => StatusTagihan::Belum,
        ]);

        $jurnal = $this->poster->posting(TagihanTerbit::entri(PetaAkun::muat(), $tanggal, $p->unit_id, "Tagihan daftar ulang {$p->nomor}",
            [['jumlah' => $nominal, 'akun_pendapatan_id' => $jenis->akun_pendapatan_id, 'dana' => $jenis->dana]], 'tagihan_batch', $batch->id, $santri->id));
        $batch->forceFill(['jurnal_id' => $jurnal->id])->save();
        $tagihan->forceFill(['jurnal_id' => $jurnal->id])->save();

        return $tagihan;
    }
}
