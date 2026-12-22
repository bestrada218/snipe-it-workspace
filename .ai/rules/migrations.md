---
paths:
  - 'database/migrations/**'
---

# Migrations

## Relationship columns without foreign keys
Relationship columns are plain `integer('other_id')`, nullable and indexed as needed; integrity is enforced in application code. Avoid `foreignId()`, `constrained()` and `->foreign()` on existing tables: the migration fails on any installation that already holds orphan rows. `accessory_stock_locations` does use them, because it is our own table and started empty.

## Repeat every attribute when changing a column
`->change()` drops the attributes it does not mention (nullable, default, unsigned, comment).
