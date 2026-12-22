---
paths:
  - 'app/Http/Controllers/**'
---

# Controllers

## No DTOs or repository layer
Controllers build Eloquent queries inline and pass models, collections, and arrays around. There are no DTO or repository classes — do not introduce them. When a controller method gets heavy, extract a single operation to an Action, display logic to a Presenter, and rules shared by several screens to a class in `app/Services`.
