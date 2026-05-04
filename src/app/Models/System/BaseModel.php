<?php

namespace App\Models\System;

use App\Http\Traits\UtalityTraits;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

abstract class BaseModel extends Model
{
    use UtalityTraits;

    const STATUS_ACTIVE = false;

    const STATUS_DELETED = true;

    const STATUS_MARKED = true;

    const STATUS_UNMARKED = false;

    /**
     * {@inheritDoc}
     *
     * Convert created_at to Asia/Tokyo timezone.
     *
     * @param  mixed  $value
     * @return string
     */
    public function getCreatedAtAttribute($value)
    {
        return Carbon::parse($value)->setTimezone(config('app.timezone', 'Asia/Tokyo'))->format('Y-m-d H:i:s');
    }

    /**
     * {@inheritDoc}
     *
     * @param  mixed  $value
     * @return string
     */
    public function getUpdatedAtAttribute($value)
    {
        return Carbon::parse($value)->setTimezone(config('app.timezone', 'Asia/Tokyo'))->format('Y-m-d H:i:s');
    }
}
