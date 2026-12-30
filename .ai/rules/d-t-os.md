---
paths:
  - 'app/DTOs/**'
---

# D T Os

## DTOs are plain final readonly classes
Write DTOs as plain `final readonly` classes with promoted constructor properties, not with a data package. When a DTO is serialized, implement `JsonSerializable` and have `jsonSerialize()` return `toArray()`.
