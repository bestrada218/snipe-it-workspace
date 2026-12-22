<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * LL of the asset tag XX-LL-PP-KKK: the letters of one location. Each type
 * has its own KKK numbering there.
 *
 * @property int $id
 * @property int $state_id
 * @property string $code
 * @property int $location_id
 * @property bool $active
 * @property-read AssetTagState $state
 * @property-read Location|null $location
 */
class AssetTagSite extends Model
{
    protected $fillable = ['state_id', 'code', 'location_id', 'active'];

    protected $casts = [
        'state_id' => 'integer',
        'location_id' => 'integer',
        'active' => 'boolean',
    ];

    /**
     * @return BelongsTo<AssetTagState, $this>
     */
    public function state(): BelongsTo
    {
        return $this->belongsTo(AssetTagState::class, 'state_id');
    }

    /**
     * Read without the group scope: a code keeps its name for everyone, and
     * AssetTagCodes decides which sites each person may use.
     *
     * @return BelongsTo<Location, $this>
     */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'location_id')->withoutGlobalScopes();
    }

    /** XX-LL, the start of every tag of this location. */
    public function prefix(): string
    {
        return $this->state->code.'-'.$this->code;
    }

    /** Key of a type's numbering at this location in asset_tag_sequences. */
    public function scope(string $type): string
    {
        return $this->prefix().'-'.$type;
    }

    public function name(): string
    {
        return $this->location->name ?? $this->code;
    }
}
