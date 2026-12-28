<?php

namespace App\Models\Concerns;

use App\Models\Company;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;

trait BelongsToCompany
{
    protected static function bootBelongsToCompany(): void
    {
        static::addGlobalScope('company', function (Builder $query): void {
            if (app()->runningInConsole() && ! app()->runningUnitTests()) {
                return;
            }
            $id = Auth::check() ? Auth::user()->activeCompanyId() : null;
            if ($id) {
                $query->where($query->qualifyColumn('company_id'), $id);
            }
        });

        static::creating(function ($model): void {
            $model->company_id ??= Auth::check() ? Auth::user()->activeCompanyId() : null;
        });
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
