---
paths:
  - 'app/Actions/**'
---

# Actions

## Use cases are Action classes with handle()
Put each use case in an Action class, grouped in a feature folder, and expose it through a public `handle()` method. Do not use `execute()` or `__invoke()` for actions.
