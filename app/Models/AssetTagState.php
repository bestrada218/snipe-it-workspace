<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * XX of the asset tag XX-LL-KKK-PP: a state and its two letters.
 *
 * @property int $id
 * @property string $code
 * @property string $name
 * @property bool $active
 */
class AssetTagState extends Model
{
    protected $fillable = ['code', 'name', 'active'];

    protected $casts = ['active' => 'boolean'];

    /**
     * @return HasMany<AssetTagSite, $this>
     */
    public function sites(): HasMany
    {
        return $this->hasMany(AssetTagSite::class, 'state_id');
    }
}
