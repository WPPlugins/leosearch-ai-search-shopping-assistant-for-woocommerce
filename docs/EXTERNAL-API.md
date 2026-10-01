# LeoSearch External API

Enable the API under **Integrations > External App API**. Send the generated key using the `X-LeoSearch-Key` header or a Bearer authorization header.

## Search

`GET /wp-json/leosearch/v1/external/search?q=black+dress&limit=12`

## Assistant

`POST /wp-json/leosearch/v1/external/assistant`

JSON body:

```json
{"message":"Show black dresses under $500","history":[]}
```

Rotate compromised keys immediately from the Integrations tab.
