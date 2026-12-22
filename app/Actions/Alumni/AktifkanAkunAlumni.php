<?php

namespace App\Actions\Alumni;

use App\Actions\Action;
use App\Actions\Akun\MintaSetelUlangSandi;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\Alumni;
use App\Models\Santri;
use App\Models\User;
use App\Support\AksesAkun;
use App\Support\AksesUnit;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/** Memberi alumni akun Portal, satuan atau massal (Tahap 12D-2, D-185). R2. Akun lama hanya ditambah peran; akun baru bersandi acak yang tidak pernah ditampilkan dan disetel lewat tautan email. Email/HP yang sudah dipakai akun lain hanya dilaporkan, tidak ditautkan. */
final class AktifkanAkunAlumni extends Action
{
    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Aktifkan akun alumni';
    }

    public function permission(): string
    {
        return 'alumni.akun';
    }

    public function feature(): string
    {
        return 'alumni';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && AksesAkun::bolehBeriPeran($actor, 'alumni')
            && Alumni::query()->whereIn('id', array_filter((array) ($input['alumni_ids'] ?? []), is_numeric(...)))->pluck('unit_id')->every(fn (?int $u): bool => AksesUnit::boleh($actor, $u));
    }

    public function rules(array $input): array
    {
        return ['alumni_ids' => ['required', 'array', 'min:1', 'max:200'], 'alumni_ids.*' => ['integer', 'distinct', 'exists:alumni,id,deleted_at,NULL']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $sandi = Hash::make(Str::password(40)); // satu hash per batch, rahasianya langsung dibuang (D-025)
        $hasil = ['ditambah_peran' => [], 'dibuat' => [], 'bentrok' => [], 'tanpa_email' => []];

        foreach (Alumni::query()->whereIn('id', $input['alumni_ids'])->lockForUpdate()->get() as $a) {
            $hasil[$this->aktifkan($a, $sandi)][] = $a->nama;
        }

        $siap = count($hasil['dibuat']) + count($hasil['ditambah_peran']);
        $peringatan = [];

        if ($hasil['bentrok'] !== []) {
            $peringatan[] = 'Email atau HP sudah dipakai akun lain: '.implode(', ', $hasil['bentrok']).'.';
        }

        if ($hasil['tanpa_email'] !== []) {
            $peringatan[] = 'Belum punya email, kirimi tautan tracer saja: '.implode(', ', $hasil['tanpa_email']).'.';
        }

        return ActionResult::ok(data: $hasil, before: [], after: array_map(count(...), $hasil), warnings: $peringatan,
            message: "{$siap} akun alumni aktif. ".implode(' ', $peringatan));
    }

    /** @return 'ditambah_peran'|'dibuat'|'bentrok'|'tanpa_email' */
    private function aktifkan(Alumni $a, string $sandi): string
    {
        $santri = $a->santri_id === null ? null : Santri::query()->withoutGlobalScopes()->find($a->santri_id);
        $user = User::query()->find($a->user_id ?? $santri?->user_id);

        if ($user !== null && Alumni::query()->withTrashed()->where('user_id', $user->id)->where('id', '!=', $a->id)->exists()) {
            return 'bentrok';
        }

        if ($user === null) {
            if (blank($a->email)) {
                return 'tanpa_email';
            }

            $email = mb_strtolower((string) $a->email);

            if (User::withTrashed()->where('email', $email)->orWhere(fn ($q) => $q->whereNotNull('phone')->where('phone', (string) $a->phone))->exists()) {
                return 'bentrok';
            }

            $user = User::query()->create(['name' => $a->nama, 'email' => $email, 'phone' => $a->phone, 'password' => $sandi, 'status' => User::STATUS_AKTIF, 'wajib_ganti_sandi' => true]);

            if ($a->unit_id !== null) {
                $user->units()->sync([$a->unit_id]);
            }

            MintaSetelUlangSandi::kirimTautan($user);
            $santri?->forceFill(['user_id' => $user->id])->save();
            $status = 'dibuat';
        }

        $user->assignRole('alumni');
        $a->forceFill(['user_id' => $user->id])->save();

        return $status ?? 'ditambah_peran';
    }
}
