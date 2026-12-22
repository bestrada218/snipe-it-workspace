<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The state and location codes of asset tags belong to the locations
     * themselves, so there is a single tree for the whole system.
     */
    public function up(): void
    {
        Schema::table('locations', function (Blueprint $table): void {
            $table->string('tag_code', 100)->nullable();
            $table->boolean('tag_code_active')->default(true);
        });

        // Development versions of 0.4 kept them in two lists of their own.
        if (Schema::hasTable('asset_tag_states')) {
            $this->moveLists(DB::table('asset_tag_states')->orderBy('id')->get(), DB::table('asset_tag_sites')->orderBy('id')->get());
            Schema::dropIfExists('asset_tag_sites');
            Schema::dropIfExists('asset_tag_states');
        }
    }

    public function down(): void
    {
        Schema::table('locations', function (Blueprint $table): void {
            $table->dropColumn(['tag_code', 'tag_code_active']);
        });
    }

    /**
     * The locations are the ones that count: none is removed or renamed, and
     * only one that was loose is put inside its state. A state without a
     * location of its own is added.
     *
     * @param  Collection<int, object>  $states
     * @param  Collection<int, object>  $sites
     */
    private function moveLists(Collection $states, Collection $sites): void
    {
        $sites = $sites->groupBy('state_id');
        $created = [];
        $matched = [];

        foreach ($states as $state) {
            $locations = $this->locations();
            $names = [mb_strtolower($state->name), mb_strtolower($state->code)];
            $own = $sites->get($state->id, collect())->pluck('location_id');
            $above = $own->flatMap(fn ($id) => $this->ancestors((int) $id, $locations));
            $location = $locations
                ->filter(fn (object $location) => $location->tag_code === null && ! $own->contains($location->id) && in_array(mb_strtolower($location->name), $names, true))
                ->sortBy(fn (object $location) => [$above->contains($location->id) ? 0 : 1, array_search(mb_strtolower($location->name), $names, true), $location->id])
                ->first();

            $values = ['tag_code' => $state->code, 'tag_code_active' => $state->active];
            if ($location) {
                DB::table('locations')->where('id', $location->id)->update($values);
                $id = $matched[] = (int) $location->id;
            } else {
                $id = $created[] = (int) DB::table('locations')->insertGetId($values + ['name' => $state->name, 'created_at' => now(), 'updated_at' => now()]);
            }

            $locations = $this->locations();
            foreach ($sites->get($state->id, collect()) as $site) {
                $values = ['tag_code' => $site->code, 'tag_code_active' => $site->active];
                $isLoose = $locations->get($site->location_id)?->parent_id === null
                    && ! in_array((int) $site->location_id, $this->ancestors($id, $locations), true);
                if ($isLoose) {
                    DB::table('locations')->where('id', $site->location_id)->update($values + ['parent_id' => $id]);
                } elseif (in_array($id, $this->ancestors((int) $site->location_id, $locations), true)) {
                    DB::table('locations')->where('id', $site->location_id)->update($values);
                }
            }
        }

        // States that had no location go next to the others.
        $parents = DB::table('locations')->whereIn('id', $matched)->pluck('parent_id')->unique();
        if ($created !== [] && $parents->count() === 1 && $parents->first() !== null) {
            DB::table('locations')->whereIn('id', $created)->update(['parent_id' => $parents->first()]);
        }
    }

    /**
     * @return Collection<int, object>
     */
    private function locations(): Collection
    {
        return DB::table('locations')->whereNull('deleted_at')->orderBy('id')->get(['id', 'name', 'parent_id', 'tag_code'])->keyBy('id');
    }

    /**
     * @param  Collection<int, object>  $locations
     * @return list<int>
     */
    private function ancestors(int $id, Collection $locations): array
    {
        $ancestors = [];
        $parent = $locations->get($id)?->parent_id;
        while ($parent !== null && ! in_array((int) $parent, $ancestors, true)) {
            $ancestors[] = (int) $parent;
            $parent = $locations->get($parent)?->parent_id;
        }

        return $ancestors;
    }
};
