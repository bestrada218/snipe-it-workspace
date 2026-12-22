<?php

namespace App\Services;

use App\Models\Location;

/**
 * A location that numbers its own asset tags: LL of XX-LL-PP-KKK. It has a
 * code and is inside a state, the outermost location with a code. Read from
 * the location tree by AssetTagCodes; there is nothing else to keep in step.
 */
final readonly class AssetTagSite
{
    public int $id;

    public int $location_id;

    public string $code;

    public string $stateCode;

    public string $stateName;

    public bool $active;

    public function __construct(public Location $location, Location $state)
    {
        $this->id = $this->location_id = (int) $location->id;
        $this->code = $location->tag_code;
        $this->stateCode = $state->tag_code;
        $this->stateName = $state->name;
        $this->active = $location->tag_code_active && $state->tag_code_active;
    }

    /** XX-LL, the start of every tag of this location. */
    public function prefix(): string
    {
        return $this->stateCode.'-'.$this->code;
    }

    /** Key of a type's numbering at this location in asset_tag_sequences. */
    public function scope(string $type): string
    {
        return $this->prefix().'-'.$type;
    }

    public function name(): string
    {
        return $this->location->name;
    }
}
