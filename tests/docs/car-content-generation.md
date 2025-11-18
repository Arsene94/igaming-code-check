# Car content generation API

These endpoints allow administrators to backfill missing Romanian `content` fields for cars and fan out automatic translations into every locale listed in `config/translation.php` (default: English, Italian, Spanish, French, German).

## Start the generation job

`POST /api/cars/generate-missing-content`

Launches a queued job that inspects every car. Whenever the Romanian `content` column is empty, the job asks OpenAI to draft fresh marketing copy based on the car specifications and existing examples. The job immediately responds with:

```json
{
  "job_id": "<uuid>",
  "status": "queued",
  "status_url": "https://api.example.test/api/cars/generate-missing-content/status/<uuid>"
}
```

Queue workers must be running on the `translations` queue (see `DACARS_TRANSLATION_QUEUE`). Each generated Romanian draft is saved on the model, which triggers the automatic translation observers and updates the language variants tracked in `translation_states`.

## Check job status

`GET /api/cars/generate-missing-content/status/{job}`

Returns cached progress for the requested job ID. A typical successful payload looks like:

```json
{
  "job_id": "<uuid>",
  "status": "completed",
  "queued_at": "2025-02-07T10:30:55+00:00",
  "started_at": "2025-02-07T10:31:02+00:00",
  "finished_at": "2025-02-07T10:35:17+00:00",
  "processed": 42,
  "total": 42,
  "generated": 18,
  "skipped": 24,
  "failed": 0
}
```

If the cache entry expired or the identifier is unknown, the API responds with `404`.

## Required permission

Both endpoints require the `cars.generate_content` permission. The permission is included in the admin role and can be granted to other roles as needed.
