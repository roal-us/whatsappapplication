<?php

namespace App\Models\Concerns;

use App\Support\OpaqueId;
use Illuminate\Database\Eloquent\Builder;

use Illuminate\Database\Eloquent\Relations\Relation;

trait HasOpaqueRouteKey
{
    public function getRouteKey(): string
    {
        return OpaqueId::encode($this->getKey(), $this->getTable());
    }

    public function resolveRouteBindingQuery($query, $value, $field = null): Relation|Builder
    {
        if ($field !== null && $field !== $this->getRouteKeyName()) {
            return parent::resolveRouteBindingQuery($query, $value, $field);
        }

        // Numeric links remain valid during migration, but every generated URL is opaque.
        $id = is_string($value) && ctype_digit($value)
            ? (int) $value
            : OpaqueId::decode((string) $value, $this->getTable());

        return $query->where($this->qualifyColumn($this->getRouteKeyName()), $id ?? -1);
    }
}
