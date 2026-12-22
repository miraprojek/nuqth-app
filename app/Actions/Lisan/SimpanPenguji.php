<?php

namespace App\Actions\Lisan;

use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Enums\PeranPenguji;
use App\Models\Santri;
use App\Models\UjianEventPeserta;
use App\Models\UjianLisanNilai;
use App\Models\UjianLisanPenguji;
use App\Models\UjianLisanPos;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Penguji pos lisan per hari (Tahap 12C-2, D-157): Ketua/Anggota, pegawai atau santri senior (bukan peserta event,
 * sehingga tidak menilai dirinya sendiri), aspek yang dinilai (kosong = semua). Satu ketua per pos per hari; satu
 * orang satu pos per hari; jumlah penguji ≤ batas pos. Penguji yang sudah memberi nilai tidak bisa dihapus. R1.
 *
 * Input: ujian_event_id, hapus? + id, atau ujian_lisan_pos_id, tanggal, peran, pegawai_id | santri_id, aspek_kode[]?.
 */
final class SimpanPenguji extends AksiLisan
{
    public function title(): string
    {
        return 'Simpan penguji ujian lisan';
    }

    public function rules(array $input): array
    {
        if (! empty($input['hapus'])) {
            return ['ujian_event_id' => ['required', 'integer', self::eventAda()], 'id' => ['required', 'integer'], 'hapus' => ['boolean']];
        }

        return [
            'ujian_event_id' => ['required', 'integer', self::eventAda()],
            'ujian_lisan_pos_id' => ['required', 'integer'],
            'tanggal' => ['required', 'date_format:Y-m-d'],
            'peran' => ['required', Rule::enum(PeranPenguji::class)],
            'pegawai_id' => ['nullable', 'required_without:santri_id', 'prohibits:santri_id', 'integer', 'exists:pegawai,id'],
            'santri_id' => ['nullable', 'integer', 'exists:santri,id'],
            'aspek_kode' => ['nullable', 'array'],
            'aspek_kode.*' => ['string', 'max:20'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $event = self::event($input['ujian_event_id']) ?? throw ValidationException::withMessages(['ujian_event_id' => 'Event tidak ditemukan.']);
        self::pastikanBelumSelesai($event);

        if (! empty($input['hapus'])) {
            $u = UjianLisanPenguji::query()->whereHas('pos', fn ($q) => $q->where('ujian_event_id', $event->id))->find($input['id'])
                ?? throw ValidationException::withMessages(['id' => 'Penguji tidak ditemukan di event ini.']);

            if (UjianLisanNilai::query()->where('ujian_lisan_penguji_id', $u->id)->exists()) {
                throw ValidationException::withMessages(['id' => 'Penguji ini sudah memberi nilai dan tidak bisa dihapus.']);
            }

            $before = $u->only(['ujian_lisan_pos_id', 'pegawai_id', 'santri_id', 'peran']);
            $u->delete();

            return ActionResult::ok(data: ['id' => $input['id']], subject: $event, before: $before, after: [], message: 'Penguji dihapus.');
        }

        $pos = UjianLisanPos::query()->where('ujian_event_id', $event->id)->find($input['ujian_lisan_pos_id'])
            ?? throw ValidationException::withMessages(['ujian_lisan_pos_id' => 'Pos tidak ditemukan di event ini.']);
        $tanggal = (string) $input['tanggal'];
        $pegawai = isset($input['pegawai_id']) ? (int) $input['pegawai_id'] : null;
        $santri = isset($input['santri_id']) ? (int) $input['santri_id'] : null;
        $kode = array_column($pos->template_json['aspek'] ?? [], 'kode');

        if (array_diff($input['aspek_kode'] ?? [], $kode) !== []) {
            throw ValidationException::withMessages(['aspek_kode' => 'Aspek tidak ada di template pos ini.']);
        }

        if ($santri !== null) {
            if (UjianEventPeserta::query()->where('ujian_event_id', $event->id)->where('santri_id', $santri)->exists()) {
                throw ValidationException::withMessages(['santri_id' => 'Santri ini peserta event; peserta tidak boleh menjadi penguji.']);
            }

            if (Santri::query()->withoutGlobalScopes()->whereKey($santri)->value('unit_id') !== $event->unit_id) {
                throw ValidationException::withMessages(['santri_id' => 'Santri penguji harus dari unit penyelenggara.']);
            }
        }

        $hari = UjianLisanPenguji::query()->whereDate('tanggal', $tanggal)->whereHas('pos', fn ($q) => $q->where('ujian_event_id', $event->id));

        if ((clone $hari)->where($pegawai !== null ? 'pegawai_id' : 'santri_id', $pegawai ?? $santri)->exists()) {
            throw ValidationException::withMessages([$pegawai !== null ? 'pegawai_id' : 'santri_id' => 'Orang ini sudah menguji di pos lain (atau pos ini) pada tanggal tersebut.']);
        }

        $dipos = (clone $hari)->where('ujian_lisan_pos_id', $pos->id)->get();

        if ($dipos->count() >= $pos->maks_penguji) {
            throw ValidationException::withMessages(['ujian_lisan_pos_id' => "Pos {$pos->kode} sudah berisi {$pos->maks_penguji} penguji."]);
        }

        if ($input['peran'] === PeranPenguji::Ketua->value && $dipos->contains('peran', PeranPenguji::Ketua)) {
            throw ValidationException::withMessages(['peran' => "Pos {$pos->kode} sudah punya ketua pada tanggal ini."]);
        }

        $u = UjianLisanPenguji::query()->create(['ujian_lisan_pos_id' => $pos->id, 'tanggal' => $tanggal, 'peran' => $input['peran'],
            'pegawai_id' => $pegawai, 'santri_id' => $santri, 'aspek_kode' => ($input['aspek_kode'] ?? []) ?: null]);

        return ActionResult::ok(data: ['id' => $u->id], subject: $u, before: [], after: $u->only(['ujian_lisan_pos_id', 'tanggal', 'peran', 'pegawai_id', 'santri_id']),
            message: "Penguji pos {$pos->kode} tersimpan.");
    }
}
