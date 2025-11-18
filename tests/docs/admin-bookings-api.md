# Admin Booking Operations API

These endpoints extend the public bookings controller with admin-only abilities such as contract rendering, advanced updates, and customer lookups. They all require a Sanctum admin token and the permissions listed below.

## Endpoint overview
| Method | URL | Description | Required permission |
| --- | --- | --- | --- |
| POST | `/api/bookings/store-contract` | Persist a booking and immediately generate a filled PDF contract. | `bookings.store_contract` |
| POST | `/api/bookings/contract/{booking?}` | Render a contract PDF from an existing booking or from ad-hoc payload data. | `bookings.generate_contract` |
| PUT | `/api/bookings/{booking}` | Update pricing, dates, customer details, services, coupon metadata, etc. | `bookings.update` |
| PUT | `/api/bookings/{booking}/update-date` | Quick helper to adjust rental start/end based on arrival/return times. | `bookings.update_date` |
| POST | `/api/bookings/{booking}/extend` | Extend the reservation end date, tracking extension pricing and payment status. | `bookings.extend` |
| DELETE | `/api/bookings/{booking}/services/{service}` | Remove an attached ancillary service and refresh totals. | `bookings.update` |
| POST | `/api/customers/get/byphone` | Search past bookings and customer records by phone fragment. | `customers.search_by_phone` |

All routes live inside the main `/api` prefix and inherit `auth:sanctum` middleware.

---

## POST `/api/bookings/store-contract`
This convenience endpoint combines booking creation with PDF contract generation. The controller normalises aliases coming from the legacy admin panel (`start`, `end`, `pricePerDay`, `services`, `advance`, `advancePayment`, `withDeposit`) and forwards the payload to the regular booking `store` logic. After persistence it recalculates totals and returns the generated contract URL.

### Request body
```json
{
  "customer_name": "Maria Enache",
  "customer_email": "maria.enache@example.com",
  "customer_phone": "+40 723 555 111",
  "car_id": 17,
  "start": "2025-03-12 09:00",
  "end": "2025-03-18 09:00",
  "pricePerDay": 36,
  "services": 12,
  "advance": 100,
  "withDeposit": true,
  "coupon_code": "SPRING15",
  "coupon_amount": 15,
  "wheel_prize_discount": 20,
  "wheel_of_fortune_prize_id": 4,
  "wheel_prize": {
    "prize_id": 4,
    "wheel_of_fortune_id": 2,
    "discount_value": 20
  },
  "cnp": "2850312123456",
  "license": "B-12-XYZ"
}
```

### Response (HTTP 201)
```json
{
  "data": {
    "id": 412,
    "booking_number": "#1058821",
    "customer_id": 88,
    "customer_name": "Maria Enache",
    "customer_email": "maria.enache@example.com",
    "customer_phone": "+40 723 555 111",
    "rental_start_date": "2025-03-12T09:00:00+02:00",
    "rental_end_date": "2025-03-18T09:00:00+02:00",
    "price_per_day": 36.0,
    "total": 247.0,
    "sub_total": 216.0,
    "total_services": 12.0,
    "with_deposit": true,
    "coupon_amount": 15,
    "coupon_code": "SPRING15",
    "coupon_total_discount": 0,
    "coupon_total_discount_details": {
      "deposit": 15,
      "casco": 18
    },
    "status": "pending",
    "offers_discount": 30.0,
    "offer_fixed_discount": 10.0,
    "applied_offers": [
      {
        "id": 12,
        "title": "Weekend fără garanție",
        "offer_type": "percentage_discount",
        "offer_value": "20",
        "discount_label": "-20% reducere",
        "percent_discount_deposit": 20,
        "percent_discount_casco": 20,
        "fixed_discount_deposit": 10,
        "fixed_discount_casco": 10,
        "fixed_discount_deposit_applied": 10,
        "fixed_discount_casco_applied": 10,
        "discount_amount_deposit": 20,
        "discount_amount_casco": 20,
        "discount_amount": 20
      }
    ],
    "wheel_of_fortune_prize_id": 4,
    "wheel_prize_discount": 20.0,
    "total_before_wheel_prize": 231.0,
    "wheel_prize": {
      "wheel_of_fortune_prize_id": 4,
      "wheel_of_fortune_id": 2,
      "title": "Reducere 20 €",
      "type": "fixed_discount",
      "type_label": "Reducere fixă",
      "amount": 20,
      "description": "Voucher aplicat automat la rezervare.",
      "discount_value": 20,
      "discount_value_deposit": 20,
      "discount_value_casco": 20
    }
  },
  "message": "Booking created",
  "contract_url": "https://api.dacars.test/storage/contracts/generated/4d5fbd48-0e0a-4207-8f0b-b0fa5d5e6c6d.pdf"
}
```

`sub_total` and `sub_total_casco` keep the pre-coupon amounts so operators can see the baseline price. `discount` holds the rounded-up value that was deducted from `total`, while `coupon_amount` mirrors the operator input (for example the daily value entered for `per_day` discounts). When the discount type is `per_day` the response also surfaces `coupon_amount_per_day` and `coupon_total_discount` so both the daily value and the aggregated deduction are available to consumers.

Errors (e.g. unavailable car, invalid date range, validation failures) propagate with HTTP 422. When the selected coupon is
restricted to a specific email address or booking interval, you must also provide the matching `customer_email` and ensure the
`start`/`end` window stays inside the coupon's `valid_start_date` → `valid_end_date`; otherwise validation errors such as
`Emailul din cupon nu coincide cu cel din cererea de rezervare.` or `Cuponul nu este valabil pentru perioada selectată.` are
returned.

---

## POST `/api/bookings/contract/{booking?}`
Generates a filled PDF contract. When a `booking` ID is provided the system loads the record, recalculates the rental duration, and merges optional overrides (e.g. `cnp`, `license`). Without an ID it expects the full booking context in the request body.

### Request examples
**Existing booking:**
```json
{
  "cnp": "2850312123456",
  "license": "B-12-XYZ"
}
```

**Ad-hoc payload:**
```json
{
  "bookingNumber": "#1058821",
  "name": "Maria Enache",
  "cnp": "2850312123456",
  "license": "B-12-XYZ",
  "start": "2025-03-12 09:00",
  "end": "2025-03-18 09:00",
  "pricePerDay": 36,
  "services": 12,
  "advance": 100,
  "balance": 147,
  "deposit": 400,
  "car": {
    "name": "Dacia Jogger Expression 1.0 TCe",
    "license_plate": "IF-12-DAC",
    "fuel": { "name": "Benzină" },
    "deposit": 400
  }
}
```

### Response
```json
{
  "url": "https://api.dacars.test/storage/contracts/generated/1d1d9ad3-f38e-4d21-8f66-7c6f08c56d44.pdf"
}
```

The PDF template is chosen based on whether the booking uses a deposit (`garantie.pdf`) or CASCO-only contract (`casco.pdf`).

---

## PUT `/api/bookings/{booking}`
Full update endpoint that validates the payload with `UpdateBookingRequest`, recalculates totals, synchronises wheel prize metadata, and keeps coupon integrity. Supply only the fields you want to change.

### Sample request
```json
{
  "customer_email": "maria.enache@corp.example",
  "rental_start_date": "2025-03-13T09:00:00",
  "rental_end_date": "2025-03-19T09:00:00",
  "total_services": 24,
  "service_ids": [1, 3, 5],
  "coupon_code": "SPRING15",
  "coupon_amount": 15,
  "with_deposit": false,
  "wheel_prize_discount": 20,
  "wheel_of_fortune_prize_id": 4,
  "total_before_wheel_prize": 231,
  "wheel_prize": {
    "wheel_of_fortune_prize_id": 4,
    "wheel_of_fortune_id": 2,
    "prize_id": 4,
    "title": "Reducere 20 €",
    "type": "fixed_discount",
    "discount_value": 20,
    "discount_value_deposit": 20,
    "discount_value_casco": 20,
    "eligible": true
  },
  "offers_discount": 30,
  "offer_fixed_discount": 10,
  "applied_offers": [
    {
      "id": 12,
      "title": "Weekend fără garanție",
      "offer_type": "percentage_discount",
      "offer_value": "20",
      "discount_label": "-20% reducere",
      "percent_discount_deposit": 20,
      "percent_discount_casco": 20,
      "fixed_discount_deposit": 10,
      "fixed_discount_casco": 10,
      "fixed_discount_deposit_applied": 10,
      "fixed_discount_casco_applied": 10,
      "discount_amount_deposit": 20,
      "discount_amount_casco": 20,
      "discount_amount": 20
    }
  ],
  "status": "reserved"
}
```

### Response
```json
{
  "data": {
    "id": 412,
    "booking_number": "#1058821",
    "customer_email": "maria.enache@corp.example",
    "rental_start_date": "2025-03-13T09:00:00+02:00",
    "rental_end_date": "2025-03-19T09:00:00+02:00",
    "price_per_day": 44.0,
    "sub_total": 264.0,
    "total_services": 24.0,
    "total": 288.0,
    "coupon_amount": 15.0,
    "with_deposit": false,
    "status": "reserved",
    "wheel_prize_discount": 20.0,
    "total_before_wheel_prize": 231.0,
    "offers_discount": 30.0,
    "offer_fixed_discount": 10.0,
    "wheel_prize": {
      "wheel_of_fortune_prize_id": 4,
      "wheel_of_fortune_id": 2,
      "title": "Reducere 20 €",
      "type": "fixed_discount",
      "discount_value": 20,
      "discount_value_deposit": 20,
      "discount_value_casco": 20,
      "eligible": true
    },
    "applied_offers": [
      {
        "id": 12,
        "title": "Weekend fără garanție",
        "offer_type": "percentage_discount",
        "offer_value": "20",
        "discount_label": "-20% reducere",
        "percent_discount_deposit": 20,
        "percent_discount_casco": 20,
        "fixed_discount_deposit": 10,
        "fixed_discount_casco": 10,
        "fixed_discount_deposit_applied": 10,
        "fixed_discount_casco_applied": 10,
        "discount_amount_deposit": 20,
        "discount_amount_casco": 20,
        "discount_amount": 20
      }
    ]
  },
  "message": "Booking updated"
}
```

Availability conflicts or invalid ranges result in HTTP 422 with details such as `"car_id": "Car not available in the selected interval."`.
The same status is returned when coupon constraints fail — mismatched `customer_email` triggers `Emailul din cupon nu coincide cu
cel din cererea de rezervare.`, while changing the rental window outside `valid_start_date`/`valid_end_date` yields `Cuponul nu este
valabil pentru perioada selectată.`

`wheel_prize`, `wheel_of_fortune_prize_id` și `wheel_prize_discount` trebuie trimise împreună atunci când operatorul selectează un premiu din roata norocului pentru perioada aleasă. Resursa returnată expune și `discount_value_deposit` / `discount_value_casco` pentru a evidenția clar impactul premiului în funcție de plan. Pentru oferte, payload-ul acceptă `applied_offers` (lista ofertelor aplicate în admin), suma totală `offers_discount` și componenta fixă `offer_fixed_discount`; backend-ul normalizează reducerile (`percent_discount_*`, `fixed_discount_*`, `discount_amount_*`), sincronizează aceste valori cu promoțiile active și setează `deposit_waived` dacă oferta elimină garanția.

---

## PUT `/api/bookings/{booking}/update-date`
Lightweight helper primarily used by the operations dashboard. It expects plain arrival/return dates & times, updates the rental window, and returns the refreshed booking resource.

## POST `/api/bookings/{booking}/extend`
Extends an existing reservation beyond its current end date. The endpoint recalculates the tracked extension days, stores the price per day used for the extension and toggles whether the extra period has been paid. When the extension is unpaid the dashboard widget and the booking payload expose the additional balance via `remaining_balance`.

**Request body**

| Field | Type | Required | Description |
| --- | --- | --- | --- |
| `extended_until` | string | Yes* | ISO datetime for the new return moment. You may alternatively send `extended_until_date` plus an optional `extended_until_time` (HH:mm or HH:mm:ss). |
| `price_per_day` | number | No | Custom price per day applied to the entire extension. If omitted the booking’s original `price_per_day` is reused. |
| `paid` | boolean | Yes | Marks the extension as paid (`true`) or pending (`false`). |

`extended_until` is required unless you send the date/time split fields. The service enforces availability for the extended range and rejects values before the current end date.

**Example**

```http
POST /api/bookings/412/extend
Authorization: Bearer <token>
Content-Type: application/json

{
  "extended_until": "2025-02-22T10:00:00+02:00",
  "price_per_day": 45,
  "paid": false
}
```

**Response (excerpt)**

```json
{
  "data": {
    "id": 412,
    "booking_number": "#1058821",
    "rental_end_date": "2025-02-22T10:00:00+02:00",
    "remaining_balance": 170,
    "extension": {
      "from": "2025-02-20T09:00:00+02:00",
      "to": "2025-02-22T10:00:00+02:00",
      "days": 2,
      "price_per_day": 45,
      "total": 90,
      "paid": false,
      "remaining_payment": 90
    }
  },
  "message": "Booking extended"
}
```

Calling the endpoint again with the same `extended_until` value lets you update the payment flag or override the price per day; the service keeps the original end date of the booking as the baseline when computing extension days.

## DELETE `/api/bookings/{booking}/services/{service}`
Detaches an ancillary service from the booking and recalculates totals via `BookingService::update()`. If the specified service is not currently linked to the reservation the endpoint responds with HTTP 404. Successful requests return the refreshed `BookingResource` payload together with a confirmation message.

### Request
```json
{
  "arrivalDate": "2025-03-13",
  "arrivalTime": "10:30",
  "returnDate": "2025-03-19",
  "returnTime": "12:00"
}
```

### Response
```json
{
  "data": {
    "id": 412,
    "rental_start_date": "2025-03-13T10:30:00+02:00",
    "rental_end_date": "2025-03-19T12:00:00+02:00",
    "price_per_day": 44.0,
    "total": 288.0
  },
  "success": true
}
```

---

## POST `/api/customers/get/byphone`
Searches both the bookings table and the `dacars_customers` table for matching phone numbers (case-insensitive, partial match). Results are grouped by email address and include basic metadata.

### Request
```json
{
  "phone": "0723"
}
```

### Response
```json
[
  {
    "email": "maria.enache@example.com",
    "names": ["Maria Enache"],
    "phones": ["+40 723 555 111"],
    "latest": {
      "name": "Maria Enache",
      "phone": "+40 723 555 111",
      "created_at": "2025-02-10T10:35:00+02:00"
    }
  },
  {
    "email": null,
    "names": ["Client anonim"],
    "phones": ["0723 000 999"],
    "latest": {
      "name": "Client anonim",
      "phone": "0723 000 999",
      "created_at": null
    }
  }
]
```

When the `phone` parameter is missing or empty the controller returns an empty array.
