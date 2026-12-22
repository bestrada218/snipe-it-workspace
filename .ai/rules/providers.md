---
paths:
  - 'app/Providers/**'
---

# Providers

## Named validation rules live in ValidationServiceProvider
Add a new named validation rule as a `Validator::extend()` (or `extendImplicit()`) closure in `app/Providers/ValidationServiceProvider.php`, then reference it by its string name in `$rules`.

Use a rule object in `app/Rules` when the rule needs its own state or constructor arguments, as `UniqueUndeleted` and `ExternalUrl` do.

## Register observers in AppServiceProvider
Wire an observer with `Model::observe(ModelObserver::class)` in `AppServiceProvider::boot()`. Do not use the `#[ObservedBy]` attribute on the model.
