---
paths:
  - 'app/Models/**'
---

# App Models

## Cast dates as immutable
Cast date attributes to `immutable_datetime` or `immutable_date`, not `datetime` or `date`.

## Encrypt and hide private crew and flight data
Store private crew and flight data with `encrypted` or `encrypted:array` casts, and list those attributes in the model's `#[Hidden]` attribute.
