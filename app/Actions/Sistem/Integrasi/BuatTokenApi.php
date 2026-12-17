<?php

namespace App\Actions\Sistem\Integrasi;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Api\Skop;
use App\Models\TokenApi;
use App\Models\User;
use App\Support\Peran;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Buat token REST API v1 untuk seorang pengguna staf (D-120). Nilai token hanya dikembalikan SEKALI di
 * `data.token`; yang tersimpan hanya hash-nya. Izin token tidak pernah melebihi pemiliknya.
 * R3: tidak tersedia untuk AI agent (SPEC §13.5 "ubah pengaturan integrasi & token").
 *
 * Input: user_id, nama, skop[], berlaku_hari (1–90), ip_diizinkan[]?, catatan?
 */
final class BuatTokenApi extends Action
{
    public function risk(): Risk
    {
        return Risk::R3;
    }

    public function title(): string
    {
        return 'Buat token API';
    }

    public function permission(): string
    {
        return 'api.kelola';
    }

    public function prepare(array $input): array
    {
        if (is_string($input['ip_diizinkan'] ?? null)) {
            $input['ip_diizinkan'] = preg_split('/[\s,]+/', $input['ip_diizinkan'], -1, PREG_SPLIT_NO_EMPTY) ?: [];
        }

        return $input;
    }

    public function rules(array $input): array
    {
        return [
            'user_id' => ['required', 'integer', Rule::exists('users', 'id')->whereNull('deleted_at')],
            'nama' => ['required', 'string', 'min:3', 'max:100'],
            'skop' => ['required', 'array', 'min:1'],
            'skop.*' => ['string', 'distinct', Rule::in(Skop::kode())],
            'berlaku_hari' => ['required', 'integer', 'between:1,'.(int) config('nuqth.api.token_maks_hari', 90)],
            'ip_diizinkan' => ['nullable', 'array', 'max:20'],
            'ip_diizinkan.*' => ['string', 'max:64', function (string $atribut, mixed $nilai, \Closure $gagal): void {
                if (! is_string($nilai) || ! self::ipSah($nilai)) {
                    $gagal('Alamat IP/CIDR tidak valid.');
                }
            }],
            'catatan' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $pemilik = User::query()->findOrFail((int) $input['user_id']);

        if (! $pemilik->isActive() || ! $pemilik->getRoleNames()->contains(fn (string $r): bool => Peran::bolehPanel($r))) {
            throw ValidationException::withMessages(['user_id' => 'Token hanya untuk akun staf yang aktif (bukan santri/wali/alumni).']);
        }

        $skop = array_values(array_unique(array_map('strval', (array) $input['skop'])));
        $baru = $pemilik->createToken((string) $input['nama'], $skop, now()->addDays((int) $input['berlaku_hari'])->endOfDay());

        /** @var TokenApi $token */
        $token = $baru->accessToken;
        $token->forceFill([
            'ip_diizinkan' => array_values((array) ($input['ip_diizinkan'] ?? [])) ?: null,
            'catatan' => $input['catatan'] ?? null,
            'created_by' => $actor->userId,
        ])->save();

        $efektif = Skop::izinEfektif($pemilik, $skop);
        $tanpaIzin = array_values(array_filter($skop, fn (string $s): bool => Skop::semua()[$s]['izin'] !== [] && array_intersect(Skop::semua()[$s]['izin'], $efektif) === []));

        return ActionResult::ok(
            data: ['id' => $token->id, 'token' => $baru->plainTextToken, 'kedaluwarsa_pada' => $token->expires_at?->toDateTimeString()],
            warnings: $tanpaIzin === [] ? [] : ['Pemilik tidak punya izin untuk skop: '.implode(', ', $tanpaIzin).'. Endpoint skop itu akan ditolak.'],
            subject: $token,
            before: [],
            after: ['nama' => $token->name, 'pemilik' => $pemilik->id, 'skop' => $skop, 'kedaluwarsa_pada' => $token->expires_at?->toDateTimeString(), 'ip_diizinkan' => $token->ip_diizinkan],
            message: 'Token dibuat. Salin sekarang: token tidak dapat ditampilkan lagi.',
        );
    }

    public static function ipSah(string $nilai): bool
    {
        [$ip, $mask] = array_pad(explode('/', $nilai, 2), 2, null);

        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return false;
        }

        $maks = str_contains((string) $ip, ':') ? 128 : 32;

        return $mask === null || (ctype_digit($mask) && (int) $mask <= $maks && IpUtils::checkIp((string) $ip, $nilai));
    }
}
