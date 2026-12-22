<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A tag an item had before it was changed in bulk.
 *
 * @property string $tag
 */
class AssetTagAlias extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['item_type', 'item_id', 'tag'];
}
