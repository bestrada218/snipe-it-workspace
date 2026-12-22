---
paths:
  - 'app/Http/Controllers/Api/**'
---

# Api

## Shape models with a transformer
Do not return raw model attributes: they skip the permission checks and formatting the interface relies on. Use the class in `app/Http/Transformers/`, e.g. `(new AssetsTransformer)->transformAssets($assets, $total)`, where `$total` is the count before paging.

## Wrap API responses in the standard envelope
Every API response goes through the shared envelope:

`return response()->json(Helper::formatStandardApiResponse('success', $payload, trans('...')));`

Use `'error'` with a `null` payload for failures, and a translation key for the message. The project has no Eloquent API Resources.

## Page API lists with offset and limit
API list endpoints (`index()`) page with `offset`/`limit` request params, resolved through the container as `app('api_offset_value')` and `app('api_limit_value')`, then applied with `->skip($offset)->take($limit)->get()`.

Do not use `paginate()`, `simplePaginate()`, or `cursorPaginate()` there.

## Select2 endpoints are the pagination exception
`selectlist()` methods must return a `LengthAwarePaginator`. `SelectlistTransformer::transformSelectlist()` type-hints one and derives select2's `pagination.more`, `total_count`, and `page_count` from `currentPage()`, `lastPage()`, `perPage()`, and `total()`, which drives select2's infinite scroll. A skip/take collection cannot be passed to it.

Use `->paginate(50)`:

```php
$users = $users->paginate(50);

return (new SelectlistTransformer)->transformSelectlist($users);
```

When the results have to be sorted or formatted as a collection first, `->get()` and wrap with `Helper::paginateCollection()`, which builds the paginator from `app('api_current_page')` and `app('api_limit_value')`:

```php
$companies = $companies->orderBy('name', 'ASC')->get();
// ...sorting/formatting...

return (new SelectlistTransformer)->transformSelectlist(Helper::paginateCollection($sorted));
```

## Company filter in selectlist()
With full multiple company support on, `selectlist()` endpoints narrow the results to the `companyId` parameter, which `snipeit.js` sends from the `data-company-id` attribute of the select:

```php
if ((Setting::getSettings()->full_multiple_companies_support == '1') && ($request->filled('companyId'))) {
    $query->where('table.company_id', $request->input('companyId'));
}
```
