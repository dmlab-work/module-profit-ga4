# Messages and answers of Google

Copied from Google's validation server on 2026-12-22, three requests to `/debug/mp/collect` with made-up IDs and cookie
values; HTTP status 200 each time.

| File | Content |
|---|---|
| `order.request`, `order.response` | First message of an order, valid |
| `change.request`, `change.response` | Correction with a negative profit through `region1`, valid |
| `invalid.request`, `invalid.response` | Name that is not allowed |

Answers written in a test are built. Google documents 204 without a body for `/mp/collect` and shows no example of a 4xx,
429 or 5xx, nor of a validation code other than `NAME_INVALID`:
https://developers.google.com/analytics/devguides/collection/protocol/ga4/validating-events
