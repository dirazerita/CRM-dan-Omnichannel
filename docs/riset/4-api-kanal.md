# D — Channel API implementation reference (omnichannel inbox, Laravel/PHP)

Compiled 24 Dec 2026. Every fact carries a source tag:

- **[DOC]** read from the vendor's official documentation (page fetched; some were stored copies from Oct–Dec 2026 — dates noted where relevant)
- **[REPO]** read from an official vendor GitHub repo / OpenAPI spec / SDK source
- **[SNIP]** seen only in a search result title/snippet
- **[3P]** read on a third-party page
- **[OWN]** own knowledge, NOT verified today — test before relying on it

A tag at the end of a heading or bullet list applies to everything under it unless a line has its own tag.

---

## 0. Cross-cutting facts for all Meta channels

- **Graph API versions.** v26.0 released 29 Jul 2026; v25.0 18 Feb 2026 (expires 29 Jul 2028); v24.0 8 Oct 2025 (expires 18 Feb 2028); v23.0 29 May 2025 (expires 8 Oct 2027). [DOC versions page, copy 27 Oct 2026] <https://developers.facebook.com/docs/graph-api/changelog/versions>
- **v27.0 is the newest**: Meta's own announcement post is dated 4 Nov 2026 [SNIP: URL/title of <https://developers.facebook.com/blog/post/2026/11/04/introducing-graph-api-v27-and-marketing-api-v27/>; the page and the v27 changelog returned an error, contents NOT read]. The WhatsApp messaging-limits doc already uses `/v27.0/` in its example [DOC]. → make the version a config value; default `v26.0` or `v27.0`, never hard-code.
- Since 4 Nov 2026 **new apps cannot use** legacy Graph features: `?ids=` multi-ID, `date_format`, `method=` override, field aliases `.as()`, JSONP `callback`, `asyncbatch`; v28.0 will drop them. [3P] <https://bir.ch/ad-api-changes/deadlines/meta-ads-graph-api-legacy-features-v28-removal/>
- Always add `appsecret_proof = hash_hmac('sha256', $token, $appSecret)` if the app has "Require App Secret" on. [OWN]
- **Webhook verification (GET)**: query `hub.mode=subscribe`, `hub.verify_token`, `hub.challenge` → compare token, answer 200 with the raw challenge, else 403. PHP turns dots into underscores: `$request->query('hub_mode')`. [DOC; the PHP note OWN]
- **Webhook signature (POST)**: header `X-Hub-Signature-256: sha256=<hex>`, HMAC-SHA256 with **App Secret** over the **raw body**. Use `$request->getContent()`; never re-encode. Meta signs the escaped-unicode (`\u00e4`) form of the payload — which is what arrives on the wire, so the raw body is right and decoded/re-encoded JSON is wrong. For Instagram-Login apps the secret is the **Instagram app secret**, not the Meta app secret [OWN — test both].
- App types/roles: Standard Access = only people with a role on your app. To serve real customers you need **Advanced Access = App Review + Business Verification**. [DOC]

```php
$sig = 'sha256='.hash_hmac('sha256', $request->getContent(), $appSecret);
abort_unless(hash_equals($sig, (string) $request->header('X-Hub-Signature-256')), 403);
```

---

## 1. WhatsApp Business Cloud API (Meta)

Sources: overview <https://developers.facebook.com/documentation/business-messaging/whatsapp/overview> · official OpenAPI spec (v23.0, repo commit 11 Aug 2026) <https://github.com/facebook/openapi> · changelog (entries to 16 Nov 2026) <https://developers.facebook.com/documentation/business-messaging/whatsapp/changelog/>

### 1.1 What changed in 2026 (affects design)

1. **Service (free-form) messages are no longer free.** From **1 Oct 2026** Meta charges per delivered message for *every* category: marketing, utility, authentication **and service**. Each business phone number gets **1,000 free service messages/month** (no rollover; resets 12am in the Messaging account's timezone); from the 1,001st each is charged at the market rate. With no payment method, service messages **stop delivering** after the free tier. Utility templates inside an open window are **also charged** now (were free). [DOC pricing]
2. **BSUID / usernames.** Users can hide their phone number behind a username. Webhooks may then arrive **without `from` and without `wa_id`** — only `from_user_id` / `contacts[].user_id` (e.g. `US.13491208655302741918`). Key contacts by BSUID, phone nullable. [DOC]
3. **New account model.** WABA splits into *WhatsApp account (WAAC)* (number, username, partner access) and *Messaging account* (templates, billing, webhooks; keeps the old WABA ID). Phase 1 GA from 23 Sep 2026, all businesses mid-Oct 2026; existing `/{phone-number-id}/messages` calls keep working. Phase 2 H1 2027, Phase 3 H1 2028 (phone-number-ID paths must move to WAAC IDs). Optional body param `messaging_account_id` when a token reaches >1 Messaging account; `paid_messaging_account_id` is deprecated, migrate before 31 Dec 2026. [DOC] <https://developers.facebook.com/documentation/business-messaging/whatsapp/account-model-evolution>
4. **Conversation Routing**: several partners/bots can share one number; thread owner concept, roles `customer_service, marketing, utility, ctwa, ai_agent, escalation, calls`; actions `pass|release|take`; non-owners get `standby` webhooks. Active only when the business configures it. Errors 138038 (non-primary responder for calls), 131070 (service message from non-owner). [DOC] <https://developers.facebook.com/documentation/business-messaging/whatsapp/conversation-routing/overview>
5. **Direct Send** (utility GA 31 Jul 2026; authentication beta): send utility/auth via `/messages` with a `category` field **without a pre-approved template**. Eligibility: portfolios with 100k/unlimited messaging limit (widened 8 Oct 2026). TTL 30–43,200 s. Body JSON not shown on the page I read. [DOC] <https://developers.facebook.com/documentation/business-messaging/whatsapp/direct-send/api-reference>
6. Embedded Signup v2/v3 deprecated (served as v4), v5 available from 20 Oct 2026. "Solution Partner" renamed "Technology Partner" (10 Nov 2026). [DOC changelog]
7. Groups API open to all businesses with an Official Business Account (3 Feb 2026). [DOC changelog]
8. Conversational component `request_welcome` webhook/`enable_welcome_message` removed (27 Mar 2026). [DOC changelog]

### 1.2 Auth, IDs, limits

- Base `https://graph.facebook.com/{version}`; header `Authorization: Bearer <SYSTEM_USER_OR_BUSINESS_TOKEN>`. IDs to store: `waba_id` (= Messaging account id), `phone_number_id`, `display_phone_number`, `business_id`, app id/secret, verify token. [DOC]
- Permissions: `whatsapp_business_messaging` (messages & calls webhooks, sending, media), `whatsapp_business_management` (templates, all other webhooks, numbers). [DOC webhooks overview]
- Throughput: 80 msg/s per number by default (upgrade automatic with quality); **coexistence numbers fixed at 20 msg/s**. Pair rate: 1 msg / 6 s to the same user (~10/min, 600/h), burst ≤45 in 6 s borrowed from future quota → error 131056; retry with 4^X seconds. Management API: 200 req/h per app per account, 5,000 req/h when it has a registered number. [DOC] <https://developers.facebook.com/documentation/business-messaging/whatsapp/about-the-platform.md/>
- Messaging limit (unique users outside service window, rolling 24h, **per business portfolio**): 250 → 2,000 → 10,000 → 100,000 → unlimited. 250→2,000 via business verification, or 2,000 high-quality template deliveries in 30 days. Read: `GET /{phone-number-id}?fields=whatsapp_business_manager_messaging_limit` (old `messaging_limit_tier` deprecated). Webhook `business_capability_update` (`max_daily_conversations_per_business`). [DOC] <https://developers.facebook.com/documentation/business-messaging/whatsapp/messaging-limits>

### 1.3 Send — `POST /{phone-number-id}/messages`

Common envelope [REPO + DOC]:

```json
{"messaging_product":"whatsapp","recipient_type":"individual",
 "to":"6281234567890", "recipient":"ID.13491208655302741918",
 "context":{"message_id":"wamid.QUOTED"},
 "biz_opaque_callback_data":"our-message-uuid",
 "type":"text","text":{"body":"Halo","preview_url":false}}
```
`to` = phone, `recipient` = BSUID; send only one (if both, `to` wins). [DOC] `biz_opaque_callback_data` is echoed in status webhooks. [DOC status page]

Response [DOC]:
```json
{"messaging_product":"whatsapp",
 "contacts":[{"input":"6281234567890","wa_id":"6281234567890"}],
 "messages":[{"id":"wamid.HBg..."}]}
```
When sent to a BSUID, `contacts[0]` has `user_id` and no `wa_id`. `messages[0].message_status` appears only for paced templates. 200 = accepted, not delivered.

Type bodies (all from the official spec) [REPO]:

```json
{"type":"image","image":{"id":"MEDIA_ID","caption":"..."}}            // or {"link":"https://..."}
{"type":"document","document":{"link":"https://...","filename":"invoice.pdf","caption":"..."}}
{"type":"audio","audio":{"id":"MEDIA_ID"}}
{"type":"video","video":{"link":"https://...","caption":"..."}}
{"type":"sticker","sticker":{"id":"MEDIA_ID"}}
{"type":"location","location":{"latitude":-6.2,"longitude":106.8,"name":"Toko","address":"..."}}
{"type":"contacts","contacts":[{"name":{"formatted_name":"Budi","first_name":"Budi"},"phones":[{"phone":"+62...","type":"WORK","wa_id":"62..."}]}]}
{"type":"reaction","reaction":{"message_id":"wamid...","emoji":"👍"}}   // empty emoji removes [OWN]

// reply buttons (max 3)
{"type":"interactive","interactive":{"type":"button","body":{"text":"Pilih"},
 "action":{"buttons":[{"type":"reply","reply":{"id":"yes","title":"Ya"}}]}}}

// list (max 10 rows total [OWN])
{"type":"interactive","interactive":{"type":"list","header":{"type":"text","text":"H"},"body":{"text":"B"},"footer":{"text":"F"},
 "action":{"button":"Lihat","sections":[{"title":"S1","rows":[{"id":"r1","title":"Baris","description":"..."}]}]}}}

// CTA URL [OWN shape; type listed in DOC]
{"type":"interactive","interactive":{"type":"cta_url","body":{"text":"..."},
 "action":{"name":"cta_url","parameters":{"display_text":"Bayar","url":"https://..."}}}}

// ask for location [OWN shape] / ask for phone number of a username user [DOC type name]
{"type":"interactive","interactive":{"type":"location_request_message","body":{"text":"..."},"action":{"name":"send_location"}}}
{"type":"interactive","interactive":{"type":"request_contact_info", "...":"see BSUID doc"}}

// catalog
{"type":"interactive","interactive":{"type":"product","body":{"text":"..."},"footer":{"text":"..."},
 "action":{"catalog_id":"367...","product_retailer_id":"SKU1"}}}
{"type":"interactive","interactive":{"type":"product_list","header":{"type":"text","text":"H"},"body":{"text":"B"},
 "action":{"catalog_id":"146...","sections":[{"title":"S","product_items":[{"product_retailer_id":"SKU1"}]}]}}}
{"type":"interactive","interactive":{"type":"catalog_message","body":{"text":"..."},
 "action":{"name":"catalog_message","parameters":{"thumbnail_product_retailer_id":"SKU1"}}}}

// Flow
{"type":"interactive","interactive":{"type":"flow","header":{"type":"text","text":"H"},"body":{"text":"B"},
 "action":{"name":"flow","parameters":{"flow_message_version":"3","flow_token":"<opaque>","flow_id":"123",
  "flow_cta":"Isi form","flow_action":"navigate","flow_action_payload":{"screen":"FIRST","data":{"k":"v"}}}}}}
// add "mode":"draft" to test an unpublished flow; "flow_name" can replace "flow_id"

// template
{"type":"template","template":{"name":"order_update","language":{"code":"id"},
 "components":[
  {"type":"header","parameters":[{"type":"image","image":{"link":"https://..."}}]},
  {"type":"body","parameters":[{"type":"text","text":"Budi"}]},          // named: add "parameter_name":"nama"
  {"type":"button","sub_type":"quick_reply","index":"0","parameters":[{"type":"payload","payload":"PAY"}]},
  {"type":"button","sub_type":"url","index":"1","parameters":[{"type":"text","text":"INV-1"}]}]}}
```

Mark read + typing (same endpoint) [REPO]:
```json
{"messaging_product":"whatsapp","status":"read","message_id":"wamid.INBOUND","typing_indicator":{"type":"text"}}
```

Notes [DOC send-messages page]: media by `link` is cached 10 min (append a random query to bust); order of delivery is not guaranteed (wait for `delivered`); default TTL 30 days (auth templates 10 min). Static WebP accepted as image and transcoded since 30 Oct 2026 [DOC changelog] (the media page still says stickers only).

**Marketing**: `POST /{phone-number-id}/marketing_messages` = Marketing Messages API, same template body plus optional `"product_policy":"CLOUD_API_FALLBACK"|"STRICT"`, `"message_activity_sharing":true` [REPO]. Only MARKETING templates (else 131055/134100). Accounts can turn off marketing on Cloud API → 131063. Templates may take ~10 min to sync (134101). [DOC errors] Auth templates and max-price marketing cannot go to a BSUID (131062). [DOC]

### 1.4 Media

<https://developers.facebook.com/documentation/business-messaging/whatsapp/business-phone-numbers/media.md> [DOC]

- Upload: `POST /{phone-number-id}/media` multipart: `messaging_product=whatsapp`, `file=@...;type=<mime>` → `{"id":"..."}`; lives 30 days.
- Inbound: take `id` (valid **7 days**) → `GET /{media-id}?phone_number_id=...` → `{"url","mime_type","sha256","file_size","id"}`; `url` valid **5 minutes** → GET it **with the Bearer header**. Newer webhooks also carry `url` directly (rolling out since 12 Nov 2025). Download in a queued job immediately.
- `DELETE /{media-id}`.

| Kind | MIME | Max |
|---|---|---|
| audio | aac, amr, mpeg, mp4, ogg (opus mono) | 16 MB |
| document | txt, pdf, doc/x, xls/x, ppt/x | 100 MB |
| image | jpeg, png (8-bit RGB/RGBA) | 5 MB |
| video | mp4, 3gp (H.264 + AAC) | 16 MB |
| sticker | webp static / animated | 100 KB / 500 KB |

### 1.5 Webhooks

<https://developers.facebook.com/documentation/business-messaging/whatsapp/webhooks/overview> · <https://developers.facebook.com/documentation/business-messaging/whatsapp/webhooks/create-webhook-endpoint> [DOC]

- Subscribe app: `POST /{waba-id}/subscribed_apps` (empty body) or per-account override `{"override_callback_uri":"https://...","verify_token":"..."}`; `GET`/`DELETE` same path. [REPO]
- Payload ≤3 MB, up to 1,000 updates batched, retried with back-off up to 7 days → dedupe on `messages[].id`; status dedupe on `id+status`. No history API.
- Fields: `messages, message_template_status_update, message_template_quality_update, message_template_components_update, template_category_update, phone_number_quality_update, phone_number_name_update, account_update, account_alerts, account_review_update, business_capability_update, calls, history, smb_app_state_sync, smb_message_echoes, user_preferences, automatic_events, payment_configuration_update, partner_solutions, security`; plus `business_username_updates`, `standby`, `account_settings_update`, group_* fields (changelog/BSUID doc/spec).

Inbound text [DOC, BSUID page]:
```json
{"object":"whatsapp_business_account","entry":[{"id":"<WABA_ID>","changes":[{"field":"messages","value":{
 "messaging_product":"whatsapp",
 "metadata":{"display_phone_number":"15550783881","phone_number_id":"106540352242922"},
 "contacts":[{"profile":{"name":"Sheena","username":"sheena.n"},"wa_id":"16505551234","user_id":"US.1349..."}],
 "messages":[{"from":"16505551234","from_user_id":"US.1349...","id":"wamid.X","timestamp":"1749416383","type":"text","text":{"body":"Halo"}}]
}}]}]}
```
`wa_id`, `from`, `profile.username`, `user_id` are each conditional. Phone is present if you messaged/called or were contacted by that number in the last 30 days, or it's in your Meta-hosted contact book. BSUID **changes when the user changes phone number** → `system` message `user_changed_user_id`.

Per-type fragment inside `messages[0]` [REPO examples]:
```json
{"type":"image","image":{"caption":"Taj","mime_type":"image/jpeg","sha256":"...","id":"1003383421387256","url":"https://lookaside.fbsbx.com/..."}}
{"type":"document","document":{"filename":"a.pdf","mime_type":"application/pdf","sha256":"...","id":"..."}}      // [OWN shape]
{"type":"audio","audio":{"mime_type":"audio/ogg; codecs=opus","sha256":"...","id":"...","voice":true}}              // [OWN shape]
{"type":"location","location":{"latitude":37.4,"longitude":-122.1,"name":"Philz","address":"...","url":"..."}}
{"type":"contacts","contacts":[{"name":{"formatted_name":"..."},"phones":[{"phone":"+1...","wa_id":"1...","type":"MOBILE"}]}]}
{"type":"reaction","reaction":{"message_id":"wamid.TARGET","emoji":"👍"}}            // emoji omitted = removed
{"type":"button","button":{"payload":"Unsubscribe","text":"Unsubscribe"},"context":{"from":"...","id":"wamid.T"}}   // template quick reply
{"type":"interactive","interactive":{"type":"button_reply","button_reply":{"id":"cancel","title":"Cancel"}},"context":{...}}
{"type":"interactive","interactive":{"type":"list_reply","list_reply":{"id":"p","title":"...","description":"..."}},"context":{...}}
{"type":"interactive","interactive":{"type":"nfm_reply","nfm_reply":{"name":"flow","body":"Sent","response_json":"{\"flow_token\":\"...\"}"}}}  // Flow answer [OWN shape]
{"type":"order","order":{"catalog_id":"194...","text":"","product_items":[{"product_retailer_id":"sku","quantity":2,"item_price":30,"currency":"USD"}]}}
{"type":"system","system":{"type":"user_changed_number","wa_id":"12195555358","body":"..."}}
{"type":"system","system":{"type":"user_changed_user_id","user_id":"US.new","previous_user_id":"US.old","body":"..."}}
{"type":"unsupported","errors":[{"code":131051,"title":"Message type unknown","error_data":{"details":"..."}}]}
```
Quoted reply: `"context":{"from":"...","id":"wamid.QUOTED"}`; product inquiry adds `context.referred_product{catalog_id,product_retailer_id}`; forwarded: `context.forwarded` / `context.frequently_forwarded`.

Click-to-WhatsApp ad: message carries `referral` [DOC text page]:
```json
"referral":{"source_url":"https://fb.me/x","source_id":"1202...","source_type":"ad","headline":"...","body":"...",
 "media_type":"image","image_url":"...","video_url":"...","thumbnail_url":"...","ctwa_clid":"Aff-...","welcome_message":{"text":"..."}}
```
`ctwa_clid` is missing for ads in WhatsApp Status.

Status webhook [DOC] <https://developers.facebook.com/documentation/business-messaging/whatsapp/webhooks/reference/messages/status>:
```json
"statuses":[{"id":"wamid.X","status":"sent|delivered|read|played|failed","timestamp":"...",
 "recipient_id":"62...","recipient_user_id":"ID....","biz_opaque_callback_data":"our-uuid",
 "conversation":{"id":"...","expiration_timestamp":"...","origin":{"type":"..."}},
 "pricing":{"billable":true,"pricing_model":"PMP","type":"regular","category":"service"},
 "errors":[{"code":131047,"title":"...","message":"...","error_data":{"details":"..."},"href":"..."}]}]
```
`conversation` only for free-entry-point on v24.0+. `pricing` is in *either* sent or delivered/read. Free tier: `"billable":false,"type":"free_customer_service"`; `billable` is being deprecated → use `type`+`category`. If read and delivered coincide, `delivered` is skipped. `contacts` omitted on `failed`.

### 1.6 Window rules

- 24 h customer service window from each user message/call: free-form allowed. Outside → approved template only (error **131047**). [DOC]
- Free entry point: reply to a Click-to-WhatsApp ad message → all categories free for up to **7 days** (was 72 h). [DOC pricing]
- No "human agent" tag on WhatsApp. [OWN]

### 1.7 Pricing model (since 1 Oct 2026) [DOC] <https://developers.facebook.com/documentation/business-messaging/whatsapp/pricing>

Per **delivered** message by category × recipient country. Volume tiers for utility & authentication only. Indonesia (+62) is its own market; IDR billing available. Rates themselves are in downloadable rate cards — **Indonesian amounts not read**. Billing/analytics: `pricing_analytics` (`conversation_analytics` unavailable from 1 Nov 2026). Governments/non-profits exempt from service charges until 31 Dec 2027. AI Providers (general-purpose AI chatbots as the product) have a separate policy. → Build a per-number monthly counter of service messages with a warning near 1,000.

### 1.8 Templates CRUD [DOC + REPO] <https://developers.facebook.com/documentation/business-messaging/whatsapp/templates/template-management.md>

- `GET /{waba-id}/message_templates?fields=name,status,category,language,components&limit=&status=`
- `POST /{waba-id}/message_templates` → `{"id":"...","status":"PENDING","category":"MARKETING"}`
- `POST /{template-id}` body `category` and/or `components` (components replaced wholesale) → `{"success":true}`
- `DELETE /{waba-id}/message_templates?name=x` (all languages) · `?name=x&hsm_id=ID` (one) · `?hsm_ids=[..]` (≤100)

```json
{"name":"order_update","language":"id","category":"UTILITY","parameter_format":"NAMED",
 "components":[
  {"type":"HEADER","format":"TEXT","text":"Pesanan"},
  {"type":"BODY","text":"Halo {{nama}}, pesanan {{no}} dikirim.",
   "example":{"body_text_named_params":[{"param_name":"nama","example":"Budi"},{"param_name":"no","example":"A1"}]}},
  {"type":"FOOTER","text":"Toko"},
  {"type":"BUTTONS","buttons":[{"type":"QUICK_REPLY","text":"OK"},{"type":"URL","text":"Lacak","url":"https://x.id/{{1}}","example":["A1"]},{"type":"PHONE_NUMBER","text":"Telepon","phone_number":"+62..."}]}]}
```
(positional: `"example":{"body_text":[["Budi","A1"]]}`; the button JSON is [OWN], the rest DOC/REPO; media headers need a `header_handle` from the Resumable Upload API [OWN]).
Auth template: BODY `add_security_recommendation`, FOOTER `code_expiration_minutes`, BUTTONS `{"type":"OTP","otp_type":"COPY_CODE|ONE_TAP"}`. Flow button: `{"type":"FLOW","text":"...","flow_id":"...","flow_action":"navigate","navigate_screen":"..."}`. [REPO]

- Categories MARKETING, UTILITY, AUTHENTICATION. Meta may re-categorise automatically (`template_category_update`).
- Statuses APPROVED, PENDING, REJECTED, PAUSED, DISABLED, PENDING_DELETION (+archived: auto after 12 months idle, deleted 28 days later).
- Name `^[a-z0-9_]{1,512}$`. Only APPROVED/REJECTED/PAUSED editable; approved: 1 edit/24 h, 10/30 days, category locked. Name blocked 30 days after deletion. 250 template cap per account (error 2388019; the raised cap for verified accounts is [OWN]). Variable may not be first/last (2388299).

### 1.9 Flows & Calling (brief)

- Flows: `POST /{waba-id}/flows`, `POST /{flow-id}/assets` (flow JSON), `POST /{flow-id}/publish`, `/deprecate`; endpoint-backed flows need `POST /{phone-number-id}/whatsapp_business_encryption` (RSA public key) and signed/encrypted data exchange. [REPO paths] Flow answers arrive as `nfm_reply`.
- Calling: `POST /{phone-number-id}/calls` `{"messaging_product":"whatsapp","to":"62...","action":"connect|pre_accept|accept|reject|terminate","session":{"sdp_type":"offer","sdp":"..."}}` → `calls[0].id = wacid...`; check `GET /{phone-number-id}/call_permissions`; enable via `/{phone-number-id}/settings`. Webhook field `calls`. WebRTC (Opus; G.711 since Mar 2026) or SIP/TLS. Needs messaging limit ≥2,000. Business-initiated needs user permission (1 request/day, 2/week per user; error 138006) and isn't available for business numbers from US, CA, EG, VN, NG; Indonesia not listed as restricted. Not usable for numbers in coexistence. [DOC] <https://developers.facebook.com/documentation/business-messaging/whatsapp/calling> + [REPO]

### 1.10 Coexistence (WhatsApp Business app + Cloud API on one number)

<https://developers.facebook.com/documentation/business-messaging/whatsapp/embedded-signup/onboarding-business-app-users/> [DOC]

- Requires you to be a Tech Provider / Technology Partner and use Embedded Signup; app ≥2.24.17. Country list isn't on the page (Indonesian support unconfirmed today).
- Within 24 h after onboarding, once each: `POST /{phone-number-id}/smb_app_data` `{"messaging_product":"whatsapp","sync_type":"smb_app_state_sync"}` then `"sync_type":"history"` → `{"request_id"}`. History: 180 days, webhook `history` with `phase` 0/1/2, `chunk_order`, `progress`; media ids only for the last 14 days; declined → error 2593109; late → 2593108.
- Messages the owner sends from the phone app arrive as echoes (`from` = business, `to` = customer), and are free of charge:
```json
{"field":"smb_message_echoes","value":{"messaging_product":"whatsapp","metadata":{...},
 "message_echoes":[{"from":"<BUSINESS>","to":"<CUSTOMER>","id":"wamid.X","timestamp":"...","type":"text","text":{"body":"..."}}]}}
```
  `type` also `image|video|document|revoke{original_message_id}|edit{original_message_id,message}`. BSUID fields were added to edit/revoke echoes (11 Jun 2026). <https://developers.facebook.com/documentation/business-messaging/whatsapp/webhooks/reference/smb_message_echoes/>
- Lost on the phone app side: groups not synced; disappearing/view-once/live location off; broadcast lists read-only. Offboard only from the phone app → `account_update` `PARTNER_REMOVED`.

### 1.11 Errors to map [DOC] <https://developers.facebook.com/documentation/business-messaging/whatsapp/support/error-codes>

Token: 0, 190 → reconnect channel. Permission: 3, 10, 200–299. Rate: 4, 80007, 130429, 131056 → back off. Window closed: 131047 → offer template. Undeliverable: 131026. Marketing cap per user: 131049 (wait ≥24 h). Opt-out: 131050. Blocked by user: 130403. Billing: 131042. Policy: 368, 131031, 131048, 131064. BSUID not supported: 131062. Media: 131052 (their media), 131053 (yours). Template: 132000/132001/132005/132007/132012/132015 (paused)/132016 (disabled)/132018. Flow: 132068, 132069. Number: 131037 (display name), 133010 (not registered), 133005/133006/133008. Retryable: 1, 2, 131000, 131016.

### 1.12 What the owner must set up

1. Meta Business portfolio; app at developers.facebook.com with the WhatsApp use case (gives a test number). 2. Add a phone number not active in ordinary WhatsApp (or use coexistence), verify by OTP: `POST /{phone-number-id}/request_code`, `/verify_code`, then `/register` `{"messaging_product":"whatsapp","pin":"6-digit"}` [REPO]. 3. System user + permanent token with both permissions. 4. Business verification (raises 250→2,000, needed for Advanced Access). 5. Payment method in Billing Hub (now essential, see 1.1). 6. Display-name approval. 7. To host *other* businesses (SaaS): become Tech Provider, App Review for Advanced Access of both permissions, Embedded Signup. [DOC for 3–5, 7; order OWN]
- Profile: WhatsApp gives only `profile.name` (and username) in webhooks; **no customer avatar API**. [OWN] Own profile: `GET/POST /{phone-number-id}/whatsapp_business_profile`. [REPO]
- Block users: `/{phone-number-id}/block_users`. [REPO path]

---

## 2. Facebook Messenger Platform

Sources [DOC]: send <https://developers.facebook.com/documentation/business-messaging/messenger-platform/send-messages> · Send API ref <https://developers.facebook.com/docs/messenger-platform/reference/send-api/> · webhooks <https://developers.facebook.com/documentation/business-messaging/messenger-platform/webhooks> · changelog (to 28 Sep 2026) <https://developers.facebook.com/documentation/business-messaging/messenger-platform/changelog> · limits <https://developers.facebook.com/documentation/business-messaging/messenger-platform/overview/rate-limiting>

### 2.1 Key 2026 changes
- **Message tags `CONFIRMED_EVENT_UPDATE`, `ACCOUNT_UPDATE`, `POST_PURCHASE_UPDATE` are dead** — since 27 Apr 2026 they return error 100. Remaining: `HUMAN_AGENT` (7 days), `CUSTOMER_FEEDBACK` (with its template). Replacement: Messenger **utility templates** or Marketing Messages.
- Window after a Click-to-Messenger/Direct ad may run up to 7 days (28 Sep 2026).
- Stickers now arrive with attachment type `sticker` (dual `image`+`sticker` ended 30 Aug 2026). IG post shares: `ig_post` replaces `share`.
- Send API supports reactions (Dec 2025). Instagram handover protocol replaced by Conversation Routing (Oct 2025).

### 2.2 Send — `POST /{page-id}/messages` (or `/me/messages`) with Page access token
```json
{"recipient":{"id":"<PSID>"},"messaging_type":"RESPONSE","message":{"text":"Halo","metadata":"our-uuid"},
 "reply_to":{"mid":"m_..."}}
{"recipient":{"id":"<PSID>"},"messaging_type":"MESSAGE_TAG","tag":"HUMAN_AGENT","message":{"text":"..."}}
{"recipient":{"id":"<PSID>"},"message":{"attachment":{"type":"image|audio|video|file","payload":{"url":"https://...","is_reusable":true}}}}
{"recipient":{"id":"<PSID>"},"message":{"attachments":[{"type":"image","payload":{"url":"..."}}, ...]}}          // ≤30 images
{"recipient":{"id":"<PSID>"},"sender_action":"typing_on|typing_off|mark_seen"}                                  // separate call
// quick replies (≤13) & buttons (≤3) [OWN shapes]
{"message":{"text":"Pilih","quick_replies":[{"content_type":"text","title":"Ya","payload":"YES"}]}}
{"message":{"attachment":{"type":"template","payload":{"template_type":"button","text":"...","buttons":[{"type":"postback","title":"Ya","payload":"YES"},{"type":"web_url","title":"Web","url":"https://..."}]}}}}
{"message":{"attachment":{"type":"template","payload":{"template_type":"generic","elements":[{"title":"...","subtitle":"...","image_url":"...","buttons":[]}]}}}}
```
Response `{"recipient_id":"<PSID>","message_id":"m_..."}`. Text <2000 chars UTF-8, attachment ≤25 MB, metadata <1000 chars. `messaging_type`: the reference says `UPDATE`, the guide says `UPDATES` — use `RESPONSE` in the window. The `file` type and lists: Messenger has no list message; use generic template or quick replies.

Utility template: `POST /{page-id}/message_templates` `{"name","language":"id","category":"UTILITY","components":[{"type":"BODY","text":"... {{1}}","example":{"body_text":[["x"]]}}]}`; send `{"recipient":{"id"},"messaging_type":"UTILITY","message":{"template":{"name":"...","language":{"code":"id"},"components":[...]}}}`; permission `page_utility_messaging`; country eligibility not stated. [DOC] <https://developers.facebook.com/documentation/business-messaging/messenger-platform/send-messages/utility-messages>

### 2.3 Webhook
- Subscribe page: `POST /{page-id}/subscribed_apps?subscribed_fields=messages,message_echoes,messaging_postbacks,message_deliveries,message_reads,message_reactions,message_edits,messaging_referrals,messaging_optins,feed` with a Page token (`pages_manage_metadata`).
- Answer 200 within **5 s**; after 1 h of failures the app is **unsubscribed** from the page → must resubscribe (monitor this). Events may be unordered, sort by `timestamp` (ms).
```json
{"object":"page","entry":[{"id":"<PAGE_ID>","time":1458692752478,"messaging":[{
 "sender":{"id":"<PSID>"},"recipient":{"id":"<PAGE_ID>"},"timestamp":1458692752478,
 "message":{"mid":"m_...","text":"hello","quick_reply":{"payload":"YES"},"reply_to":{"mid":"m_..."},
  "attachments":[{"type":"image|video|audio|file|location|fallback|sticker|reel|ig_reel","payload":{"url":"...","sticker_id":"..."}}]}}]}]}
```
Other event objects next to `sender`: `postback{mid,title,payload,referral}`, `delivery{mids?,watermark}`, `read{watermark}` [OWN], `reaction{mid,action,emoji,reaction}`, `referral{ref,source,type,ad_id}` [OWN fields], `message.is_deleted`.
- **Echo**: `message.is_echo=true`, `sender` = page, `recipient` = PSID, `app_id`, `metadata`. Ours if `app_id` == our app; messages from Meta's own Page inbox carry app_id **26390203743090**. <https://developers.facebook.com/documentation/business-messaging/messenger-platform/webhooks/webhook-events/message-echoes>
- Delivery/read are watermarks: mark every outbound ≤ watermark. `mids` optional.
- **Media**: `payload.url` is a CDN link, download without token, expires → copy at once. [OWN expiry]
- Page comments: field `feed` (`entry[].changes[]{field:"feed",value:{item:"comment",verb:"add",comment_id,post_id,parent_id,from{id,name},message,created_time}}`) [OWN shape]. The private-replies page calls the field `pages_feed`. Public reply: `POST /{comment-id}/comments` `{"message"}`; hide: `POST /{comment-id}` `{"is_hidden":true}` with `pages_manage_engagement`, `pages_read_user_content` [OWN].
- **Private reply**: `POST /{page-id}/messages` `{"recipient":{"comment_id":"..."},"message":{...}}`; one per commenter, ≤7 days after the comment; continue only after they answer. [DOC] <https://developers.facebook.com/documentation/business-messaging/messenger-platform/discovery/private-replies>

### 2.4 Rules, limits, profile, setup
- 24 h window opened by message, CTA click, plugin/m.me, reaction, comment. `HUMAN_AGENT` 7 days, human-typed only, needs the "Human Agent" feature approved. Automated bots must answer in 30 s; disclose automation where law requires. [DOC policy]
- Rate: 200 calls × engaged users / 24 h; Send API 300/s text, 10/s audio-video; Conversations API 2/s; private replies 750/h.
- Errors: 10 permission (10/1893063 page restricted), 100 bad param, 190 token, 551 user unavailable, 613 rate, 1545041 window closed, 1893047 recipient unavailable.
- Profile: `GET /{PSID}?fields=first_name,last_name,profile_pic` + Page token [OWN fields]; needs *Business Asset User Profile Access* via App Review + business verification [DOC] <https://developers.facebook.com/docs/features-reference/business-asset-user-profile-access>.
- Setup: FB Login for Business → permissions `pages_messaging`, `pages_manage_metadata`, `pages_show_list`, `pages_read_engagement` (+ `pages_manage_engagement`, `pages_read_user_content` for comments), each with App Review; long-lived Page token via `GET /me/accounts`. [names mixed DOC/OWN]

---

## 3. Instagram messaging & comments

Sources [DOC]: overview <https://developers.facebook.com/documentation/instagram-platform/overview> · send <https://developers.facebook.com/documentation/instagram-platform/instagram-api-with-instagram-login/messaging-api.md> · login <https://developers.facebook.com/documentation/instagram-platform/instagram-api-with-instagram-login/business-login> · webhook examples <https://developers.facebook.com/documentation/instagram-platform/webhooks/examples> · fields <https://developers.facebook.com/documentation/instagram-platform/webhooks/fields> · changelog <https://developers.facebook.com/documentation/instagram-platform/changelog/>

| | Instagram Login (recommended) | Facebook Login |
|---|---|---|
| Host | `graph.instagram.com/v26.0` | `graph.facebook.com/v26.0` |
| Token | Instagram User token (60 d, refreshable) | Page access token of the linked Page |
| FB Page | not needed | required |
| Send | `POST /{ig-id}/messages` or `/me/messages` | `POST /{page-id}/messages` (Messenger Platform) |
| Permissions | `instagram_business_basic`, `instagram_business_manage_messages`, `instagram_business_manage_comments`, Human Agent | `instagram_basic`, `instagram_manage_messages`, `instagram_manage_comments`, `pages_show_list`, `pages_read_engagement`, `pages_manage_metadata`, Human Agent |
| App id/secret | Instagram app id | Meta app id |

A third "Unified Login" is described in the docs; not analysed. Since 28 Sep 2026 `graph.instagram.com` returns 400 for Facebook-Login-only parameters.

**OAuth (IG Login)**: `https://www.instagram.com/oauth/authorize?client_id=&redirect_uri=&response_type=code&scope=instagram_business_basic,instagram_business_manage_messages,instagram_business_manage_comments` → code (1 h, strip trailing `#_`) → `POST https://api.instagram.com/oauth/access_token` (form: client_id, client_secret, grant_type=authorization_code, redirect_uri, code) → short token → `GET https://graph.instagram.com/access_token?grant_type=ig_exchange_token&client_secret=&access_token=` → 60 days → `GET https://graph.instagram.com/refresh_access_token?grant_type=ig_refresh_token&access_token=` (token ≥24 h old). **Schedule the refresh**; an expired token cannot be refreshed.

**Subscribe**: `POST https://graph.instagram.com/v26.0/me/subscribed_apps?subscribed_fields=messages,message_echoes,messaging_postbacks,message_reactions,messaging_seen,messaging_referral,comments,live_comments` [OWN path; the setup page would not load].

**Send bodies** (response `{"recipient_id","message_id"}`):
```json
{"recipient":{"id":"<IGSID>"},"message":{"text":"≤1000 BYTES"},"reply_to":{"mid":"..."}}
{"recipient":{"id":"<IGSID>"},"message":{"attachments":[{"type":"image","payload":{"url":"..."}}]}}          // ≤10, png/jpeg ≤8 MB, or attachment_id
{"recipient":{"id":"<IGSID>"},"message":{"attachment":{"type":"audio|video|file","payload":{"url":"..."}}}}  // ≤25 MB; file = pdf only
{"recipient":{"id":"<IGSID>"},"message":{"attachment":{"type":"like_heart"}}}
{"recipient":{"id":"<IGSID>"},"message":{"attachment":{"type":"MEDIA_SHARE","payload":{"id":"<own post id>"}}}}
{"recipient":{"id":"<IGSID>"},"sender_action":"react|unreact","payload":{"message_id":"...","reaction":"❤️"}}
{"recipient":{"id":"<IGSID>"},"messaging_type":"MESSAGE_TAG","tag":"HUMAN_AGENT","message":{"text":"..."}}     // tag name from Send API ref
```
Quick replies (text only — phone/e-mail quick replies disabled 5 Oct 2026) and generic/button template: same JSON as Messenger [OWN]. No lists, no groups.

**Webhook** (`object:"instagram"`), messaging events:
```json
{"object":"instagram","entry":[{"id":"<IG_ID>","time":0,"messaging":[{"sender":{"id":"<IGSID>"},"recipient":{"id":"<IG_ID>"},"timestamp":0,
 "message":{"mid":"...","text":"...","is_echo":true,"is_deleted":true,"reply_to":{"mid":"..."},
   "attachments":[{"type":"image|video|audio|ig_post|ig_reel|story_mention","payload":{"url":"..."}}]}}]}]}
```
Variants: story reply `reply_to.story{url,id}`; `reaction{mid,action:"react|unreact",reaction,emoji}`; `postback{mid,title,payload}`; `referral{ref,source,type:"OPEN_THREAD"}`; `read{mid}` (single id, not a watermark); `message_edit{mid,text,num_edit}`. **No delivered event** — only `read`.
Echo: `is_echo:true`, sender = business; on FB-Login echoes come inside `messages`.

Comments — IG Login: `changes[]{field:"comments",value:{id,from{id,username},text,media{id,media_product_type}}}`; FB Login uses `comment_id`, `parent_id` and `media.ad_id/ad_title/original_media_id`. Mentions: FB Login field `mentions{media_id,comment_id}`; with IG Login they come inside `comments`. → parser must accept both `id` and `comment_id`.
Public reply: `POST /{ig-comment-id}/replies` `{"message"}`; hide `POST /{ig-comment-id}` `{"hide":true}`; delete `DELETE` [OWN].
**Private reply** [DOC]: `POST https://<host>/<ver>/<IG_ID>/messages` `{"recipient":{"comment_id":"..."},"message":{"text":"..."}}`; one per comment, ≤7 days (live: only during broadcast). <https://developers.facebook.com/documentation/instagram-platform/private-replies>

**Rules**: 24 h window (up to 7 days after Click-to-Direct ad); Human Agent 7 days (approval needed). Limits per account: 300/s text, 10/s media, conversations 2/s, private replies 750/h (live 100/s).
**Profile**: `GET /{IGSID}?fields=name,username,profile_pic,follower_count,is_user_follow_business,is_business_follow_user,is_verified_user`; only after the user messaged (commenters → "User consent is required"); `profile_pic` expires in days → copy. [DOC] <https://developers.facebook.com/documentation/business-messaging/instagram-messaging/features/user-profile>
**Owner setup**: professional (Business/Creator) account; in the IG app switch on *Settings → Messages → Connected tools: Allow access to messages* [OWN]; app Live; Advanced Access + App Review + business verification to serve non-role users; `comments`/`live_comments` webhooks need Advanced Access [OWN].

---

## 4. Telegram Bot API

Sources: <https://core.telegram.org/bots/api> (Bot API **10.3, 24 Aug 2026** = newest entry in the changelog copy of 26 Oct 2026) · <https://core.telegram.org/bots/faq> · <https://core.telegram.org/bots/features> [DOC]. The stored page cuts off before the method tables, so parameter lists marked [OWN] are from knowledge (stable for years).

- Base `https://api.telegram.org/bot<TOKEN>/METHOD`; JSON, form or multipart (uploads). Reply `{"ok":true,"result":{...}}` or `{"ok":false,"error_code":429,"description":"...","parameters":{"retry_after":5}}`. [DOC; retry_after OWN]
- **Webhook**: `setWebhook` `{url, secret_token (1–256 chars A-Za-z0-9_-), allowed_updates[], max_connections 1–100 (default 40), drop_pending_updates, ip_address, certificate}`. Verify by comparing header **`X-Telegram-Bot-Api-Secret-Token`** (plain equality; no HMAC). Ports 443/80/88/8443, valid TLS, no redirects. `chat_member`, `message_reaction`, `message_reaction_count` must be listed explicitly in `allowed_updates`. `getUpdates` doesn't work while a webhook is set; undelivered updates are kept ≤24 h. [DOC]
- Dedupe on `update_id`. Use one webhook URL per bot (`/webhook/telegram/{channel_uuid}`), since the payload does not name the bot. [OWN]

Send [OWN params]:
```json
POST /sendMessage  {"chat_id":123,"text":"Halo","parse_mode":"HTML","reply_parameters":{"message_id":55},
  "reply_markup":{"inline_keyboard":[[{"text":"Ya","callback_data":"yes"},{"text":"Web","url":"https://..."}]]}}
POST /sendPhoto    {"chat_id":123,"photo":"https://... | file_id","caption":"..."}
POST /sendDocument {"chat_id":123,"document":"...","caption":"..."}   /sendVideo {video}  /sendAudio {audio}  /sendVoice {voice, ogg-opus}
POST /sendLocation {latitude,longitude}   /sendMediaGroup {media:[2..10]}
POST /sendChatAction {"chat_id":123,"action":"typing"}
POST /setMessageReaction {"chat_id":123,"message_id":5,"reaction":[{"type":"emoji","emoji":"👍"}]}
POST /answerCallbackQuery {"callback_query_id":"..."}      // always answer
```
Message id = `result.message_id` — unique **only per chat**: store `chat_id:message_id`. Text ≤4096, caption ≤1024, callback_data ≤64 bytes. [OWN]

Inbound [OWN shape]:
```json
{"update_id":1,"message":{"message_id":10,"from":{"id":123,"first_name":"Budi","username":"budi","language_code":"id"},
 "chat":{"id":123,"type":"private"},"date":1766500000,"text":"/start REFCODE","reply_to_message":{},
 "photo":[{"file_id":"small"},{"file_id":"LARGEST_LAST"}],"document":{"file_id":"...","file_name":"a.pdf","mime_type":"..."},"caption":"..."}}
{"update_id":2,"callback_query":{"id":"...","from":{},"message":{"message_id":9,"chat":{"id":123}},"data":"yes"}}
```
Also `edited_message`, `message_reaction`, `my_chat_member` (user blocked the bot → status `kicked`).

- **Files**: `getFile?file_id=` → `file_path` → `https://api.telegram.org/file/bot<TOKEN>/<file_path>`; download ≤ **20 MB**, upload ≤ **50 MB** [DOC]. URL contains the token → proxy/copy server-side, never expose. Bigger: self-hosted Bot API server `--local` (no download limit, 2,000 MB upload). [REPO <https://github.com/tdlib/telegram-bot-api>]
- **No delivery/read receipts for bots**; status stops at "sent". [OWN]
- **Window**: none, but user must start the bot first. Deep link `https://t.me/<bot>?start=<≤64 chars>` = campaign/source tracking. [DOC]
- **Limits**: ~1 msg/s per chat, 20/min per group, ~30/s overall; paid broadcast up to 1,000/s at 0.1 Star per extra message (needs 100k Stars and 100k MAU). [DOC]
- Business/"Secretary Mode" bots: owner of a Telegram account connects the bot; updates `business_connection`, `business_message`, `edited_business_message`, `deleted_business_messages`; reply with `business_connection_id`, private chats with incoming message in last 24 h only. Lets an owner's *personal* Telegram feed the inbox. [DOC]
- Profile: `getUserProfilePhotos` / `getChat` [OWN]. Privacy mode hides ordinary group messages unless admin or `/setprivacy` off. [DOC]
- Owner setup: @BotFather `/newbot` → token. No review, no cost.

---

## 5. LINE Messaging API

Sources: official spec <https://github.com/line/line-openapi> (commit 3 Dec 2026) [REPO] · <https://developers.line.biz/en/reference/messaging-api/nojs/> · <https://developers.line.biz/en/docs/messaging-api/receiving-messages/> · <https://developers.line.biz/en/docs/messaging-api/verify-webhook-signature/> · <https://developers.line.biz/en/docs/messaging-api/pricing/index.html.md> [DOC]

- Base `https://api.line.me`; **binary content from `https://api-data.line.me`**. `Authorization: Bearer <channel access token>`.
- **Signature**: header `x-line-signature` (any case) = base64(HMAC-SHA256(raw body, **channel secret**)). No GET challenge; the console's Verify sends an empty `events: []` — must answer 200.
```php
$ok = hash_equals(base64_encode(hash_hmac('sha256', $request->getContent(), $channelSecret, true)), (string)$request->header('x-line-signature'));
```
- **Reply** `POST /v2/bot/message/reply` `{"replyToken":"...","messages":[≤5],"notificationDisabled":false}` — token single use, ~**1 minute**; **not counted** in quota. **Push** `POST /v2/bot/message/push` `{"to":"U...","messages":[≤5]}` + header `X-Line-Retry-Key: <uuid>` (409 = already accepted) — **counted** per recipient (1 request with 3 bubbles = 1). Strategy: try reply token when <50 s old, else push.
- Response `{"sentMessages":[{"id":"461...","quoteToken":"..."}]}`.
```json
{"type":"text","text":"Halo","quoteToken":"...","quickReply":{"items":[{"type":"action","action":{"type":"message","label":"Ya","text":"Ya"}}]}}   // ≤13 items
{"type":"image","originalContentUrl":"https://...","previewImageUrl":"https://..."}
{"type":"video","originalContentUrl":"https://...mp4","previewImageUrl":"https://...jpg"}
{"type":"audio","originalContentUrl":"https://...m4a","duration":60000}
{"type":"location","title":"...","address":"...","latitude":-6.2,"longitude":106.8}
{"type":"sticker","packageId":"446","stickerId":"1988"}
{"type":"template","altText":"...","template":{"type":"buttons","title":"...","text":"...","actions":[{"type":"postback","label":"Beli","data":"buy=1","displayText":"Beli"},{"type":"uri","label":"Web","uri":"https://..."}]}}
{"type":"flex","altText":"...","contents":{"type":"bubble","body":{}}}
```
**There is no outbound file/document message type** → send a link or Flex button. Media must be public HTTPS URLs (no upload). Buttons ≤4 actions, postback data ≤300, text ≤5000 [last three partly OWN]. Outbound `coupon` type exists.
- **Webhook**:
```json
{"destination":"U<bot>","events":[{"type":"message","mode":"active","timestamp":1462629479859,"webhookEventId":"01FZ...","deliveryContext":{"isRedelivery":false},
 "source":{"type":"user","userId":"U4af..."},"replyToken":"...",
 "message":{"id":"444...","type":"text","text":"Halo","quoteToken":"...","quotedMessageId":"...","markAsReadToken":"..."}}]}
```
  message types text/image/video/audio/file(`fileName,fileSize`)/location/sticker; events `follow, unfollow, postback{data,params}, unsend{messageId}, messageEdited, join, leave, memberJoined, memberLeft, accountLink, beacon, videoPlayComplete, delivery`(PNP). `mode:"standby"` = another module owns the chat: don't reply. **No delivery/read webhook, no reaction, no echo of messages typed in LINE's own manager** [last part OWN].
- Dedupe on `webhookEventId`; redelivery is off by default (switch on in console); long failure → LINE may suspend delivery.
- Media: `GET https://api-data.line.me/v2/bot/message/{messageId}/content` (video/audio: check `/content/transcoding` first); deleted "after a certain period" → fetch at once. `contentProvider.type=external` → use its URL.
- On `unsend`, LINE asks you to remove the message from your system.
- Extras: typing `POST /v2/bot/chat/loading/start` `{"chatId":"U..","loadingSeconds":5..60 step 5}`; read `POST /v2/bot/chat/markAsRead` `{"markAsReadToken":"..."}`; profile `GET /v2/bot/profile/{userId}` → `displayName,pictureUrl,statusMessage,language`; quota `GET /v2/bot/message/quota` + `/quota/consumption`; set webhook by API `PUT /v2/bot/channel/webhook/endpoint` `{"endpoint"}` [PUT: OWN].
- Limits: most endpoints 2,000 req/s per channel; 429; body ≤2 MB. Quota exhausted → error (429), message not sent.
- Price: free plan + paid tiers per country. Japan free = 200/month [DOC]. **Indonesia's tiers not found**. Thailand starts charging Reply API above 25,000/month from 1 Feb 2027 [3P <https://www.relevantaudience.com/social-media-marketing/line-reply-api-25000-free-messages-agency-global-platform/>]; no such notice seen for Indonesia.
- Owner setup: LINE Official Account → enable Messaging API in OA Manager (creates the channel) → Developers console: channel secret, long-lived token, webhook URL, "Use webhook" on; turn off auto-reply greetings. [OWN]

---

## 6. Viber bot

Sources: commercial model <https://help.viber.com/hc/articles/15247629658525>, FAQ <https://help.viber.com/hc/en-us/articles/15383950711197>, <https://developers.viber.com/docs/api/rest-bot-api/> [DOC, but the page body didn't render its API details] · official SDK <https://github.com/Viber/viber-bot-python> [REPO]

- Still alive (REST API 7.3.0) but **since 5 Feb 2024 new bots exist only on commercial terms, via a Viber partner** (or manual review): **EUR 115/bot/month** per the main article (the FAQ still says EUR 100), session messages within 24 h free, bot-initiated messages billed per delivered message by country. Old bots stay on the legacy model. → low priority for Indonesian SMEs; ship as optional.
- Base `https://chatapi.viber.com/pa`; auth: `auth_token` in JSON body (SDK) or header `X-Viber-Auth-Token` [OWN]. Endpoints `/set_webhook`, `/send_message`, `/get_account_info`, `/get_user_details` (2 calls/12 h per user), `/get_online`.
```json
POST /set_webhook {"url":"https://...","event_types":["delivered","seen","failed","subscribed","unsubscribed","conversation_started"]}
POST /send_message {"receiver":"<user id>","sender":{"name":"Toko","avatar":"https://..."},"tracking_data":"...","type":"text","text":"Halo",
  "keyboard":{"Type":"keyboard","Buttons":[{"ActionType":"reply","ActionBody":"yes","Text":"Ya"}]}}
 type picture {text,media,thumbnail} | video {media,size,duration} | file {media,size,file_name} | location | contact | sticker | url | rich_media
```
  Response `{"status":0,"status_message":"ok","message_token":"..."}` — HTTP is 200 even on error; check `status`.
- Signature: header `X-Viber-Content-Signature` = **hex** HMAC-SHA256(raw body, auth token). [REPO]
- Webhook: `{"event":"message","timestamp":..,"message_token":..,"sender":{"id","name","avatar","language","country"},"message":{"type":"text","text","media","file_name","tracking_data"}}`; status events `delivered|seen|failed {message_token,user_id}`. `conversation_started` permits exactly one welcome message (returned in the HTTP response [OWN]). Setting the webhook triggers a `webhook` event that needs a 200.

---

## 7. TikTok

### 7a. TikTok Business Messaging API (DMs to a TikTok Business account)

The official portal (<https://business-api.tiktok.com/portal/docs?id=1832184403754242> and siblings) is JavaScript-only: **contents not readable**. The shapes below are read from Chatwoot's production connector (open source, HEAD 24 Dec 2026), which cites those doc ids [3P code <https://github.com/chatwoot/chatwoot>, `app/services/tiktok/*`, `app/controllers/webhooks/tiktok_controller.rb`]; I read them for facts only.

- **Availability**: not for accounts registered in the EEA, Switzerland, UK [3P Chatwoot, respond.io]; Infobip adds the US. **Indonesia is on no exclusion list**, and Indonesian vendor Qiscus sells it, but no official page confirming Indonesia was readable. Status "open beta", free [3P <https://respond.io/help/tiktok/tiktok-overview>].
- **Access**: developer account → app in TikTok API for Business portal → **apply for Business Messaging API access** (use case, data handling; days to weeks) → scope "TikTok Accounts". Business accounts only; the account should accept DMs from everyone. [3P <https://developers.chatwoot.com/self-hosted/configuration/features/integrations/tiktok.md>]
- **OAuth**: `https://www.tiktok.com/v2/auth/authorize?client_key=&response_type=code&redirect_uri=&state=&scope=user.info.basic,user.info.username,user.info.stats,user.info.profile,user.account.type,user.insights,message.list.read,message.list.send,message.list.manage` → `POST https://business-api.tiktok.com/open_api/v1.3/tt_user/oauth2/token/` `{client_id,client_secret,grant_type:"authorization_code",auth_code,redirect_uri}` → `data{open_id (= business_id),access_token,refresh_token,expires_in,refresh_token_expires_in,scope}`; refresh `/tt_user/oauth2/refresh_token/`. Access token lives **1 day**; refresh under a lock.
- Header `Access-Token: <token>`; every response `{"code":0,"message":"OK","data":{}}` — check `code`.
```json
POST /open_api/v1.3/business/message/send/
{"business_id":"<open_id>","recipient_type":"CONVERSATION","recipient":"<conversation_id>","message_type":"TEXT","text":{"body":"Halo"},
 "referenced_message_info":{"referenced_message_id":"..."}}            // or "message_type":"IMAGE","image":{"media_id":"..."}
→ data.message.message_id
```
  Image upload: multipart `POST /business/message/media/upload/` `{business_id,media_type:"IMAGE",file}` → `data.media_id`; JPG/PNG <3 MB. Capability check `GET /business/message/capabilities/get/?business_id&conversation_id&conversation_type=SINGLE&capability_types=["IMAGE_SEND"]` (image sending depends on both countries). Text and attachment can't be combined.
- **Webhook registration by API**: `POST /business/webhook/update/` `{app_id,secret,event_type:"DIRECT_MESSAGE",callback_url}` (one per app).
- **Signature**: header `Tiktok-Signature: t=<unix>,s=<hex>`; `s = HMAC-SHA256("{t}.{raw_body}", app_secret)`; reject stale t.
- **Events**: `{"event":"im_receive_msg|im_send_msg|im_mark_read_msg","user_openid":"<business_id>","content":"<JSON STRING>"}`; decode `content` again → `{conversation_id,message_id,type:"text|image|share_post|sticker|...",timestamp(ms),from,to,from_user{id},to_user{id},text{body},image{media_id},share_post{embed_url},referenced_message_info{}}`. `im_send_msg` = echo of anything sent, including from the TikTok app (delay 2 s and dedupe by message_id). Read: `content.read.last_read_timestamp`.
- **Media download**: `POST /business/message/media/download/` `{business_id,conversation_id,message_id,media_id,media_type}` → `data.download_url`, fetched with header `x-user: <access token>`.
- **Rules** [3P respond.io, Qiscus]: user must write first; **48-hour window, max 10 messages** until the user replies again; 10 QPS; Qiscus reports 100–200 conversations/day per account (error 40064). No buttons/lists, no video/voice sending.

### 7b. TikTok Shop customer-service API — also Tokopedia (see 9)

Official docs (<https://partner.tiktokshop.com>, <https://partner.tokopedia.com>) are JS-only: **not readable**. Shapes from the community PHP SDK [3P <https://github.com/EcomPHP/tiktokshop-php>, Jul 2026].

- Base `https://open-api.tiktokglobalshop.com`; paths `/customer_service/{version, e.g. 202309}/…`; header `x-tts-access-token`; query `app_key,timestamp,shop_cipher,sign`.
- **Sign**: `hex(HMAC-SHA256(secret + path + ksort(query except sign,access_token) as key.value + body(if not GET/multipart) + secret, secret))`.
- `GET conversations?page_size=20` · `GET conversations/{id}/messages` · `POST conversations/{id}/messages` `{"type":"TEXT","content":"{\"content\":\"Halo\"}"}` (content is a JSON **string**; inner key [OWN]) · `POST conversations/{id}/messages/read` · `POST conversations` `{buyer_user_id}` · multipart `POST images/upload` (field `data`) · `GET/PUT agents/settings`.
- **Webhook**: `{"type":14,"tts_notification_id":"...","shop_id":"...","timestamp":...,"data":{...}}`; type **13** NEW_CONVERSATION, **14** NEW_MESSAGE, 33 NEW_MESSAGE_LISTENER (creator) [3P <https://hookdeck.com/webhooks/tiktok-shop/events>]. Signature: header `Authorization` = hex HMAC-SHA256(app_key + raw_body, app_secret).
- Access: app in Partner Center, seller authorises the shop; the customer-service scope needs approval [OWN]. Qiscus: readable text/image/video/product/invoice, sendable text & image. [3P <https://documentation.qiscus.com/app-center/tiktok-shop-partner-center--ttspc->]

---

## 8. Shopee Open Platform — seller chat

Official docs (<https://open.shopee.com>) are JS-only: **not readable**. Sources are third-party reports citing Shopee guide/announcement numbers, plus the community SDK <https://github.com/EcomPHP/shopee-php> (6 Dec 2026).

- **Access is the blocker.** Chat module is *whitelist only*; **Shopee stopped accepting third-party/ISV customer-service apps on 18 Nov 2024** (announcement 1026). App type "ERP System" excludes Chat and Ads APIs. [3P <https://github.com/Hinten/next_erp/issues/1524>, <https://github.com/blogminhquy/javis-store/pull/82>]
- Remaining route: the **seller's own app**, type *Seller In House System*, partner id/key of the seller, then ask the shop's Account Manager for SellerChat. Discretionary; reports for VN/BR say Preferred/Mall or managed shops. Qiscus' current guide for ID/MY uses exactly this per-seller In-House app (dev account ~3 working days, go-live ~24 h, IP whitelist) [3P <https://documentation.qiscus.com/app-center/shopee>]. → our connector must accept **per-tenant partner_id/partner_key**, and be marked "needs Shopee's approval".
- Reported chat policy: **no chatbot replies, no broadcast, no proactive order updates** over chat (guide 34, BR) [3P] → disable AI auto-reply on this channel by default.
- Host `https://partner.shopeemobile.com/api/v2/`, sandbox `https://openplatform.sandbox.test-stable.shopee.sg/api/v2/`.
- **Sign** (query `partner_id,timestamp,access_token,shop_id,sign`): `hex(HMAC-SHA256(partner_id + "/api/v2/…path" + timestamp + access_token + shop_id, partner_key))`; for auth calls only `partner_id+path+timestamp`. Access token 4 h, refresh token 30 days [OWN]; shop authorisation ≤1 year [3P].
- Endpoints: `sellerchat/get_conversation_list?direction=latest&type=all`, `get_message?conversation_id`, `get_one_conversation`, `read_conversation {conversation_id,last_read_message_id}`, `upload_image` (multipart `file`) → url, `send_autoreply_message`, `delete_message`…
```json
POST sellerchat/send_message {"to_id":123,"message_type":"text","content":{"text":"Halo"}}     // image: {"image_url":"..."} [OWN key]
```
- **Push**: Webchat Push code **10**. Signature header `Authorization` = hex HMAC-SHA256(callback_url + "|" + raw_body, partner_key) — the URL must match the registered one exactly. Message content only when the notification `type = message`. [3P]

---

## 9. Tokopedia, Lazada

**Tokopedia** — the separate Tokopedia Open API is a dead end for new work. Tokopedia told developers to register on TikTok Shop Partner Center (TTSPC) by 31 Aug 2024 and integrate the "Shop | Tokopedia" API [DOC <https://developer.tokopedia.com/news/toko-ttspc0>]; POS vendor majoo announced on 17 Dec 2025 that it is closing its Tokopedia integration, as Tokopedia no longer gives technical/API maintenance updates [3P <https://majoo.id/blog/detail/pengumumanresmipenyesuaianlayananintegrasitokopediadimajoo>]. No page with an explicit switch-off date found. Tokopedia chat now arrives through the TikTok Shop customer-service API (7b), as Qiscus' "Tokopedia and TikTok Shop Chat" does. Partner portal for ID: <https://partner.tokopedia.com>. → build **one** connector "TikTok Shop / Tokopedia".

**Lazada IM** — official pages returned metadata only, **not readable** (<https://open.lazada.com/apps/doc/api?path=%2Fim%2Fsession%2Flist> exists [SNIP]). From community docs [3P <https://github.com/xKeNcHii/lazada-sdk/blob/main/docs/api/instant-messaging-api.md>]:
- Indonesia base `https://api.lazada.co.id/rest`; common params `app_key,timestamp(ms),access_token,sign_method=sha256,sign`; sign = UPPER hex HMAC-SHA256(path + ksorted key.value, app_secret) [OWN].
- `POST /im/message/send` `{session_id, template_id, txt|img_url,width,height|item_id|order_id|promotion_id|video_id}`; template_id 1 text, 3 image, 4 emoji, 6 video, 10006 item, 10007 order, 10008 voucher, 10010 follow invite → `data.message_id`.
- `GET /im/session/list {start_time,page_size,last_session_id}`, `/im/session/get`, `GET /im/message/list {session_id,start_time,page_size}` (`from_account_type` 1 buyer, 2 seller; `status` 1 = recalled; `auto_reply`), `POST /im/session/read`, `/im/session/open {order_id ≤30 days}`, `/im/message/recall` (≤2 min).
- Access: developer account with approved company data (1–3 days) → apply for an **in-house IM chat app** → whitelist seller id → Push Mechanism → enable "Instant Messaging" → seller authorises [3P <https://documentation.qiscus.com/app-center/lazada-chat-new-docs>]. Push payload and signature **not verified**; fall back to polling `/im/session/list`.

---

## 10. E-mail (IMAP/SMTP)

- **Gmail**: basic password is gone; use (a) **app password** — needs 2-Step Verification; not available with security-key-only 2SV, on work/school accounts, or with Advanced Protection; all revoked on password change [DOC <https://support.google.com/mail/answer/185833?hl=en>]; or (b) **OAuth XOAUTH2** with scope `https://mail.google.com/`; SASL = base64(`user={email}\x01auth=Bearer {token}\x01\x01`) [DOC <https://developers.google.com/workspace/gmail/imap/xoauth2-protocol>]. The scope is *restricted*: public apps need Google verification (plus annual security assessment when data is stored on servers [OWN]). For self-hosted installs let each owner use their own Google Cloud project, or an app password. Hosts `imap.gmail.com:993`, `smtp.gmail.com:465/587` [OWN].
- **Microsoft 365**: IMAP/POP basic auth is already off → OAuth only [OWN]. **SMTP AUTH basic**: unchanged until end of Dec 2026, then **disabled by default for existing tenants** (admin can re-enable), unavailable by default for tenants created afterwards; final removal date to be announced in H2 2027 [message-center mirror <https://mc.merill.net/message/MC786329>, 27 Jan 2026]. A later report says disabling starts **late January 2027** with exemptions for ≤50 mailboxes until 31 Mar 2027 [3P <https://petri.com/exchange-online-smtp-auth-basic-auth-exemptions/>]; Microsoft's own post opened without its body. Build OAuth: scopes `https://outlook.office.com/IMAP.AccessAsUser.All`, `https://outlook.office.com/SMTP.Send`, `offline_access`; hosts `outlook.office365.com:993`, `smtp.office365.com:587` STARTTLS [OWN]. Alternative: Microsoft Graph `Mail.ReadWrite`/`Mail.Send`.
- cPanel/Hostinger-type mail: plain IMAP 993 / SMTP 465 with password works [OWN].
- **Threading** (RFC 5322) [OWN]: outbound sets our own `Message-ID: <{uuid}@{domain}>`, `In-Reply-To: <last inbound id>`, `References: <all ids…>`, same subject with `Re:`. Inbound match order: `In-Reply-To` → any id in `References` → token in a plus-address (`support+{conv}@`) → else new conversation. Store Message-ID per message, dedupe on it.
- **Fetching** [OWN]: keep `UIDVALIDITY` + last `UID` per folder, `UID FETCH n:*`, 1-min scheduler or IDLE worker; read with `BODY.PEEK[]` so it stays unread. PHP's bundled IMAP extension was removed from core in 8.4 → use a pure-PHP client (`webklex/php-imap`), sending through Symfony Mailer. Also poll *Sent* to capture replies written elsewhere.
- Ignore loops: `Auto-Submitted` ≠ no, `Precedence: bulk/list`, `X-Auto-Response-Suppress`, `List-Id`, own address; parse DSN (`multipart/report`) → failed. Sanitise HTML, block remote images, rewrite `cid:`. [OWN]
- No delivery/read status over SMTP. [OWN]

---

## 11. SMS

### 11a. Twilio
Sources: OpenAPI <https://github.com/twilio/twilio-oai> [REPO], PHP SDK validator <https://github.com/twilio/twilio-php/blob/main/src/Twilio/Security/RequestValidator.php> (15 Dec 2026) [REPO], webhook params <https://www.twilio.com/docs/messaging/guides/webhook-request> [DOC], Indonesia <https://www.twilio.com/en-us/guidelines/id/sms> [DOC].

- `POST https://api.twilio.com/2010-04-01/Accounts/{AccountSid}/Messages.json`, Basic auth `AccountSid:AuthToken` (or API key), **form-encoded**: `To`, `From` or `MessagingServiceSid`, `Body` (≤1,600), `MediaUrl`, `StatusCallback`, `ContentSid`, `ContentVariables`, `SendAt`+`ScheduleType=fixed`, `ValidityPeriod` (1–36000 s) → 201 `{"sid":"SM…","status":"queued",…}`.
- Statuses: `accepted scheduled queued sending sent delivered undelivered failed read partially_delivered canceled receiving received`. Status callback form: `MessageSid, MessageStatus, ErrorCode, To, From` [OWN list].
- Inbound (form): `MessageSid, AccountSid, MessagingServiceSid, From, To, Body, NumMedia, MediaUrl{N}, MediaContentType{N}, NumSegments, ProfileName, WaId, ButtonPayload, ButtonText, OriginalRepliedMessageSid`. Reply with TwiML; empty = `<Response/>` `text/xml`.
- **`X-Twilio-Signature`** = base64(HMAC-SHA1(full URL + ksorted `key.value` of POST params, AuthToken)). **New**: if header `X-Twilio-Webhooks-Signature-Settings: key=…,algorithm=HMAC_SHA256` is present, use that algorithm with the SharedKey secret. JSON bodies: query `bodySHA256`. Check with and without port; behind a proxy build the URL from the public `APP_URL`. Best: use the SDK's `RequestValidator`.
- **Indonesia: two-way SMS not supported**, no local long/short codes; alphanumeric sender must be pre-registered (international ~4 weeks, domestic ~3), unregistered traffic to Telkomsel, Axiata, Smart blocked since 21 Sep 2024; senders with <1,000 SMS per network per 3 months are deprovisioned. → in Indonesia SMS is **outbound notification/OTP only**; hide the inbox reply expectation.

### 11b. Zenziva (Indonesia)
Official docs sit behind the console; not read. From community package [3P <https://github.com/kevinpurwito/laravel-zenziva>, 2022 — verify against the customer's dashboard]:
- Console type: `POST https://console.zenziva.net/reguler/api/sendsms/` `{userkey,passkey,to,message}`; WA `/wareguler/api/sendWA/`; WA file `/wareguler/api/sendWAFile/` `{to,link,caption}`; voice `/voice/api/sendvoice/`; OTP on the GSM type `/api/sendOTP/` `{nohp,kode_otp}`; balance `GET /api/balance/?userkey&passkey`. GSM type host `gsm.zenziva.net`, params `nohp,pesan`.
- Response `{"messageId":"157365","to":"0811…","status":"1","text":"Success"}` (status "1" = OK). No inbound webhook seen. Make URLs configurable.

---

## 12. Unofficial WhatsApp gateways (Indonesia)

Warning to show in the UI: these drive a WhatsApp Web session by QR; not authorised by Meta, number can be banned. [OWN]

### 12a. Fonnte [DOC]
<https://docs.fonnte.com/api-send-message/> · <https://docs.fonnte.com/webhook-reply-message/> · <https://docs.fonnte.com/update-12-januari-2026/>
- `POST https://api.fonnte.com/send`, header **`Authorization: <device token>`** (no "Bearer"); form, multipart or JSON. Params (send all as strings where stated): `target` (comma list, group id), `message` (≤60,000), `url` (public file, plan super/advanced/ultra), `file` (upload), `filename`, `schedule` (unix), `delay` ("5-100"), `countryCode` ("62" default, "0" off), `location` "lat,long", `typing`, `duration`, `choices`/`select`/`pollname` (poll), `inboxid` (quote-reply; stored 3 days), `followup`, `sequence`, `preview`, `connectOnly`, `data` (JSON batch). File ≤4 MB.
- OK: `{"status":true,"id":["80367170"],"process":"pending","requestid":2937124,"target":["62822…"],"detail":"success! message in queue"}`. Fail: `{"status":false,"reason":"token invalid | target invalid | insufficient quota | url unreachable | file size must under 4MB | …"}` (HTTP may still be 200 → check `status`).
- Webhook (JSON POST, set per device): `device, sender, message, text, member (group), name, location, pollname, choices, url, filename, extension, timestamp, inboxid`. `url/filename/extension` only on the all-feature package. **No signature documented** → secret random path per device. Must answer 200; since 12 Jan 2026 failures retry 15× at 1/min; built-in autoreply is off when a webhook is set. A separate message-status webhook exists [OWN: fields `device,id,stateid,status,state`]. No message id in the documented payload → dedupe on `inboxid`, else hash(device,sender,timestamp,message).

### 12b. Wablas [DOC, partly]
<https://pati.wablas.com/documentation/api> (each customer has a server subdomain: pati, deu, … → configurable base URL)
- Auth header `Authorization: <TOKEN>.<SECRET_KEY>`; V1 GET `?token=TOKEN.SECRET`.
- V1 form POST `/api/send-message {phone,message}`, `/api/send-image {phone,image,caption}`, `/api/send-document {phone,document}`, `/api/send-video`, `/api/send-audio`; V2 JSON `/api/v2/send-message` `{"data":[{"phone":"62…","message":"…","ref_id":"our-id"}]}` ≤50 rows; V2 variants exist for image/audio/document/video/link/list/schedule/location. Text/caption ≤1,024; media ≤2 MB.
- Response `{"status":true,"message":"…","data":{"device_id":"…","quota":…,"messages":[{"id":"…","phone":"…","message":"…","status":"pending","ref_id":"…"}]}}`; queue ack ≠ delivered. Device: `GET /api/device/info?token=`; set webhook `POST /api/device/change-webhook-url {webhook_url}`.
- **Incoming and tracking webhook payloads could not be read** (page is longer than the reader's limit). From knowledge [OWN — confirm by logging a real call]: incoming `id, pushName, isGroup, group{subject,owner,participants}, message, phone, messageType, file, mimeType, url, deviceId, sender, timestamp`; tracking `id, phone, status(pending|sent|delivered|read|cancel|reject), note, deviceId`. Write the parser defensively (`phone ?? sender`).

---

## 13. X (Twitter) DM

Sources [DOC]: pricing <https://docs.x.com/x-api/getting-started/pricing.md> · migrate <https://docs.x.com/xchat/migrate-from-legacy-dms.md> · send <https://docs.x.com/x-api/direct-messages/manage/integrate.md> · webhooks <https://docs.x.com/x-api/webhooks/introduction> · activity <https://docs.x.com/x-api/activity/introduction.md>

- **Pay-per-use**: DM create **$0.015/request**, DM read **$0.010/event**, webhook `dm.received`/`chat.received` **$0.010/event**; sent/read/typing events free. Spending cap configurable.
- **Breaking next week**: from **1 Jan 2027 00:00 UTC** 1:1 chats between accounts that have X Chat keys become **end-to-end encrypted X Chat** (`/2/chat/*`, `chat.*` events). Legacy DM endpoints stay (no sunset scheduled) only for old unencrypted messages and accounts without keys. Encryption must happen in the client with X's "Chat XDK"; hand-rolled crypto is discouraged; no PHP XDK seen. OAuth 1.0a retires 31 Mar 2027. → recommend **not building X now**, or legacy-only as experimental.
- Legacy: `POST https://api.x.com/2/dm_conversations/with/{participant_id}/messages` `{"text":"…","attachments":[{"media_id":"…"}]}` (1 attachment), or `/2/dm_conversations/{id}/messages`; OAuth2 PKCE user token scopes `dm.read dm.write tweet.read users.read offline.access`. Response `data{dm_conversation_id,dm_event_id}` [OWN].
- Webhook: `POST /2/webhooks` (app bearer) then `POST /2/activity/subscriptions`. CRC: GET `?crc_token=` → `{"response_token":"sha256="+base64(HMAC-SHA256(crc_token, client_secret))}`; rechecked regularly. POST signature `X-Twitter-Webhooks-Signature-OAuth2: sha256=<base64>` (client secret), legacy `X-Twitter-Webhooks-Signature` (consumer secret). Answer in 10 s. Self-serve ≤1,500 subscriptions.

---

## 14. Google Business Messages, Slack, Discord

- **Google Business Messages: shut down 31 July 2024** ("We will be winding down Google Business Messages on July 31, 2024") [SNIP of developers.google.com]; its guide address now serves *RCS for Business* content [DOC <https://developers.google.com/business-communications/business-messages/guides>]. Don't build. RCS for Business needs a registered partner; Twilio exposes RCS via Messaging Services.
- Slack/Discord — useful for internal notifications, not customer channels; not researched. Slack incoming webhook `POST {url} {"text":"…"}`; Slack signing `X-Slack-Signature = v0=HMAC-SHA256("v0:{ts}:{body}")`; Discord webhook `POST {url} {"content":"…"}`. [OWN]

---

## 15. Payments

### 15a. Midtrans
Sources: <https://github.com/Midtrans/midtrans-php> [REPO] · payment link <https://docs.midtrans.com/reference/create-payment-link> [DOC] · notifications <https://docs.midtrans.com/reference/handle-notifications> [DOC]

- Auth Basic `base64(ServerKey + ":")`. Snap: `POST https://app.midtrans.com/snap/v1/transactions` (sandbox `https://app.sandbox.midtrans.com/snap/v1/transactions`) `{"transaction_details":{"order_id":"INV-1","gross_amount":10000},"customer_details":{…},"item_details":[…],"expiry":{…}}` → `{"token","redirect_url"}`. Send `redirect_url` in chat.
- **Payment Link**: `POST https://api.midtrans.com/v1/payment-links` (sandbox `https://api.sandbox.midtrans.com/v1/payment-links`; production host from the SDK's base URL, not stated on the page) `{"transaction_details":{"order_id","gross_amount","payment_link_id"?},"usage_limit":1,"expiry":{"duration":1,"unit":"day"},"item_details":[…],"customer_details":{…},"title":"≤40","enabled_payments":[…]}` → `{"order_id","payment_url"}`; `unit` = `day|hour|minute`; 409 duplicate order_id.
- **Notification** (JSON POST): `order_id, transaction_id, transaction_status, fraud_status, status_code, gross_amount ("10000.00"), payment_type, signature_key, transaction_time, currency, merchant_id`. Verify `signature_key === hash('sha512', order_id.status_code.gross_amount.serverKey)` using gross_amount exactly as sent. (The doc calls the secret "SignatureSecretKey"; that this is the Server Key is [OWN], long-standing.) With payment links the notification's order_id may carry a suffix [OWN] → match by prefix/metadata.
- Paid ⇔ status_code 200 + fraud_status accept + `settlement` or `capture`. Others pending, deny, cancel, expire, failure, refund, partial_refund [OWN list]. May arrive out of order; idempotent by order_id. Retries depend on your HTTP code (2xx none; 500 once; 503 4×; 400/404 2×; other 5×). Timeout 30 s, aim <5 s. Extra targets: headers `X-Append-Notification` / `X-Override-Notification`. Double-check: `GET https://api.midtrans.com/v2/{order_id}/status`.

### 15b. Xendit
Sources: SDK 7.0.0 <https://github.com/xendit/xendit-php> [REPO] · migrate <https://docs.xendit.co/docs/migrate-to-payment-session> · create session <https://docs.xendit.co/apidocs/create-session.md> · webhook <https://docs.xendit.co/apidocs/webhook-notification-sent-defined-webhook-url-updates-payment-session.md>, <https://docs.xendit.co/docs/handling-webhooks> [DOC]

- **Invoice API is now "legacy Payment Links"**; Xendit steers to **Payment Session**. No sunset date found; `/v2/invoices` is still in the SDK. Build Sessions first, Invoice as option.
- Auth Basic `base64(SecretKey + ":")`, base `https://api.xendit.co`.
- **New**: `POST /sessions` `{"reference_id":"INV-1","session_type":"PAY","mode":"PAYMENT_LINK","amount":10000,"currency":"IDR","country":"ID","customer":{"reference_id":"c1","type":"INDIVIDUAL","email":"…","mobile_number":"+62…","individual_detail":{"given_names":"Budi"}},"items":[…],"expires_at":"…","success_return_url":"https://…","cancel_return_url":"https://…"}` → 201 `{"payment_session_id":"ps-…","status":"ACTIVE","payment_link_url":"https://xen.to/…"}`. `GET /sessions/{id}`. (`customer` was marked not required, but error MISSING_CUSTOMER exists — send it. Customer `reference_id` reuse → 409; then pass `customer_id`.)
  Webhook `{"event":"payment_session.completed|payment_session.expired","business_id","created","data":{"payment_session_id","reference_id","status","amount","payment_id",…}}`; optional `payment.succeeded`, `payment.failure`.
- **Legacy**: `POST /v2/invoices` `{"external_id","amount","description","invoice_duration":172800 (s),"currency":"IDR","customer":{…},"success_redirect_url"}` → `id, invoice_url, status`. Callback flat: `id, external_id, status PAID|SETTLED|EXPIRED, amount, paid_amount, paid_at, payment_method, payment_channel…`. Expire: `POST /invoices/{id}/expire!`.
- **Verify**: header **`x-callback-token`** equals the token in Dashboard → Webhooks (`hash_equals`; static, not an HMAC). Retries ≤6 with back-off; dedupe on payment_session_id+event. Confirm amount server-side.

---

## 16. RajaOngkir (Komerce) shipping cost [DOC]

<https://rajaongkir.com/docs/shipping-cost/getting_started/endpoint> · <https://rajaongkir.com/docs/shipping-cost/endpoint-rajaongkir-for-search-base/calculate-domestic-cost> · <https://www.rajaongkir.com/docs/shipping-cost/endpoint-rajaongkir-for-search-base/search-destination-rajaongkir>

- Base **`https://rajaongkir.komerce.id/api/v1/`** (the old `api.rajaongkir.com/starter|basic` and `pro.rajaongkir.com` hosts are superseded [OWN]). Header `key: <Shipping Cost API key>`.
- `GET destination/domestic-destination?search=menteng&limit=10&offset=0` → `data[]{id,label,province_name,city_name,district_name,subdistrict_name,zip_code}`
- `POST calculate/domestic-cost` **form-urlencoded** `origin=<id>&destination=<id>&weight=<gram>&courier=jne:jnt:sicepat&price=lowest` → `data[]{name,code,service,description,cost,etd}` (colon-joined couriers [OWN]; doc examples show jne, jnt, sicepat)
- `POST track/waybill` (`awb`, `courier` [OWN params]); international: `destination/international-destination`, `calculate/international-cost`.
- A second "step-by-step" set exists (province → city → district, `calculate/district/domestic-cost` [OWN path]).
- Envelope `{"meta":{"message","code","status"},"data":…}`; 400/404 not found, 422 bad courier. IDs differ from the old API's city ids. Plan quotas not found on the pages read → cache results (e.g. 24 h).
- Key: account at collaborator.komerce.id [OWN].

---

## 17. Connector design consequences (from the facts above)

1. **Capability matrix**

| Channel | Free-form window | Outside window | Buttons / list | Outbound file | Delivered / read | Echo from native app | Inbound signature |
|---|---|---|---|---|---|---|---|
| WhatsApp Cloud | 24 h (7 d after CTWA ad reply is free) | template | 3 / 10 | yes | yes / yes | coexistence only | X-Hub-Signature-256 |
| Messenger | 24 h | HUMAN_AGENT 7 d, utility template | quick reply 13, btn 3 | yes | yes / yes (watermark) | yes | X-Hub-Signature-256 |
| Instagram | 24 h | HUMAN_AGENT 7 d | quick reply, btn | PDF only | no / yes | yes | X-Hub-Signature-256 |
| Telegram | none (after /start) | — | inline keyboard | yes ≤50 MB | no / no | business mode | secret header (equality) |
| LINE | none; push is paid quota | — | templates, flex, 13 QR | **no** | no / no | no | x-line-signature b64 |
| Viber | session 24 h free | paid | keyboard | yes | yes / yes | no | hex HMAC |
| TikTok DM | 48 h, 10 msgs | impossible | no | no (image only) | no / yes | yes | Tiktok-Signature t,s |
| TikTok Shop + Tokopedia | not verified | — | no | image | ? | ? | Authorization HMAC |
| Shopee | not verified | — | no | image | ? | ? | Authorization HMAC (url\|body) |
| Lazada | order ≤30 d opens session | — | no | image, video | ? | ? | not verified |
| E-mail | none | — | no | yes | no | via Sent folder | n/a |
| SMS (ID) | outbound only | — | no | no | yes / no | no | X-Twilio-Signature |
| Fonnte / Wablas | none (ban risk) | — | poll / list | yes | webhook | device dependent | none |

2. Contacts need several identities: phone (nullable), WA BSUID, PSID, IGSID, Telegram id, LINE userId (all scoped to the page/bot/portfolio).
3. Store raw webhook payload, answer 200 at once, process in a queue, unique index on (channel_id, external_message_id); echo may arrive before the send API returns → short delay + metadata/opaque-id match.
4. Copy inbound media immediately (URL lifetimes: WA 5 min, IG/FB/TikTok signed CDN, Telegram ~1 h [OWN]).
5. Keep API version, base URLs, and per-tenant app credentials configurable; encrypt tokens (`encrypted` cast); jobs to refresh IG (60 d), TikTok (1 d), Shopee (4 h) tokens; alert on Meta "webhooks disabled".
6. Cost meters: WA service messages (1,000 free/number/month since 1 Oct 2026), LINE push quota, X per-event fees.

## 18. Not verified / could not read

- Graph API v27 announcement and changelog (server error); only its title/date and one Meta example using v27.0.
- WhatsApp: rate card for Indonesia; coexistence country list; template component limits page; Direct Send request JSON.
- Instagram webhook *setup* page (subscribed_apps call from knowledge); Messenger user-profile and `feed` payload details from knowledge.
- Official docs for TikTok Business Messaging, TikTok Shop, Shopee, Lazada (JS-only) — shapes come from open-source clients.
- Wablas webhook payloads; Zenziva current docs; Fonnte status webhook.
- LINE Indonesia pricing; TikTok DM in Indonesia officially; Tokopedia Open API switch-off date; Microsoft's own SMTP AUTH article body; RajaOngkir plan quotas.
- Telegram method tables (page truncated).
- No request in this file has been executed against a live API.
