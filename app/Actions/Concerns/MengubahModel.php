<?php

namespace App\Actions\Concerns;

use BackedEnum;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * Isi model, simpan, dan kembalikan before/after hanya untuk kolom yang berubah (untuk audit).
 */
trait MengubahModel
{
    /**
     * @param  array<string, mixed>  $data
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    protected function ubahModel(Model $model, array $data): array
    {
        $model->fill($data);

        $before = [];
        $after = [];

        foreach (array_keys($model->getDirty()) as $key) {
            $before[$key] = self::nilaiAudit($model->getOriginal($key));
            $after[$key] = self::nilaiAudit($model->getAttribute($key));
        }

        if ($after !== []) {
            $model->save();
        }

        return [$before, $after];
    }

    /**
     * Atribut model sebagai nilai audit sederhana.
     *
     * @param  list<string>  $keys
     * @return array<string, mixed>
     */
    protected function nilaiModel(Model $model, array $keys): array
    {
        $values = [];

        foreach ($keys as $key) {
            $values[$key] = self::nilaiAudit($model->getAttribute($key));
        }

        return $values;
    }

    protected static function nilaiAudit(mixed $value): mixed
    {
        return match (true) {
            $value instanceof BackedEnum => $value->value,
            $value instanceof DateTimeInterface => $value->format('Y-m-d'),
            default => $value,
        };
    }
}
