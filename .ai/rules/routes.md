---
paths:
  - 'routes/**'
---

# Routes

- UI routes are split between `routes/web.php` and the per-entity files in `routes/web/`. Check both before adding or looking for one.
- Give every UI page a breadcrumb inline, with `->breadcrumbs(fn (Trail $trail) => ...)`: the layout prints the page trail from it.
- Some route names contain slashes instead of dots, such as `reports/depreciation` or `account/request-item`. Copy the name from the route file rather than deducing it.
