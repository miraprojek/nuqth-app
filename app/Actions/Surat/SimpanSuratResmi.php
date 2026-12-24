<?php

namespace App\Actions\Surat;

use App\Actions\Action;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\JenisSurat;
use App\Enums\StatusLayanan;
use App\Models\MasaKhidmat;
use App\Models\Pegawai;
use App\Models\Santri;
use App\Models\SuratKeluar;
use App\Models\SuratTemplate;
use App\Queries\Surat\DataSurat;
use App\Support\Dokumen\NomorPegawai;
use App\Support\Surat\AksesSurat;
use App\Support\Surat\ProfilSurat;
use App\Support\Surat\RedaksiSurat;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Buat atau sunting draf surat resmi (D-226, D-227). R1. SPA hanya dibuat lewat `BuatSpaMassal`, di sini hanya bisa disunting.
 *
 * Input: surat_keluar_id? (sunting; jenis dan penerbit tetap), jenis_surat, unit_id?, tanggal, perihal?, tujuan?, koreksi_hijriah?, penandatangan_pegawai_id?/nama?/jabatan?/nomor?,
 *        masa_khidmat_id? dan susulan? (SK), pegawai_id? atau santri_id? dan surat_template_id? (keterangan), isi?, rincian? (lihat `RedaksiSurat`)
 */
final class SimpanSuratResmi extends Action
{
    use MengelolaSuratResmi, MengubahModel;

    public function __construct(private readonly DataSurat $data) {}

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Simpan draf surat resmi';
    }

    public function permission(): string
    {
        return 'surat_resmi.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        $id = self::id($input, 'surat_keluar_id');
        $s = self::surat($id);

        return parent::authorize($actor, $input) && ($id !== null && $s === null || AksesSurat::kelola($actor, $s !== null ? $s->unit_id : self::id($input, 'unit_id')));
    }

    public function rules(array $input): array
    {
        $baru = ! isset($input['surat_keluar_id']);
        $jenis = $baru ? ($input['jenis_surat'] ?? null) : self::surat(self::id($input, 'surat_keluar_id'))?->jenis_surat->value;
        $daftar = ['sometimes', 'array', 'min:1', 'max:15'];

        return [
            'surat_keluar_id' => $baru ? ['nullable'] : self::aturanId(),
            'jenis_surat' => [$baru ? 'required' : 'nullable', Rule::in([JenisSurat::SkPengurus->value, JenisSurat::Tugas->value, JenisSurat::Keterangan->value])],
            'unit_id' => ['nullable', 'integer', Rule::exists('units', 'id')->whereNull('deleted_at')],
            'tanggal' => ['required', 'date_format:Y-m-d'],
            'perihal' => ['nullable', 'string', 'max:255'],
            'tujuan' => ['nullable', 'string', 'max:191'],
            'koreksi_hijriah' => ['nullable', 'integer', 'between:-2,2'],
            'penandatangan_pegawai_id' => ['nullable', 'integer', Rule::exists('pegawai', 'id')->whereNull('deleted_at')],
            'penandatangan_nama' => ['nullable', 'string', 'max:150'],
            'penandatangan_jabatan' => ['nullable', 'string', 'max:150'],
            'penandatangan_nomor' => ['nullable', 'string', 'max:50', 'regex:/^(?!\d{16}$).*/'], // 16 angka = NIK
            'masa_khidmat_id' => [$baru && $jenis === JenisSurat::SkPengurus->value ? 'required' : 'nullable', 'integer', Rule::exists('masa_khidmat', 'id')->whereNull('deleted_at')],
            'susulan' => ['nullable', 'boolean'],
            'pegawai_id' => ['nullable', 'integer', 'prohibits:santri_id', Rule::exists('pegawai', 'id')->whereNull('deleted_at')],
            'santri_id' => ['nullable', 'integer', Rule::exists('santri', 'id')->whereNull('deleted_at')],
            'surat_template_id' => ['nullable', 'integer', Rule::exists('surat_template', 'id')],
            'isi' => ['nullable', 'string', 'max:10000'],
            'rincian' => ['nullable', 'array:'.implode(',', match ($jenis) {
                JenisSurat::SkPengurus->value => ['menimbang', 'mengingat', 'memperhatikan', 'diktum', 'tembusan', 'tanggal_rapat'],
                JenisSurat::Spa->value => ['pasal', 'saksi', 'tenggat_hari'],
                JenisSurat::Tugas->value => ['pegawai_ids', 'dasar', 'tempat', 'mulai', 'selesai'],
                default => ['keperluan'],
            })],
            ...array_merge(...array_map(fn (string $k): array => ["rincian.{$k}" => $daftar, "rincian.{$k}.*" => ['required', 'string', 'max:1000']], ['menimbang', 'mengingat', 'memperhatikan', 'tembusan'])),
            'rincian.diktum' => ['sometimes', 'array', 'min:1', 'max:'.count(RedaksiSurat::DIKTUM)],
            'rincian.diktum.*' => ['required', 'string', 'max:1000'],
            'rincian.tanggal_rapat' => ['nullable', 'date_format:Y-m-d'],
            'rincian.pasal' => $daftar,
            'rincian.pasal.*.judul' => ['required', 'string', 'max:150'],
            'rincian.pasal.*.isi' => ['required', 'string', 'max:2000'],
            'rincian.saksi' => ['sometimes', 'array', 'max:2'],
            'rincian.saksi.*.nama' => ['nullable', 'string', 'max:150'],
            'rincian.saksi.*.jabatan' => ['required', 'string', 'max:150'],
            'rincian.tenggat_hari' => ['nullable', 'integer', 'between:1,90'],
            'rincian.pegawai_ids' => ['sometimes', 'array', 'min:1', 'max:20'],
            'rincian.pegawai_ids.*' => ['integer', 'distinct', Rule::exists('pegawai', 'id')->whereNull('deleted_at')],
            'rincian.dasar' => ['nullable', 'string', 'max:1000'],
            'rincian.tempat' => ['nullable', 'string', 'max:200'],
            'rincian.mulai' => ['nullable', 'date_format:Y-m-d'],
            'rincian.selesai' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:rincian.mulai'],
            'rincian.keperluan' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $s = isset($input['surat_keluar_id']) ? self::kunci((int) $input['surat_keluar_id']) : null;

        if ($s !== null && $s->status !== StatusLayanan::Draf) {
            return ActionResult::rejected('Hanya draf yang bisa disunting. Surat yang sudah sah diperbaiki lewat Ganti.');
        }

        $jenis = $s->jenis_surat ?? JenisSurat::from($input['jenis_surat']);
        $unitId = $s !== null ? $s->unit_id : self::id($input, 'unit_id');
        $profil = ProfilSurat::untuk($unitId);
        $data = [
            'tanggal' => $input['tanggal'], 'tujuan' => $input['tujuan'] ?? $s->tujuan ?? '', 'perihal' => $input['perihal'] ?? $s->perihal ?? self::perihal($jenis),
            'koreksi_hijriah' => array_key_exists('koreksi_hijriah', $input) ? $input['koreksi_hijriah'] : $s?->koreksi_hijriah,
            'isi_json' => [...RedaksiSurat::rincian($jenis), ...($s->isi_json ?? []), ...($input['rincian'] ?? [])],
            ...$this->penandatangan($input, $profil, $s),
        ];

        $templat = isset($input['surat_template_id']) ? SuratTemplate::query()->findOrFail((int) $input['surat_template_id']) : null;
        $data['isi'] = $input['isi'] ?? $templat->isi ?? $s->isi ?? RedaksiSurat::isi($jenis);

        if ($jenis === JenisSurat::Tugas) {
            $this->pastikanPegawai($data['isi_json']['pegawai_ids'] ?? [], 'rincian.pegawai_ids');
        }

        if ($jenis === JenisSurat::Keterangan && (isset($input['pegawai_id']) || isset($input['santri_id']))) {
            $data += $this->subjek($input);
        }

        if ($s !== null) {
            [$before, $after] = $this->ubahModel($s, $data);

            return ActionResult::ok(data: ['id' => $s->id], subject: $s, before: $before, after: $after, message: 'Draf surat diperbarui.', warnings: DataSurat::kekurangan($this->data->susun($s->fresh() ?? $s)));
        }

        $s = SuratKeluar::query()->create([...$data, ...($jenis === JenisSurat::SkPengurus ? $this->masa($input, $unitId) : []), 'jenis_surat' => $jenis, 'kunci_penerbit' => $profil['kunci'], 'unit_id' => $unitId,
            'kode' => $profil['kode_jenis'][$jenis->value], 'surat_template_id' => $templat?->id, 'status' => StatusLayanan::Draf]);

        return ActionResult::ok(data: ['id' => $s->id], subject: $s, before: [], after: ['jenis' => $jenis->value, 'perihal' => $s->perihal, 'unit_id' => $unitId],
            message: "Draf {$jenis->getLabel()} disimpan.", warnings: DataSurat::kekurangan($this->data->susun($s->fresh() ?? $s)));
    }

    private static function perihal(JenisSurat $jenis): string
    {
        return match ($jenis) {
            JenisSurat::SkPengurus => 'Pengangkatan Pengurus {lembaga} Masa Khidmat {masa}',
            JenisSurat::Tugas => 'Surat Tugas',
            default => 'Surat Keterangan',
        };
    }

    /**
     * Penandatangan yang dikirim, atau bawaan penerbit untuk surat baru. Penandatangan bawaan boleh di luar unit pengguna.
     *
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>  $profil
     * @return array<string, mixed>
     */
    private function penandatangan(array $input, array $profil, ?SuratKeluar $s): array
    {
        $bawaan = $profil['penandatangan'];
        $id = self::id($input, 'penandatangan_pegawai_id');
        $jabatan = $input['penandatangan_jabatan'] ?? null;

        if ($id !== null && $id !== $bawaan['pegawai_id'] && $id !== $s?->penandatangan_pegawai_id) {
            $this->pastikanPegawai([$id], 'penandatangan_pegawai_id');
            $p = Pegawai::query()->with('user')->findOrFail($id);

            return ['penandatangan_pegawai_id' => $id, 'penandatangan_nama' => $p->nama(), 'penandatangan_nomor' => NomorPegawai::label($p->niy), 'penandatangan_jabatan' => $jabatan ?? $bawaan['jabatan']];
        }

        if ($id === null && isset($input['penandatangan_nama'])) {
            return ['penandatangan_pegawai_id' => null, 'penandatangan_nama' => $input['penandatangan_nama'], 'penandatangan_nomor' => NomorPegawai::label($input['penandatangan_nomor'] ?? null), 'penandatangan_jabatan' => $jabatan ?? $bawaan['jabatan']];
        }

        if ($s !== null && $id !== $bawaan['pegawai_id']) {
            return $jabatan === null ? [] : ['penandatangan_jabatan' => $jabatan];
        }

        return ['penandatangan_pegawai_id' => $bawaan['pegawai_id'], 'penandatangan_nama' => $bawaan['nama'], 'penandatangan_nomor' => $bawaan['nomor'], 'penandatangan_jabatan' => $jabatan ?? $bawaan['jabatan']];
    }

    /**
     * Global scope unit berlaku, jadi pegawai unit lain ditolak.
     *
     * @param  list<int|string>  $ids
     */
    private function pastikanPegawai(array $ids, string $kunci): void
    {
        if (Pegawai::query()->whereKey($ids)->count() !== count($ids)) {
            throw ValidationException::withMessages([$kunci => 'Ada pegawai di luar cakupan unit Anda.']);
        }
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{pegawai_id: int|null, santri_id: int|null}
     */
    private function subjek(array $input): array
    {
        $santriId = self::id($input, 'santri_id');

        if ($santriId !== null && ! Santri::query()->whereKey($santriId)->exists()) {
            throw ValidationException::withMessages(['santri_id' => istilah('santri').' ini di luar cakupan Anda.']);
        }

        if (isset($input['pegawai_id'])) {
            $this->pastikanPegawai([$input['pegawai_id']], 'pegawai_id');
        }

        return ['pegawai_id' => self::id($input, 'pegawai_id'), 'santri_id' => $santriId];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{masa_khidmat_id: int, induk_id: int|null}
     */
    private function masa(array $input, ?int $unitId): array
    {
        $masa = MasaKhidmat::query()->withoutGlobalScope('unit')->findOrFail((int) $input['masa_khidmat_id']);

        if ($masa->unit_id !== $unitId) {
            throw ValidationException::withMessages(['masa_khidmat_id' => 'Masa khidmat ini milik penerbit lain.']);
        }

        if (! ($input['susulan'] ?? false)) {
            return ['masa_khidmat_id' => $masa->id, 'induk_id' => null];
        }

        $induk = SuratKeluar::query()->withoutGlobalScope('unit')->where('jenis_surat', JenisSurat::SkPengurus->value)->where('masa_khidmat_id', $masa->id)
            ->whereNull('induk_id')->where('status', StatusLayanan::Disahkan->value)->value('id');

        return ['masa_khidmat_id' => $masa->id, 'induk_id' => $induk ?? throw ValidationException::withMessages(['susulan' => 'Belum ada SK yang sah untuk disusuli di masa khidmat ini.'])];
    }
}
