# Track Source API

Endpointul `POST /api/track-source` permite sincronizarea manuală a datelor de atribuire
captate în front-end (UTM-uri, refereri sau sesiuni dedicate) cu backend-ul Laravel.
Răspunsurile sunt întotdeauna JSON și nu necesită autentificare.

## Contract

### POST `/api/track-source`

Trimite către backend informațiile colectate în browser. Payload-ul acceptă următoarele chei:

```json
{
  "source": "google",
  "medium": "cpc",
  "campaign": "promo-octombrie",
  "referrer": "https://www.google.com",
  "session_id": "abc123xyz"
}
```

- `source` (**obligatoriu**) – canalul detectat (`google`, `facebook`, `direct` etc.).
- `medium` – tipul traficului (`cpc`, `referral`, `email`, `display` etc.).
- `campaign` – identificatorul campaniei sau al promoției din platforma de ads.
- `referrer` – URL-ul complet al paginii care a trimis vizitatorul.
- `session_id` – ID-ul de tracking generat anterior de backend. Dacă lipsește, backend-ul
  generează unul nou și îl întoarce în răspuns.

### Răspuns 200

```json
{
  "session_id": "abc123xyz",
  "status": "tracked",
  "synced_at": "2025-01-14T12:36:42Z"
}
```

- `session_id` – ID-ul stabilit de backend, folosit de front-end pentru apeluri ulterioare.
- `status` – confirmă procesarea (`tracked`).
- `synced_at` – momentul ultimei sincronizări (ISO 8601). Câmpul lipsește dacă sincronizarea
  este omisă (de exemplu, când tabela `dacars_traffic_sources` nu este prezentă).

### Detalii de implementare

- Canalul este normalizat (lowercase, fără prefixe `http://` sau `www.`) folosind aceeași logică
  ca middleware-ul `TrackReferralSource`.
- În lipsa campaniei, numele sursei folosește fie `medium`, fie canalul normalizat.
- Backend-ul evită dublarea lead-urilor prin asocierea `session_id`-ului cu un `traffic_source_id`
  în cache timp de 30 de zile, dar și prin cookies (`dacars_source_id`).
- După sincronizare sunt setate cookies utile pentru următoarele vizite:
  `dacars_tracking`, `dacars_source`, `dacars_source_name`, `dacars_source_id`, `dacars_campaign_id`,
  `dacars_medium` și `dacars_referrer`.
- Payload-urile invalide returnează `422 Unprocessable Entity` cu detalii despre câmpurile eronate.

> Notă: endpoint-ul nu necesită autentificare, însă se recomandă trimiterea lui din aplicațiile
> client de încredere (front-end-ul public sau landing pages controlate).
