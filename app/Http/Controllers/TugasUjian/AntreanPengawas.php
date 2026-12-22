<?php

namespace App\Http\Controllers\TugasUjian;

use App\Actions\Ujian\CatatAmplop;
use App\Actions\Ujian\CatatPresensiTulis;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use App\Agent\Channel;
use App\Models\UjianRuangSesi;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Penerima antrean offline Mode Pengawas (Tahap 12C-2, D-155): presensi dan kejadian amplop yang ditumpuk di
 * perangkat dikirim berkelompok begitu tersambung. Tiap entri ber-UUID; jawaban per entri memberi tahu perangkat mana
 * yang boleh dihapus dari antrean (diterima atau ditolak permanen) dan mana yang dicoba lagi.
 */
final class AntreanPengawas
{
    public function __construct(private readonly ActionRunner $runner) {}

    public function __invoke(Request $request, UjianRuangSesi $ruangSesi): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $actor = Actor::fromUser($user, Channel::Web, $request->ip(), $request->userAgent());
        $data = $request->validate([
            'presensi' => ['array', 'max:300'],
            'presensi.*' => ['array'],
            'amplop' => ['array', 'max:50'],
            'amplop.*' => ['array'],
        ]);
        $jawab = ['presensi' => [], 'amplop' => []];

        try {
            if (! empty($data['presensi'])) {
                $hasil = $this->runner->run(app(CatatPresensiTulis::class), $actor, ['ujian_ruang_sesi_id' => $ruangSesi->id, 'entri' => array_values($data['presensi'])]);
                $jawab['presensi'] = $hasil->data['hasil'];
            }
        } catch (AuthorizationException) {
            return response()->json(['pesan' => 'Anda tidak bertugas di ruang ini.'], 403);
        } catch (ValidationException $e) {
            // Seluruh kelompok ditolak (BA final, di luar jendela, isi rusak): semua entri gagal permanen dengan pesan itu.
            $pesan = collect($e->errors())->flatten()->first();
            $jawab['presensi'] = array_map(fn (array $x): array => ['klien_uuid' => (string) ($x['klien_uuid'] ?? ''), 'ok' => false, 'pesan' => $pesan], $data['presensi']);
        }

        foreach ($data['amplop'] ?? [] as $a) {
            $uuid = (string) ($a['klien_uuid'] ?? '');

            try {
                $h = $this->runner->run(app(CatatAmplop::class), $actor, array_intersect_key($a, array_flip(['kode', 'kejadian', 'jumlah_ljk', 'catatan', 'klien_uuid', 'pada'])));
                $jawab['amplop'][] = ['klien_uuid' => $uuid, 'ok' => true, 'pesan' => $h->message ?: 'Amplop tercatat.', 'selisih' => $h->data['selisih'] ?? null];
            } catch (AuthorizationException) {
                $jawab['amplop'][] = ['klien_uuid' => $uuid, 'ok' => false, 'pesan' => 'Amplop bukan untuk ruang Anda.'];
            } catch (ValidationException $e) {
                $jawab['amplop'][] = ['klien_uuid' => $uuid, 'ok' => false, 'pesan' => collect($e->errors())->flatten()->first()];
            }
        }

        return response()->json($jawab);
    }
}
