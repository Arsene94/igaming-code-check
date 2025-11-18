# Translation Batch API

Pe lângă comanda CLI `php artisan translations:sync`, aplicația expune endpoint-uri REST pentru a porni și monitoriza sincronizarea traducerilor folosind motorul OpenAI.

## Configurare OpenAI și retry

- Setează `OPENAI_API_KEY` și (opțional) `OPENAI_REQUEST_TIMEOUT` pentru clientul global OpenAI.
- Motorul de traducere folosește și variabilele `TRANSLATION_OPENAI_TIMEOUT`, `TRANSLATION_OPENAI_ATTEMPTS` și `TRANSLATION_OPENAI_RETRY_SLEEP` (milisecunde) pentru a controla timeout-ul, numărul de reîncercări și backoff-ul dintre apeluri. Valorile implicite sunt 90s, 3 încercări și 1500ms.
- Erorile de tip timeout (`cURL error 28`, `timed out`) declanșează reîncercări automate înainte de a marca jobul drept eșuat. Mesajele sunt logate și stocate în `translation_states` pentru audit.

## Trigger batch translations for all entities

`GET /api/translate/all/{lang}`

Queuează traduceri OpenAI pentru fiecare entitate înregistrată în `config/translation.php` (mașini, taxonomii flotă, servicii, taxe, oferte, blog, FAQ, șabloane de mail etc.). Pentru fiecare model sunt analizate hash-urile din `translation_states`; doar conținutul modificat sau lipsă este retrimis spre traducere, fără a suprascrie override-urile marcate ca „manual”. Joburile rulează în fundal pe coada configurată via `DACARS_TRANSLATION_QUEUE`.

- **Permission**: `translations.run_all`
- **URL params**:
  - `lang` – target language code (letters, numbers, dash or underscore, e.g. `en`, `de-de`). Must differ
    from the configured source language (`dacars.translation_source_language`).
- **Headers**: `Authorization: Bearer {token}`

### Response

```json
{
  "data": {
    "job_id": "7f8c7629-87bb-4d30-a7b5-5e8d4f648a37",
    "status": "queued",
    "language": "en",
    "status_url": "https://dacars.test/api/translate/all/en/status/7f8c7629-87bb-4d30-a7b5-5e8d4f648a37"
  }
}
```

- Endpoint-ul răspunde cu `202 Accepted`; folosește `status_url` pentru polling (vezi mai jos).
- Starea jobului este păstrată în cache timp de 24h; un `404` ulterior indică faptul că jobul nu mai este disponibil dar probabil s-a finalizat.
- Joburile sunt trimise pe coada definită în `dacars.translation_queue` (implicit `translations`).

### Errors

- `422` if the OpenAI API key is not configured, the language code is invalid, or it matches the source language.
- `401` if the caller is unauthenticated.
- `403` if the authenticated user lacks the `translations.run_all` permission (skipped in test environment).

## Check batch status

`GET /api/translate/all/{lang}/status/{job}`

Returns the latest state for a queued translation job. Only jobs created within the last 24 hours are retained.

- **Permission**: `translations.run_all`
- **URL params**:
  - `lang` – language that was used when the batch was queued.
  - `job` – UUID returned by the queueing endpoint.

### Response

```json
{
  "data": {
    "status": "completed",
    "language": "en",
    "queued_at": "2025-10-10T12:00:00+00:00",
    "started_at": "2025-10-10T12:00:05+00:00",
    "finished_at": "2025-10-10T12:01:31+00:00",
    "summary": {
      "queued_records": 148,
      "definitions": {
        "car": 42,
        "blog_post": 18,
        "faq": 12,
        "offer": 6
      }
    }
  }
}
```

- `status` poate fi `queued`, `running`, `completed` sau `failed`.
- Câmpul `summary` este disponibil după finalizarea jobului și raportează câte modele au fost trimise per definiție.

### Errors

- `404` if the job is missing or expired from cache.
- `403` / `401` follow the same semantics as the queueing endpoint.

## CLI alternative: `php artisan translations:sync`

Comanda Artisan folosește același registru ca endpoint-ul API pentru a încărca traducerile lipsă. Opțiuni importante:

- `--model=blog_post,faq` – limitează sincronizarea la anumite chei din `config/translation.php`.
- `--language=es,it` – traduce doar în limbile specificate.
- `--force` – retraduce conținutul chiar dacă hash-urile coincid (override-urile marcate `is_manual` rămân protejate).

Comanda produce același tip de joburi `TranslateContentJob`, astfel încât worker-ele trebuie să ruleze în continuare pe coada `translations`.
