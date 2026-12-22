---
paths:
  - 'app/Policies/**'
---

# Policies

`CheckoutablePermissionsPolicy` is the base for the item types that can be checked out. Its `checkout()` and `checkin()` accept `$item = null`, so `@can('checkout', \App\Models\Asset::class)` works without an instance. Keep that signature when overriding them.
