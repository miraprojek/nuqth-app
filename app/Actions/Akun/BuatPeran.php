<?php

namespace App\Actions\Akun;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Support\Peran;
use App\Support\Settings;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Role;

/**
 * Membuat peran buatan pondok dengan izin pilihan (SPEC §5). R3.
 * Peran buatan dianggap istimewa & staf (Peran::istimewa / Peran::bolehPanel).
 */
final class BuatPeran extends Action
{
    public function __construct(private readonly Settings $settings) {}

    public function risk(): Risk
    {
        return Risk::R3;
    }

    public function title(): string
    {
        return 'Tambah peran';
    }

    public function permission(): string
    {
        return 'peran.update';
    }

    public function prepare(array $input): array
    {
        if (isset($input['name']) && is_string($input['name'])) {
            $input['name'] = mb_strtolower(trim($input['name']));
        }

        return $input;
    }

    public function rules(array $input): array
    {
        return [
            'name' => ['required', 'string', 'max:50', 'regex:/^[a-z][a-z0-9_]*$/', Rule::unique('roles', 'name')],
            'label' => ['required', 'string', 'max:50'],
            'permissions' => ['sometimes', 'array'],
            'permissions.*' => ['string', 'distinct', Rule::in(Peran::semuaIzin())],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        /** @var list<string> $izin */
        $izin = array_values($input['permissions'] ?? []);
        sort($izin);

        $role = Role::query()->create(['name' => (string) $input['name'], 'guard_name' => 'web']);
        $role->syncPermissions($izin);
        $this->settings->set("peran.{$role->name}", (string) $input['label']);

        return ActionResult::ok(
            data: ['name' => $role->name],
            subject: $role,
            before: [],
            after: ['name' => $role->name, 'label' => $input['label'], 'permissions' => $izin],
            message: "Peran {$input['label']} dibuat.",
        );
    }
}
