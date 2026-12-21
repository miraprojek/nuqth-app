<?php

namespace App\Actions\Ujian;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusNaskah;
use App\Models\UjianNaskah;
use App\Models\UjianTulisJadwal;
use App\Support\Ujian\AksesNaskah;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Penyusun mengirim berkas naskah soal (PDF/DOCX) ke disk privat (Tahap 12C-2, D-153). Setiap kiriman menjadi versi
 * baru ber-sha256; versi lama tetap tersimpan. Kunci PG opsional disimpan terenkripsi. R1.
 *
 * Input: ujian_tulis_jadwal_id, berkas (path unggahan sementara di disk privat), nama?, halaman?, kunci_pg? ("1A 2C …"), catatan?.
 */
final class KirimNaskah extends Action
{
    use AksesEvent;

    public const DISK = 'local';

    public const SEMENTARA = 'ujian-naskah/unggah';

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Kirim naskah soal';
    }

    public function permission(): ?string
    {
        return null; // diperiksa per jadwal di authorize()
    }

    public function authorize(Actor $actor, array $input): bool
    {
        $jadwal = UjianTulisJadwal::query()->find($input['ujian_tulis_jadwal_id'] ?? 0);

        return $jadwal !== null && ($actor->isSystem() || $actor->can('ujian_naskah.susun') || $actor->can('ujian_naskah.telaah'))
            && $this->bolehEvent($actor, self::event($jadwal->ujian_event_id)) && AksesNaskah::bolehSusun($actor, $jadwal);
    }

    public function rules(array $input): array
    {
        return [
            'ujian_tulis_jadwal_id' => ['required', 'integer', 'exists:ujian_tulis_jadwal,id'],
            'berkas' => ['required', 'string', 'max:255', 'starts_with:'.self::SEMENTARA.'/'],
            'nama' => ['nullable', 'string', 'max:150'],
            'halaman' => ['nullable', 'integer', 'min:1', 'max:200'],
            'kunci_pg' => ['nullable', 'string', 'max:2000', 'regex:/^(\s*\d{1,3}\s*[\.\-:]?\s*[A-Ea-e]\s*[,;]?)+$/'],
            'catatan' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $jadwal = UjianTulisJadwal::query()->with('mapel')->findOrFail($input['ujian_tulis_jadwal_id']);
        $event = self::event($jadwal->ujian_event_id) ?? throw ValidationException::withMessages(['ujian_tulis_jadwal_id' => 'Event tidak ditemukan.']);
        self::pastikanBelumSelesai($event, 'ujian_tulis_jadwal_id');
        $disk = Storage::disk(self::DISK);
        $sumber = (string) $input['berkas'];

        if (str_contains($sumber, '..') || ! $disk->exists($sumber)) {
            throw ValidationException::withMessages(['berkas' => 'Berkas unggahan tidak ditemukan. Unggah ulang.']);
        }

        $ext = strtolower(pathinfo($sumber, PATHINFO_EXTENSION));
        $mime = (string) $disk->mimeType($sumber);

        if (! in_array($ext, ['pdf', 'docx'], true) || ! in_array($mime, ['application/pdf', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'], true)) {
            throw ValidationException::withMessages(['berkas' => 'Naskah harus berupa PDF atau DOCX.']);
        }

        $naskah = UjianNaskah::query()->firstOrNew(['ujian_tulis_jadwal_id' => $jadwal->id]);
        $status = $naskah->status ?? StatusNaskah::Belum;

        if (! $status->bisaDikirim()) {
            throw ValidationException::withMessages(['ujian_tulis_jadwal_id' => "Naskah berstatus {$status->getLabel()}; berkas baru hanya bisa dikirim saat Belum, Dikirim, atau Revisi."]);
        }

        $berkas = $naskah->berkas ?? [];
        $versi = count($berkas) + 1;
        $sha = hash('sha256', (string) $disk->get($sumber));
        $tujuan = "ujian-naskah/{$event->id}/{$jadwal->id}/v{$versi}-".substr($sha, 0, 12).".{$ext}";
        $disk->move($sumber, $tujuan);
        $pegawai = AksesNaskah::pegawaiId($actor);

        $berkas[] = ['path' => $tujuan, 'nama' => mb_substr((string) ($input['nama'] ?? basename($sumber)), 0, 150), 'ukuran' => $disk->size($tujuan),
            'sha256' => $sha, 'pada' => now()->toIso8601String(), 'oleh' => $actor->userId];
        $riwayat = $naskah->riwayat ?? [];
        $riwayat[] = ['status' => StatusNaskah::Dikirim->value, 'catatan' => $input['catatan'] ?? "Versi {$versi}", 'pada' => now()->toIso8601String(), 'oleh' => $actor->userId];

        $naskah->fill([
            'status' => StatusNaskah::Dikirim, 'berkas' => $berkas, 'riwayat' => $riwayat, 'pembuat_id' => $naskah->pembuat_id ?? $pegawai,
            'halaman' => $input['halaman'] ?? $naskah->halaman,
        ]);

        if (! empty($input['kunci_pg'])) {
            $naskah->kunci_pg = self::urai((string) $input['kunci_pg']);
        }

        $naskah->save();

        // Audit tanpa kunci jawaban dan tanpa path privat.
        return ActionResult::ok(data: ['id' => $naskah->id, 'versi' => $versi], subject: $naskah, before: ['status' => $status->value, 'versi' => $versi - 1],
            after: ['status' => 'dikirim', 'versi' => $versi, 'sha256' => $sha, 'kunci_pg' => ! empty($input['kunci_pg'])], message: "Naskah {$jadwal->mapel->nama} versi {$versi} terkirim.");
    }

    /** @return array<int, string> nomor → kunci huruf besar */
    public static function urai(string $teks): array
    {
        preg_match_all('/(\d{1,3})\s*[\.\-:]?\s*([A-Ea-e])/', $teks, $m, PREG_SET_ORDER);
        $kunci = [];

        foreach ($m as [, $no, $huruf]) {
            $kunci[(int) $no] = strtoupper($huruf);
        }

        ksort($kunci);

        return $kunci;
    }
}
