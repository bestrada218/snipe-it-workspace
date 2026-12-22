---
paths:
  - 'resources/views/**'
---

# Views

## Translate with trans(), in both languages
Use `trans('general.some_key')` with keys from `resources/lang/<locale>/`, added to `en-US` and `es-CO`. The codebase does not use `__()`.

## Blade composition: layouts plus anonymous components
Pages `@extends` a layout. Reusable markup is an anonymous Blade component: a file in `resources/views/components/` declaring `@props([...])`, used as `<x-name />`.

Do not create class-based components — there is no `app/View/Components` directory.

## Bootstrap 3 and Chart.js 2
The interface is AdminLTE 2 on Bootstrap 3, so Bootstrap 4 and 5 classes do nothing. Charts use Chart.js 2.9 (`horizontalBar`, not `indexAxis`) with the colours of `Helper::defaultChartColors()`. Livewire is only for discrete widgets; a page is a Blade view with a controller.

## `$snipeSettings` is already in every view
`SettingsServiceProvider` shares it. Do not pass `Setting::getSettings()` from the controller.

## Select2 lists
A `class="js-data-ajax"` select with `data-endpoint="hardware|licenses|..."` is initialised by `snipeit.js`, which sends `data-company-id` as `companyId` and `data-asset-status-type` as `statusType`.

## Returning to the person after a checkout
`Helper::getRedirectOption()` goes back to the assigned user only if the form sends `redirect_option=target`, `checkout_to_type=user` and `assigned_user`.
