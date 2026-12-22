---
paths:
  - 'app/**'
---

# App

## Translate with trans(), in both languages
Interface strings are short dotted keys, such as `trans('admin/hardware/message.some_key')`, in `resources/lang/<locale>/`. Add each new key to `en-US` and `es-CO`: a key missing in Spanish shows up in English. The codebase does not use `__()`.
