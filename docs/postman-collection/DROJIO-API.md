# DROJIO API v6

Generated from the live route table and request classes by `php artisan drojio:api-docs`. Do not edit by hand.

## Conventions

- Base path: `/api/v6`. Every response uses the envelope `{ identical_code, message, content, errors }`.
- Authentication is a bearer token. Customer: Passport access token. Vendor and rider: the app token issued at login.
- Endpoints marked **Idempotency-Key** accept (or require) the header. A repeated key with the same body replays the stored response with `Idempotent-Replayed: true`; the same key with a different body is rejected with 422.
- Errors carry a stable `errors[0].error_code`; validation failures return 422.
- Quick delivery, rider assignment, AI image enhancement and AI smart catalogue are each behind a feature flag and answer 403 `feature_disabled` while off.
- Timestamps are UTC ISO 8601. Money is a decimal string with two places.

## Vendor KYC

### `POST /api/v6/drojio/vendor/verification/documents`

- Auth: Vendor app token
- Header: `Idempotency-Key` (optional)
- Form fields (multipart):
  - `document_type` (required) - string, in:pan_card,gst_certificate,address_proof,bank_proof,business_registration
  - `document` (required) - file, mimes:jpg,jpeg,png,pdf,doc,docx, max:20480

### `GET /api/v6/drojio/vendor/verification/documents/{id}/file`

- Auth: Vendor app token

### `GET /api/v6/drojio/vendor/verification/profile`

- Auth: Vendor app token

### `PUT /api/v6/drojio/vendor/verification/profile`

- Auth: Vendor app token
- Body (JSON):
  - `business_type` (optional) - string, max:50
  - `legal_name` (optional) - string, max:255
  - `trade_name` (optional) - string, max:255
  - `registration_type` (optional) - string, in:gst,non_gst
  - `gst_number` (optional) - string, max:50
  - `pan_number` (optional) - string, max:20
  - `pan_holder_name` (optional) - string, max:255
  - `pan_dob` (optional) - string, max:20
  - `verification_mode` (optional) - string, in:online,manual,hybrid
  - `business_address_line1` (optional) - string, max:255
  - `business_address_line2` (optional) - string, max:255
  - `business_city` (optional) - string, max:100
  - `business_state` (optional) - string, max:100
  - `business_pincode` (optional) - string, max:20
  - `business_country` (optional) - string, max:100
  - `bank_account_name` (optional) - string, max:255
  - `bank_name` (optional) - string, max:255
  - `bank_branch` (optional) - string, max:255
  - `bank_account_no` (optional) - string, max:50
  - `bank_ifsc` (optional) - string, max:30

### `GET /api/v6/drojio/vendor/verification/requirements`

- Auth: Vendor app token

### `POST /api/v6/drojio/vendor/verification/resubmit`

- Auth: Vendor app token
- Header: `Idempotency-Key` (optional)

### `GET /api/v6/drojio/vendor/verification/status`

- Auth: Vendor app token

### `POST /api/v6/drojio/vendor/verification/submit`

- Auth: Vendor app token
- Header: `Idempotency-Key` (optional)

### `POST /api/v6/drojio/vendor/verification/verify-online`

- Auth: Vendor app token
- Header: `Idempotency-Key` (optional)

## Quick Delivery - Customer

### `GET /api/v6/quick/cart`

- Auth: Customer access token
- Feature flag: `quick_delivery`

### `POST /api/v6/quick/cart/items`

- Auth: Customer access token
- Header: `Idempotency-Key` (optional)
- Feature flag: `quick_delivery`
- Body (JSON):
  - `store_id` (required) - integer, exists:drojio_quick_stores,id
  - `product_id` (required) - integer, exists:products,id
  - `quantity` (required) - integer, min:1, max:100

### `DELETE /api/v6/quick/cart/items/{itemId}`

- Auth: Customer access token
- Feature flag: `quick_delivery`

### `PATCH /api/v6/quick/cart/items/{itemId}`

- Auth: Customer access token
- Feature flag: `quick_delivery`
- Body (JSON):
  - `quantity` (required) - integer, min:1, max:100

### `POST /api/v6/quick/checkout/quote`

- Auth: Customer access token
- Feature flag: `quick_delivery`
- Body (JSON):
  - `latitude` (required) - number, between:-90,90
  - `longitude` (required) - number, between:-180,180

### `GET /api/v6/quick/orders`

- Auth: Customer access token
- Feature flag: `quick_delivery`

### `POST /api/v6/quick/orders`

- Auth: Customer access token
- Header: `Idempotency-Key` (required)
- Feature flag: `quick_delivery`
- Body (JSON):
  - `address_id` (required) - integer, min:1
  - `payment_method` (required) - string, in:cash_on_delivery
  - `order_note` (optional) - string, max:500

### `GET /api/v6/quick/orders/{orderId}`

- Auth: Customer access token
- Feature flag: `quick_delivery`

### `POST /api/v6/quick/orders/{orderId}/cancel`

- Auth: Customer access token
- Header: `Idempotency-Key` (optional)
- Feature flag: `quick_delivery`
- Body (JSON):
  - `reason` (optional) - string, max:255

### `GET /api/v6/quick/orders/{orderId}/live-location`

- Auth: Customer access token
- Feature flag: `quick_delivery`

### `GET /api/v6/quick/orders/{orderId}/timeline`

- Auth: Customer access token
- Feature flag: `quick_delivery`

### `GET /api/v6/quick/products/{productId}`

- Auth: None
- Feature flag: `quick_delivery`

### `POST /api/v6/quick/serviceability`

- Auth: None
- Feature flag: `quick_delivery`
- Body (JSON):
  - `latitude` (optional) - number, required_with:longitude, required_without:pincode, between:-90,90
  - `longitude` (optional) - number, required_with:latitude, required_without:pincode, between:-180,180
  - `pincode` (optional) - string, required_without:latitude, max:20, regex:/^[A-Za-z0-9 -]+$/
  - `limit` (optional) - integer, min:1, max:50
  - `offset` (optional) - integer, min:1

### `GET /api/v6/quick/stores`

- Auth: None
- Feature flag: `quick_delivery`
- Query parameters:
  - `latitude` (optional) - number, required_with:longitude, required_without:pincode, between:-90,90
  - `longitude` (optional) - number, required_with:latitude, required_without:pincode, between:-180,180
  - `pincode` (optional) - string, required_without:latitude, max:20, regex:/^[A-Za-z0-9 -]+$/
  - `limit` (optional) - integer, min:1, max:50
  - `offset` (optional) - integer, min:1

### `GET /api/v6/quick/stores/{storeId}`

- Auth: None
- Feature flag: `quick_delivery`

### `GET /api/v6/quick/stores/{storeId}/products`

- Auth: None
- Feature flag: `quick_delivery`

## Quick Delivery - Vendor

### `GET /api/v6/drojio/vendor/quick/orders`

- Auth: Vendor app token
- Feature flag: `quick_delivery`

### `POST /api/v6/drojio/vendor/quick/orders/{orderId}/accept`

- Auth: Vendor app token
- Header: `Idempotency-Key` (optional)
- Feature flag: `quick_delivery`

### `POST /api/v6/drojio/vendor/quick/orders/{orderId}/ready`

- Auth: Vendor app token
- Header: `Idempotency-Key` (optional)
- Feature flag: `quick_delivery`

### `POST /api/v6/drojio/vendor/quick/orders/{orderId}/reject`

- Auth: Vendor app token
- Header: `Idempotency-Key` (optional)
- Feature flag: `quick_delivery`
- Body (JSON):
  - `reason` (required) - string, min:3, max:255

### `GET /api/v6/drojio/vendor/quick/settings`

- Auth: Vendor app token
- Feature flag: `quick_delivery`

### `PUT /api/v6/drojio/vendor/quick/settings`

- Auth: Vendor app token
- Feature flag: `quick_delivery`
- Body (JSON):
  - `is_accepting_orders` (optional) - boolean
  - `opens_at` (optional) - date, date_format:H:i
  - `closes_at` (optional) - date, date_format:H:i
  - `prep_time_minutes` (optional) - integer, min:1, max:120

## Rider (Delivery Partner)

### `GET /api/v6/delivery/availability`

- Auth: Rider app token
- Feature flag: `rider_assignment`

### `PUT /api/v6/delivery/availability`

- Auth: Rider app token
- Feature flag: `rider_assignment`
- Body (JSON):
  - `is_online` (required) - boolean
  - `latitude` (optional) - number, required_with:longitude, between:-90,90
  - `longitude` (optional) - number, required_with:latitude, between:-180,180

### `GET /api/v6/delivery/offers`

- Auth: Rider app token
- Feature flag: `rider_assignment`

### `POST /api/v6/delivery/offers/{offerId}/accept`

- Auth: Rider app token
- Header: `Idempotency-Key` (optional)
- Feature flag: `rider_assignment`

### `POST /api/v6/delivery/offers/{offerId}/reject`

- Auth: Rider app token
- Feature flag: `rider_assignment`
- Body (JSON):
  - `reason` (optional) - string, max:255

### `GET /api/v6/delivery/tasks/{taskId}`

- Auth: Rider app token
- Feature flag: `rider_assignment`

### `POST /api/v6/delivery/tasks/{taskId}/arrived-pickup`

- Auth: Rider app token
- Feature flag: `rider_assignment`

### `POST /api/v6/delivery/tasks/{taskId}/delivery-otp/verify`

- Auth: Rider app token
- Feature flag: `rider_assignment`
- Body (JSON):
  - `code` (required) - integer, digits:6

### `POST /api/v6/delivery/tasks/{taskId}/location`

- Auth: Rider app token
- Feature flag: `rider_assignment`
- Body (JSON):
  - `latitude` (required) - number, between:-90,90
  - `longitude` (required) - number, between:-180,180
  - `accuracy` (optional) - number, min:0, max:100000
  - `heading` (optional) - number, between:0,360
  - `speed` (optional) - number, min:0, max:400
  - `recorded_at` (optional) - date

### `POST /api/v6/delivery/tasks/{taskId}/pickup-confirm`

- Auth: Rider app token
- Feature flag: `rider_assignment`
- Body (JSON):
  - `code` (required) - integer, digits:6

### `POST /api/v6/delivery/tasks/{taskId}/proof`

- Auth: Rider app token
- Feature flag: `rider_assignment`
- Body (JSON):
  - `image` (optional) - array, max:5
  - `failure_reason` (optional) - string, min:3, max:255, required_without:image

## AI Image and Catalogue Jobs

### `GET /api/v6/drojio/vendor/ai/assets/{assetId}`

- Auth: Vendor app token

### `POST /api/v6/drojio/vendor/ai/catalogue-jobs`

- Auth: Vendor app token
- Header: `Idempotency-Key` (optional)
- Feature flag: `ai_smart_catalogue`
- Form fields (multipart):
  - `image` (optional) - file, mimes:jpg,jpeg,png,webp, max:8192
  - `notes` (optional) - string, max:1000
  - `name_hint` (optional) - string, max:150
  - `category_hint` (optional) - string, max:100
  - `language` (optional) - string, max:30

### `GET /api/v6/drojio/vendor/ai/catalogue-jobs/{jobId}`

- Auth: Vendor app token
- Feature flag: `ai_smart_catalogue`

### `PATCH /api/v6/drojio/vendor/ai/catalogue-jobs/{jobId}`

- Auth: Vendor app token
- Feature flag: `ai_smart_catalogue`
- Body (JSON):
  - `title` (optional) - string, min:3, max:120
  - `description` (optional) - string, max:5000
  - `brand` (optional) - string, max:191
  - `category_id` (optional) - integer, min:1
  - `attributes` (optional) - array, max:15
  - `tags` (optional) - array, max:8
  - `extracted` (optional) - array

### `POST /api/v6/drojio/vendor/ai/catalogue-jobs/{jobId}/approve`

- Auth: Vendor app token
- Header: `Idempotency-Key` (optional)
- Feature flag: `ai_smart_catalogue`

### `POST /api/v6/drojio/vendor/ai/image-jobs`

- Auth: Vendor app token
- Header: `Idempotency-Key` (optional)
- Feature flag: `ai_image_enhancement`
- Form fields (multipart):
  - `image` (required) - file, mimes:jpg,jpeg,png,webp, max:8192
  - `mode` (optional) - string, in:white_background,remove_background,enhance
  - `product_id` (optional) - integer, min:1

### `GET /api/v6/drojio/vendor/ai/jobs/{jobId}`

- Auth: Vendor app token
- Feature flag: `ai_image_enhancement`

### `POST /api/v6/drojio/vendor/ai/jobs/{jobId}/approve`

- Auth: Vendor app token
- Header: `Idempotency-Key` (optional)
- Feature flag: `ai_image_enhancement`
- Body (JSON):
  - `apply_to` (optional) - string, in:gallery,thumbnail

### `POST /api/v6/drojio/vendor/ai/jobs/{jobId}/regenerate`

- Auth: Vendor app token
- Header: `Idempotency-Key` (optional)
- Feature flag: `ai_image_enhancement`

### `GET /api/v6/drojio/vendor/ai/usage`

- Auth: Vendor app token

## Rewards

### `GET /api/v6/rewards/balance`

- Auth: Customer access token

### `GET /api/v6/rewards/ledger`

- Auth: Customer access token
- Query parameters:
  - `limit` (optional) - integer, min:1, max:100
  - `offset` (optional) - integer, min:1
  - `entry_type` (optional) - string, in:credit,debit
  - `start_date` (optional) - date
  - `end_date` (optional) - date, after_or_equal:start_date

## Order Events

### `GET /api/v6/orders/{orderId}/events`

- Auth: Customer, vendor or rider token

## Creator Commerce

### `GET /api/v6/creator/commissions`

- Auth: Customer access token
- Feature flag: `creator_commerce`

### `GET /api/v6/creator/dashboard`

- Auth: Customer access token
- Feature flag: `creator_commerce`

### `POST /api/v6/creator/payout-requests`

- Auth: Customer access token
- Header: `Idempotency-Key` (required)
- Feature flag: `creator_commerce`
- Body (JSON):
  - `amount` (required) - number, min:1, max:10000000
  - `method` (required) - string, in:wallet,bank_transfer
  - `details` (optional) - array, required_if:method,bank_transfer

### `GET /api/v6/creator/payouts`

- Auth: Customer access token
- Feature flag: `creator_commerce`

### `GET /api/v6/creator/products/{productId}/affiliate-settings`

- Auth: Customer access token
- Feature flag: `creator_commerce`

### `GET /api/v6/creator/profile`

- Auth: Customer access token
- Feature flag: `creator_commerce`

### `POST /api/v6/creator/profile`

- Auth: Customer access token
- Feature flag: `creator_commerce`
- Body (JSON):
  - `handle` (required) - string, min:3, max:30, regex:/^[a-z0-9_]+$/
  - `display_name` (required) - string, min:2, max:80
  - `bio` (optional) - string, max:300

### `PUT /api/v6/creator/profile`

- Auth: Customer access token
- Feature flag: `creator_commerce`
- Body (JSON):
  - `display_name` (optional) - string, min:2, max:80
  - `bio` (optional) - string, max:300

### `GET /api/v6/creator/profile/{creatorId}`

- Auth: None
- Feature flag: `creator_commerce`

### `DELETE /api/v6/creator/profile/{creatorId}/follow`

- Auth: Customer access token
- Feature flag: `creator_commerce`

### `POST /api/v6/creator/profile/{creatorId}/follow`

- Auth: Customer access token
- Feature flag: `creator_commerce`

### `GET /api/v6/creator/reels`

- Auth: Customer access token
- Feature flag: `creator_commerce`

### `POST /api/v6/creator/reels`

- Auth: Customer access token
- Header: `Idempotency-Key` (optional)
- Feature flag: `creator_commerce`
- Form fields (multipart):
  - `video` (required) - file, mimetypes:video/mp4,video/quicktime,video/webm, max:51200
  - `thumbnail` (optional) - file, mimes:jpg,jpeg,png,webp, max:5120
  - `caption` (optional) - string, max:500
  - `duration_seconds` (required) - integer, min:1, max:90
  - `product_ids` (optional) - array, max:5

### `GET /api/v6/creator/reels/feed`

- Auth: None
- Feature flag: `creator_commerce`

### `DELETE /api/v6/creator/reels/{reelId}`

- Auth: Customer access token
- Feature flag: `creator_commerce`

### `POST /api/v6/creator/reels/{reelId}/events`

- Auth: Customer, vendor or rider token
- Feature flag: `creator_commerce`
- Body (JSON):
  - `type` (required) - string, in:view,like,unlike,share,comment,product_click
  - `product_id` (optional) - integer, min:1, required_if:type,product_click
  - `comment` (optional) - string, max:300, required_if:type,comment

### `POST /api/v6/creator/reels/{reelId}/products`

- Auth: Customer access token
- Feature flag: `creator_commerce`
- Body (JSON):
  - `product_id` (required) - integer, min:1

### `DELETE /api/v6/creator/reels/{reelId}/products/{tagId}`

- Auth: Customer access token
- Feature flag: `creator_commerce`

### `GET /api/v6/drojio/vendor/products/{productId}/affiliate-settings`

- Auth: Vendor app token
- Feature flag: `creator_commerce`

### `PUT /api/v6/drojio/vendor/products/{productId}/affiliate-settings`

- Auth: Vendor app token
- Feature flag: `creator_commerce`
- Body (JSON):
  - `is_enabled` (required) - boolean
  - `rate_percent` (required) - number, min:0, max:100

## Wholesale Fulfilment

### `GET /api/v6/wholesale/grns/{grnId}`

- Auth: Customer or vendor token
- Feature flag: `wholesale_grn`

### `GET /api/v6/wholesale/grns/{grnId}/attachments/{attachmentId}`

- Auth: Customer or vendor token
- Feature flag: `wholesale_grn`

### `POST /api/v6/wholesale/grns/{grnId}/disputes`

- Auth: Customer access token
- Header: `Idempotency-Key` (optional)
- Feature flag: `wholesale_grn`
- Body (JSON):
  - `reason` (required) - string, min:10, max:1000

### `POST /api/v6/wholesale/grns/{grnId}/submit`

- Auth: Customer access token
- Header: `Idempotency-Key` (optional)
- Feature flag: `wholesale_grn`

### `GET /api/v6/wholesale/orders/{orderId}/dispatch-document`

- Auth: Vendor app token
- Feature flag: `wholesale_fulfilment`

### `POST /api/v6/wholesale/orders/{orderId}/fulfilment`

- Auth: Vendor app token
- Header: `Idempotency-Key` (optional)
- Feature flag: `wholesale_fulfilment`
- Body (JSON):
  - `method` (required) - string, in:local_transport,shiprocket,warehouse_pickup

### `GET /api/v6/wholesale/orders/{orderId}/fulfilment-options`

- Auth: Vendor app token
- Feature flag: `wholesale_fulfilment`

### `GET /api/v6/wholesale/orders/{orderId}/grns`

- Auth: Customer or vendor token
- Feature flag: `wholesale_grn`

### `POST /api/v6/wholesale/orders/{orderId}/grns`

- Auth: Customer access token
- Header: `Idempotency-Key` (optional)
- Feature flag: `wholesale_grn`
- Body (JSON):
  - `warehouse_name` (optional) - string, max:150
  - `receiver_name` (required) - string, max:120
  - `receiver_phone` (required) - string, regex:/^\+?[0-9]{7,15}$/
  - `received_at` (optional) - date, before_or_equal:now
  - `remarks` (optional) - string, max:500
  - `items` (required) - array, min:1, max:200
  - `attachments` (optional) - array, max:8

### `POST /api/v6/wholesale/orders/{orderId}/local-dispatch`

- Auth: Vendor app token
- Header: `Idempotency-Key` (optional)
- Feature flag: `wholesale_fulfilment`

### `POST /api/v6/wholesale/orders/{orderId}/payment-evidence`

- Auth: Customer access token
- Header: `Idempotency-Key` (required)
- Feature flag: `wholesale_payment_verification`

### `GET /api/v6/wholesale/orders/{orderId}/payment-evidence/{evidenceId}/receipt`

- Auth: Customer access token
- Feature flag: `wholesale_payment_verification`

### `GET /api/v6/wholesale/orders/{orderId}/payment-plan`

- Auth: Customer access token
- Feature flag: `wholesale_payment_verification`

### `GET /api/v6/wholesale/orders/{orderId}/shipment`

- Auth: Customer or vendor token
- Feature flag: `wholesale_fulfilment`

### `POST /api/v6/wholesale/orders/{orderId}/shiprocket/book`

- Auth: Vendor app token
- Header: `Idempotency-Key` (optional)
- Feature flag: `wholesale_fulfilment`
- Body (JSON):
  - `weight_kg` (required) - number, min:0.01, max:5000
  - `length_cm` (optional) - number, min:1, max:500
  - `breadth_cm` (optional) - number, min:1, max:500
  - `height_cm` (optional) - number, min:1, max:500
  - `note` (optional) - string, max:300

### `POST /api/v6/wholesale/orders/{orderId}/shiprocket/quote`

- Auth: Vendor app token
- Feature flag: `wholesale_fulfilment`
- Body (JSON):
  - `weight_kg` (required) - number, min:0.01, max:5000
  - `length_cm` (optional) - number, min:1, max:500
  - `breadth_cm` (optional) - number, min:1, max:500
  - `height_cm` (optional) - number, min:1, max:500
  - `note` (optional) - string, max:300

### `POST /api/v6/wholesale/orders/{orderId}/warehouse-pickup`

- Auth: Vendor app token
- Header: `Idempotency-Key` (optional)
- Feature flag: `wholesale_fulfilment`
- Body (JSON):
  - `warehouse_name` (optional) - string, max:150
  - `warehouse_address` (optional) - string, max:500
  - `contact_phone` (optional) - string, regex:/^\+?[0-9]{7,15}$/
  - `hold_days` (optional) - integer, min:1, max:60

### `POST /api/v6/wholesale/orders/{orderId}/warehouse-pickup/{pickupId}/release`

- Auth: Vendor app token
- Header: `Idempotency-Key` (optional)
- Feature flag: `wholesale_fulfilment`
- Body (JSON):
  - `code` (required) - integer, digits:6
  - `receiver_name` (required) - string, max:120
  - `receiver_phone` (required) - string, regex:/^\+?[0-9]{7,15}$/

### `GET /api/v6/wholesale/transporters`

- Auth: Vendor app token
- Feature flag: `wholesale_fulfilment`

