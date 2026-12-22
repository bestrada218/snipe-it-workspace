# Locations and inventory

How locations are organized, what a storage location is, how inventory modules are turned on and renamed, and how a group is limited to a location.

## Locations as a tree

Locations can be organized in a hierarchy, such as **region → site → warehouse**. Each location can have a **parent location**. [Settings → Locations](route:locations.index)

The tree is used in several places:

- [Asset tags](help:asset-tags) start with the codes of a state and of a location inside it. Each location has a field for its code, apart from its name.
- For internal storage in [returns](help:returns), choose an eligible location at the deepest level.
- A group limited to a location also sees the locations under it.

## Storage locations

When editing a location, the **Storage / warehouse** box marks it as a warehouse or store room. What is in a storage location counts as **stored**, not **installed and in use**.

A fixed asset can be installed at a site or stored in a warehouse. Location-based modules show installed assets separately from warehouse stock.

The external provider warehouse location, for returns, must be marked as storage.

## Adding fixed assets in bulk

[Add in bulk](route:hardware.batch.create) registers what is installed at a location without knowing every detail yet, for example 5 cameras, 3 speakers and 10 access points:

1. Choose the **state** and the **location**.
2. Write the **quantity** and choose the **type**. Use **Add another type of item** for each kind.
3. Check the tags that will be created and save. All the items are added, or none.

They show at the location right away and wait in **To complete**, which can be filtered by location. Items for people are added with **New asset** instead.

### Completing them

Open an item from **To complete**. The top of the form lists what is missing, and those fields are marked **Missing**:

- The **model**, always.
- The **serial number** and the custom fields, only when the chosen model requires them.

You can save with some of them still missing: what you typed is kept and the item stays in the list. It leaves the list when nothing is missing.

## Importing assets from a CSV

[Import from CSV](route:hardware.csv.create) adds many assets at once:

1. Download the template. Its headings say which columns are **required** and which are **optional**.
2. Write one asset per row and save the file as CSV.
3. Upload it and check the result: what will be added, what is repeated and what has errors.
4. Confirm.

**It only adds.** With 10 assets, a file with 10 new ones leaves you with 20. Rows whose tag or serial number already exists are left out, and existing assets are never changed. If anything fails, nothing is saved. You can download the rows that were not added, with the reason, to fix them.

## Finding assets

- The general list leaves out **fixed assets**, which have their own page. Turn on **Include fixed assets** to see everything together.
- **Filters** lets you choose several statuses and several locations. A location includes the ones inside it.
- Click the person or location that has an item to see everything assigned to them.

<!-- admin-only -->

## Inventory modules

In **Settings → General → Inventory modules** a superadmin can:

- **Turn each inventory type on or off** (accessories, consumables, components, licenses…). Turning a module off hides it from the menu; its records are kept.
- **Rename** a module to the name the team uses.

### Location-based modules

On the same page, **Location-based modules → Add a module** creates a list of its own in the Inventory menu, for example **Fixed assets**:

| Field | What it does |
| --- | --- |
| **Name** | How it appears in the menu. |
| **Location** | Limits the list to that location (and the ones under it). Blank: all. |
| **Categories** | Only assets of those categories (e.g. TVs and projectors). Blank: all. |

The module lists the assets **assigned to a location** that match, leaving out storage locations.

## Groups limited to a location

In the admin page (the gear at the top right) → **Groups**, when editing a group, the **Location scope** field limits what its members can see and do to one location and the ones under it.

- Leave it blank for no location limit.
- The group's permissions (view, create, check out…) are set below as usual.
- Choosing a location outside the scope is refused.

<!-- end-admin-only -->
