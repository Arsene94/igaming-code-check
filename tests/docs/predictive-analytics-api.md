# Predictive Analytics API

Endpoints under `/api/analytics/predictive` provide AI-assisted demand forecasts and fleet strategy recommendations generated from the latest 12 months of booking and cashflow activity. Responses are produced in Romanian via OpenAI's `gpt-4o-mini` model and require `OPENAI_API_KEY` to be configured in the environment.

## Endpoints

### `GET /api/analytics/predictive/forecast`

Returns the predicted demand per car category for the upcoming month. Forecasts combine an OpenAI response with a locally
calculated projection that factors in fleet size, historical utilisation, ROI, competitive pressure, flight price trends and
seasonality. Each entry now includes the human-readable confidence level string and the qualitative analysis factors required
by the OpenAI prompt.

**Response example**

```json
[
  {
    "month": "2025-11",
    "category": "SUV",
    "predicted_demand": 42,
    "confidence_level": "93%",
    "analysis_factors": [
      "număr actual de mașini disponibile: 8",
      "gradul mediu de utilizare istoric: 74%",
      "trend cerere anii anteriori: +12% YoY",
      "evoluția prețurilor biletelor de avion: +6%",
      "context concurențial: scădere ofertă concurenți",
      "sezon: creștere de +15% față de luna anterioară"
    ]
  },
  {
    "month": "2025-11",
    "category": "Compact",
    "predicted_demand": 68,
    "confidence_level": "91%",
    "analysis_factors": [
      "număr actual de mașini disponibile: 14",
      "gradul mediu de utilizare istoric: 69%",
      "trend cerere anii anteriori: +8% YoY",
      "evoluția prețurilor biletelor de avion: stabil",
      "context concurențial: promoții moderate",
      "sezon: cerere constantă"
    ]
  }
]
```

### `GET /api/analytics/predictive/recommendations`

Returns fleet recommendations with detailed buy/sell actions based on utilization and ROI trends. Buying suggestions include the exact model, year, mileage ceiling and a sourcing link for modest budgets, while selling suggestions identify the existing vehicle and its registration plate.

**Response example**

```json
{
  "buy": [
    "Ford Focus 2021 — ROI 24,8 %, utilizare 78,0 %, cost achiziție 18.500 €, max 120.000 km recomandați, vezi https://www.autovit.ro/autoturisme?q=Ford%20Focus%202021"
  ],
  "sell": [
    "Renault Clio 2016 (B 12 ABC) — utilizare 23,0 %, ROI 4,5 %, venit 5.320 €, cheltuieli 2.140 €"
  ]
}
```

### `GET /api/analytics/predictive/context`

Returns a strategic context overview (executive summary, opportunities, risks, and recommended actions) synthesised from the past 12 months of bookings, cashflows, and car-level performance.

**Response example**

```json
{
  "rezumat": "În ultimele 12 luni ...",
  "oportunitati": ["Achiziție recomandată: ..."],
  "riscuri": ["Subperformanță identificată: ..."],
  "actiuni": ["Actualizează strategia de prețuri ..."]
}
```

## Dataset summarised in the prompt

The predictive engine compiles, for each month and category in the last 12 months:

- reservation count
- total revenue and car-specific expenses (via `dacars_car_cashflows`, filtrate pe `expense_type = car`)
- utilization rate (rented days vs. available days)
- ROI calculated from acquisition costs and net margin

This summary is embedded into the OpenAI prompt so that the generated output reflects both booking performance and cost
structure. Additionally, the local forecast model re-weights the results using configurable market factors (`config/services.php`
→ `predictive.market_factors`) and imposes a minimum confidence floor (`predictive.demand_confidence_floor`).

