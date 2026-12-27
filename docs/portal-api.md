# Digital Creatorss WhatsApp Portal API

Reference for the existing portal at `https://whatsapp.digitalcreatorss.com`, which owns Meta onboarding, WABA tokens and message sending. Source: [Postman collection "APIs-Doc-Updated-11-April-2026"](https://www.postman.com/interstellar-spaceship-639524/watick/documentation/g64upl6/apis-doc-updated-11-april-2026) (collection `32051566-b1f67c1a-a13a-4f85-bf45-5a8f589b2451`).

Implemented client code lives in `app/Modules/WhatsApp/Portal/`.

## Connection

| Item | Value |
| --- | --- |
| Base URL | `https://whatsapp.digitalcreatorss.com/api` (`PORTAL_BASE_URL`) |
| Path prefix | `/{vendorUid}/...` (central account: `PORTAL_VENDOR_UID`) |
| Auth | `Authorization: Bearer {token}` (`PORTAL_API_TOKEN`). A `?token=` query parameter also works but leaks into URLs and logs; do not use it. |
| Format | JSON request and response |

Each portal vendor account has its own UID and token. Vendors with a dedicated number store theirs on `vendor_channels` (`portal_vendor_reference`, encrypted `portal_api_token`).

## Verified behaviour (live, Dec 2026)

- Some failures return **HTTP 200** with `{"result":"failed","message":"Invalid Token","data":[]}`. Always check `result`, not only the status code.
- Validation errors return HTTP 422 with Laravel-style `errors`.
- A successful send returns `{"result":"success","message":"Message processed","data":{"log_uid","contact_uid","phone_number","wamid","status":"accepted"}}`. `accepted` only means queued; check the final status with `message-status`.
- Free-form text sent outside the 24-hour customer window is accepted by the API but ends as `failed`. Use an approved template instead.
- Template sends may return `"Message held for quality assessment, it may sent or dropped at this point."` with status `accepted`.
- Observed message statuses: `accepted`, `sent`, `failed` (WhatsApp also uses `delivered` and `read`).
- Phone numbers: country code, digits only, no `+` or leading `0` (e.g. `919876543210`).

## Common optional fields

- `from_phone_number_id`: sender number; the account default is used when omitted.
- `contact`: creates the contact if it does not exist: `first_name`, `last_name`, `email`, `country`, `language_code`, `groups` (comma separated), `custom_fields` (object).
- Dynamic placeholders replaced with the recipient contact's data (not allowed in `phone_number`, `template_name`, `template_language`): `{first_name}` `{last_name}` `{full_name}` `{phone_number}` `{email}` `{country}` `{language_code}` `{assigned_team_member}`, plus custom fields such as `{Age}`.

## Messaging

| Method | Path | Required | Notes |
| --- | --- | --- | --- |
| POST | `contact/send-message` | `phone_number`, `message_body` | Free text; 24-hour window only. Implemented: `sendText`. |
| POST | `contact/send-media-message` | `phone_number`, `media_type`, `media_url` | `media_type`: image, video, document, audio. Optional `caption` (image/video), `file_name` (document). Implemented: `sendMedia`. |
| POST | `contact/send-template-message` | `phone_number`, `template_name`, `template_language` | Optional `header_image` / `header_video` / `header_document`, `header_document_name`, `header_field_1`, `field_1..n` (body variables), `button_0..n`, `copy_code`, `location_latitude`, `location_longitude`, `location_name`, `location_address`. Implemented: `sendTemplate`. |
| POST | `contact/send-carousel-template-message` | `phone_number`, `template_name`, `template_language`, `carousel_templates` | 2 to 10 cards: `media_type` (IMAGE), `media_url`, optional `body_example_fields`, `button_type` (QUICK_REPLY, PHONE_NUMBER, URL). Optional body `field_1..n`. Not implemented. |
| POST | `contact/send-interactive-message` | `phone_number`, `interactive_type`, `body_text` | `interactive_type`: `button` (`buttons` {"1","2","3"}), `cta_url` (`cta_url` {display_text, url}), `list` (`list_data` {button_text, sections {section_n {title, id, rows {row_n {id, row_id, title, description}}}}}). Optional `header_type` (text, image, video, document), `header_text`, `media_link`, `footer_text`. Implemented: `sendInteractive`. |
| GET | `contact/message-status` | `wamid` (or `log_uid`) | Returns `{"data":{"status","created_at","updated_at"}}`. |

## Templates

| Method | Path | Notes |
| --- | --- | --- |
| GET | `contact/template-list` | Query `page`, `page_size`, `search_term`. Response `data.templateList` is Laravel-paginated (`current_page`, `last_page`, `data[]` with `template_name`, `language`, `status`, `category`). Implemented: `PortalTemplateDirectory`. |

## Contacts

| Method | Path | Body / query |
| --- | --- | --- |
| POST | `contact/create` | `phone_number` (required), `first_name`, `last_name`, `email`, `country`, `language_code`, `groups`, `custom_fields` |
| POST | `contact/update/{phoneNumber}` | Send only fields to change (blank values may erase): `first_name`, `last_name`, `email`, `country`, `language_code`, `whatsapp_opt_out` (bool), `enable_ai_bot` (bool), `groups`, `custom_fields`. Implemented for `enable_ai_bot`: `PortalContactBots`. |
| GET | `contact` | `phone_number_or_email`. Response `data.contact` includes `disable_ai_bot`, `disable_reply_bot`, `assigned_users__id`. |
| GET | `contacts` | `page`, `page_size`, `search_term` |
| POST | `contact/assign-team-member` | `phone_number`, `username_or_email` (team member), `enable_ai_bot` (1/0), `enable_reply_bot` (1/0) |

The portal has its own AI bot and reply bot. On the central number DC SmartBiz pauses the contact's AI bot while a shop session is open and resumes it afterwards (`SwitchPortalAiBot`); portal bot replies with triggers `starts_with DC1` (stop AI bot) and `is Exit` (start AI bot) cover the first and last message of a session.

Verified (Dec 2026): `contact/update` answers `{"result":"failed","message":"Nothing to update contact information."}` when the contact already has the requested value, and ignores `enable_reply_bot`. `contact/assign-team-member` rejects the account owner ("Team member does not exists"), so the reply bot cannot be switched per contact without a separate team member.

## Groups and labels

| Method | Path | Body / query |
| --- | --- | --- |
| GET | `contact/groups` | `page`, `page_size`, `search_term` |
| POST | `contact/assign-groups` | `contacts_uid[]`, `groups_uid[]` |
| POST | `contact/unassign-groups` | `contacts_uid[]`, `groups_uid[]` |
| GET | `contact/labels-tags` | `page`, `page_size`, `search_term` |
| POST | `contact/assign-labels` | `contacts_uid[]`, `labels_uid[]` |
| POST | `contact/unassign-labels` | `contacts_uid[]`, `labels_uid[]` |

## Campaigns

| Method | Path | Body / query |
| --- | --- | --- |
| POST | `campaign/schedule` | Template fields (as in send-template-message) plus `title`, `contact_group` (array of group names or `all_contacts`), `contact_labels`, `restrict_by_templated_contact_language`, `timezone`, `schedule_at` (`Y-m-d\TH:i`), `expire_at` |
| GET | `campaign` | `page`, `page_size`, `search_term` |
| GET | `campaign-status/{campaignUid}` | |

## Not covered by the API

There is no endpoint for receiving inbound messages. The portal forwards them to the "Webhook Endpoint" configured in its settings; point it at `POST {APP_URL}/api/webhooks/portal/{PORTAL_WEBHOOK_SECRET}`.

Forwarded payload: `contact` (phone_number, uid, first_name, last_name, ...), `message` (whatsapp_business_phone_number_id, whatsapp_message_id, replied_to_whatsapp_message_id, is_new_message, body, status, media{type, link, caption, mime_type, file_name}) and `whatsapp_webhook_payload` (the original Meta payload). `is_new_message: false` deliveries are status updates. Button and list reply IDs exist only in the Meta payload (`entry.0.changes.0.value.messages.0.interactive.*_reply.id` or `button.payload`). Deliveries are not signed, so the secret in the URL is the only authentication.
