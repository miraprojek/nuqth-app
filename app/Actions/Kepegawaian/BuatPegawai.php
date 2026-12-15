<?php

namespace App\Actions\Kepegawaian;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\JenisPegawai;
use App\Models\Pegawai;
use App\Models\User;
use App\Support\AksesAkun;
use App\Support\Telepon;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/**
 * Menambah pegawai (ustadz/tendik, SPEC §7.2). Pegawai selalu punya akun: pakai akun yang ada
 * (`user_id`) atau dibuatkan akun baru berperan ustadz/tendik di unitnya. Sandi awal tidak pernah
 * dikembalikan; bila kosong dibuat acak dan pegawai wajib menggantinya (admin memakai "Reset sandi"). R2.
 */
final class BuatPegawai extends Action
{
    use AturanPegawai, CakupanUnit, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Tambah pegawai';
    }

    public function permission(): string
    {
        return 'pegawai.create';
    }

    public function prepare(array $input): array
    {
        $input = $this->normalkanPegawai($input);

        if (array_key_exists('phone', $input)) {
            $input['phone'] = Telepon::untukValidasi($input['phone']);
        }

        if (isset($input['email']) && is_string($input['email'])) {
            $input['email'] = mb_strtolower(trim($input['email']));
        }

        return $input;
    }

    public function authorize(Actor $actor, array $input): bool
    {
        if (! parent::authorize($actor, $input)
            || ! $this->bolehUnitInput($actor, ['unit_id' => $input['unit_id'] ?? null])
            || ! $this->bolehKolomRahasiaPegawai($actor, $input)) {
            return false;
        }

        $userId = self::id($input, 'user_id');
        $user = $userId === null ? null : User::query()->find($userId);

        return $user === null || AksesAkun::bolehKelola($actor, $user);
    }

    public function rules(array $input): array
    {
        return [
            'user_id' => ['nullable', 'integer', Rule::exists('users', 'id')->whereNull('deleted_at'), Rule::unique('pegawai', 'user_id')],
            'name' => ['required_without:user_id', 'nullable', 'string', 'max:150'],
            'email' => ['required_without:user_id', 'nullable', 'email', 'max:150', Rule::unique('users', 'email')],
            'phone' => ['nullable', 'string', 'regex:'.Telepon::POLA, Rule::unique('users', 'phone')],
            'password' => ['nullable', 'string', Password::defaults()],
            ...$this->aturanPegawai(null),
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $jenis = JenisPegawai::from((string) $input['jenis']);
        $peran = $jenis === JenisPegawai::Ustadz ? 'ustadz' : 'tendik';
        $unitId = isset($input['unit_id']) ? (int) $input['unit_id'] : null;

        if (isset($input['user_id'])) {
            $user = User::query()->findOrFail($input['user_id']);
        } else {
            if (! AksesAkun::bolehBeriPeran($actor, $peran)) {
                throw ValidationException::withMessages(['jenis' => 'Anda tidak boleh memberi peran ini.']);
            }

            $user = User::query()->create([
                'name' => $input['name'],
                'email' => $input['email'],
                'phone' => $input['phone'] ?? null,
                'password' => $input['password'] ?? Str::password(24),
                'status' => User::STATUS_AKTIF,
                'wajib_ganti_sandi' => true,
            ]);
        }

        if (! $user->hasRole($peran)) {
            $user->assignRole($peran);
        }

        if ($unitId !== null) {
            $user->units()->syncWithoutDetaching([$unitId]);
        }

        $pegawai = Pegawai::query()->create([
            ...Arr::except($input, ['user_id', 'name', 'email', 'phone', 'password']),
            'user_id' => $user->id,
            'is_aktif' => true,
        ]);

        $after = $this->nilaiModel($pegawai, ['user_id', ...Pegawai::KOLOM]);

        foreach (self::KOLOM_RAHASIA_PEGAWAI as $key) {
            if (($input[$key] ?? null) !== null) {
                $after[$key] = 'diisi';
            }
        }

        return ActionResult::ok(
            data: ['id' => $pegawai->id, 'user_id' => $user->id],
            subject: $pegawai,
            before: [],
            after: $after,
            message: "Pegawai {$user->name} ditambahkan.",
        );
    }
}
