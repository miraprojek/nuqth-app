<?php

namespace App\Models\Concerns;

use App\Agent\ActorContext;
use Illuminate\Database\Eloquent\Model;

/**
 * Mengisi created_by / updated_by dari Actor yang sedang berjalan (SPEC §7: semua tabel bisnis).
 *
 * @mixin Model
 */
trait HasPembuat
{
    protected static function bootHasPembuat(): void
    {
        static::creating(function (Model $model): void {
            $userId = self::pembuatSaatIni();
            $model->setAttribute('created_by', $model->getAttribute('created_by') ?? $userId);
            $model->setAttribute('updated_by', $model->getAttribute('updated_by') ?? $userId);
        });

        static::updating(function (Model $model): void {
            $model->setAttribute('updated_by', self::pembuatSaatIni());
        });
    }

    private static function pembuatSaatIni(): ?int
    {
        $actor = ActorContext::current();

        if ($actor !== null) {
            return $actor->userId;
        }

        $id = auth()->id();

        return is_int($id) ? $id : null;
    }
}
