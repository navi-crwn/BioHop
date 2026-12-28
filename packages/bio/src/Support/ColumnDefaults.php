<?php

namespace Hop\Bio\Support;

use Illuminate\Database\Eloquent\Model;

/**
 * An emptied field arrives as null, and the columns that always hold a value refuse null: the whole save failed. Empty then
 * means "back to the default"; an emptied switch means off.
 */
class ColumnDefaults
{
    public static function fill(Model $model, array $defaults): void
    {
        foreach ($defaults as $column => $default) {
            if (array_key_exists($column, $model->getAttributes()) && $model->getAttributes()[$column] === null) {
                $model->setAttribute($column, $default);
            }
        }
    }
}
