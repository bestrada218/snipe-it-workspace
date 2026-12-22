# Asset tags

How each tag is made, how it is built when creating an item and how its codes are managed.

## Tags per location: XX-LL-PP-KKK

Each type has its own numbering at each location, so several people can register items at the same time:

| Part | What it is | Example |
| --- | --- | --- |
| **XX** | State, two letters. | CA |
| **LL** | Location inside that state, letters only. | NC |
| **PP** | Item type. | LP (laptop), AP (access point) |
| **KKK** | Number of the item among those of its type at that location. | 001 |

`CA-NC-LP-001` is laptop 001 of location NC. `CA-NC-AP-001` (access point 001 of the same location) and `CA-SJ-LP-001` (laptop 001 of another location) can exist at the same time. The complete tag is never repeated, whatever the module.

- When creating an item, choose the **state**, the **location** and the **type**. The number fills itself in.
- If two people save the same number at once, whoever saves second gets the next one and sees a notice.
- **An item keeps its tag when it moves.** LL says where it was registered; the item page says where it is now.
- For computers, the operating system has its own field on the item page.

Your installation may still use the previous format, described below. The [asset tag guide](route:guide.asset-tags) lists the codes in use and shows administrators the steps to move to the new format.

## Previous format: XX-KKK-PP-TTT

Every inventory item carries a unique tag with four parts:

| Part | What it is | Example |
| --- | --- | --- |
| **XX** | Two-character code of the location. | HQ, BR |
| **KKK** | Global three-digit sequence. | 042 |
| **PP** | Item type. | LP (laptop), HS (headset) |
| **TTT** | Optional suffix, computers only: the operating system. | W11, MAC, LNX |

Examples: `HQ-042-LP-W11` (Windows 11 laptop at headquarters), `BR-105-HS` (headset at a branch, no suffix).

The [asset tag guide](route:guide.asset-tags) has the full list of types.

## The global sequence

- **A number identifies a single piece across the whole inventory**: assets, accessories, consumables, components and licenses share the same sequence. If `HQ-042-LP-W11` exists, `BR-042-HS` cannot.
- A number is never reused, even after the item is deleted or changes type, location or suffix.
- When two people save at the same time, **they never get the same number**: whoever saves second automatically gets the next free one and sees a notice with the final tag.
- The sequence goes up to 999.

## Building the tag when creating an item

Every module's create form has the **Build the tag** block:

1. Choose the **Location (XX)**.
2. Choose the **Type (PP)**.
3. For a laptop or desktop, choose the **Suffix (TTT)**; other types have no suffix.
4. The **Sequence (KKK)** fills itself with the next free number.

The tag is built above on its own. **The tag field cannot be typed by hand**, which prevents mistakes and repeated numbers.

### Creating several assets at once

When creating assets you can add rows to register several units of the same model in one step. Each row gets its own sequence number (the next free one, and so on).

<!-- admin-only -->

## States and locations (XX and LL)

They are the locations of the system: there is a single tree, in [Locations](route:locations.index). The name of a location and its code for asset tags are two different fields, and changing one does not affect the other. Superadministrators set the code in the form of each location:

- **State (XX)**: the outermost location with a code. Two letters, for example CA.
- **Location (LL)**: a location with a code inside that state. Two letters are suggested, but you can use as many as you need.
- **Without a code**, a location is only a place, such as a country, a floor or a room.
- **Change a code**, or move the location to another state: every tag that uses it is updated. Print those labels again.
- **Stop offering** a code to keep it out of new items. A code that tags use cannot be removed.

Then choose **XX-LL-PP-KKK** as the format for new items in **Settings → Asset Tags** ([open](route:settings.asset_tags.index)). Existing tags do not change, but the choice is permanent: no item can get a tag in the previous format afterwards.

## Moving existing tags

**Settings → Asset Tags → Move to tags per location** ([open](route:settings.asset_tag_migration.index)) updates all tags at once:

1. Check the code suggested for each group of items.
2. Keep the current numbers, or start again at 001 for each type at each location.
3. Review the list of current and new tags.
4. Confirm that the change is permanent. A backup is made first, and nothing changes if it fails.
5. Print the new labels from the same page.

> **This cannot be undone.** The only way back is to restore a [backup](help:backups) from before the change, and everything recorded after it is lost. Old backups are deleted over time: download the one made at this point if you want to keep it.

The suggestion to move to the new format ends once it is in use. If you prefer to stay with the previous one, choose **Hide this suggestion**. You can show it again in **Settings → Asset Tags**.

Assignments, history, notes and files do not change. The previous tag of each item can still be searched and scanned.

## Tag types (PP)

Types are managed in **Settings → Asset Tags → Tag types (PP)** ([open](route:settings.asset_tag_types.index)). There is also a **Manage types** link next to the tag builder.

- **Add** a type: a two-letter code and a name. Rows left blank are ignored when saving.
- **Mark which types are computers** (usually laptops and desktops). They ask for the operating system.
- **Rename a code**, for example LP → LT: every tag that uses it is updated in every module, and each item keeps the change in its history.

> A type that tags already use cannot be removed. Change its code or name instead.

## Repeated tags from old data

If data with repeated numbers was imported, an administrator can list them with `php artisan snipeit:asset-tag-duplicates`. The first record of each number keeps it and the others must be corrected.

<!-- end-admin-only -->
