---
paths:
  - 'app/View/Presenters/**'
---

# Presenters

## View models and presenters only receive prepared data
Write view models and presenters as readonly classes that receive prepared data. Do not depend on Eloquent models, Actions, infrastructure services, API clients or document extractors here.
