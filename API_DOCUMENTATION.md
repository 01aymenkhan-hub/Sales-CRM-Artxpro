# Sales CRM — REST API v1 Integration & Instruction Guide

**Base URL:** `{APP_URL}/api/v1` (e.g., `http://localhost:8000/api/v1` or `https://your-domain.com/api/v1`)  
**Total Endpoints:** 142 API routes across 26 modules (`routes/api.php`) + 1 inbound ClickUp Webhook (`POST /webhooks/clickup` in `routes/web.php`)  
**Web Non-Disruption:** All existing Blade web routes (`routes/web.php`), session auth, CSRF tokens, and web controllers remain completely untouched.

---

## 1. Authentication & Required Headers

### Required Headers
All JSON endpoints enforce JSON responses via `ForceJsonResponse` middleware. Send these headers on every request:

```http
Accept: application/json
Content-Type: application/json
Authorization: Bearer {token}
```

For file upload endpoints (`multipart/form-data`), omit `Content-Type: application/json` so your HTTP client sets the multipart boundary automatically.

### Stateless Bearer Token Flow (`ApiToken`)
1. Call `POST /api/v1/auth/login` with `email`, `password`, optional `device_name`, and optional `expires_in_days` (`1..365`).
2. Receive `data.token` formatted as `"{id}|{48-char-secret}"` (only the SHA-256 hash is stored in the `api_tokens` database table).
3. Pass `Authorization: Bearer {token}` on every protected endpoint.
4. Deactivated accounts (`status !== 'active'`) are blocked at login (`403`) and immediately rejected on existing tokens (`401`, with tokens purged). When an Admin deactivates a user or resets their password via `PUT /api/v1/users/{user}`, all active API tokens for that user are revoked automatically.

### Browser / Direct Download Token Fallback (`?token=`)
For browser links or native file-download viewers where attaching an `Authorization` header is impractical, `?token={plainTextToken}` query parameter authentication is permitted **strictly** on these download/streaming endpoints:
- `GET /api/v1/documents/{document}/download`
- `GET /api/v1/users/{user}/avatar`
- `GET /api/v1/lead-import/batches/{batch}/errors`
- `GET /api/v1/lead-import/sample-excel`
- `GET /api/v1/reports/export`
- `GET /api/v1/audit-logs/export`

---

## 2. Standard Response Envelope & Status Codes

### Success Response
```json
{
  "success": true,
  "message": "OK",
  "data": {},
  "meta": {
    "pagination": {
      "current_page": 1,
      "per_page": 15,
      "total": 42,
      "last_page": 3,
      "from": 1,
      "to": 15,
      "has_more_pages": true
    }
  }
}
```
*(Note: `meta` is only present when pagination or extra metadata applies.)*

### Error Response
```json
{
  "success": false,
  "message": "Human-readable error description",
  "errors": {
    "field_name": ["Validation failure detail."]
  }
}
```

### HTTP Status Codes
| Code | Meaning |
|------|---------|
| `200` | OK |
| `201` | Resource created |
| `401` | Unauthenticated / expired or revoked Bearer token |
| `403` | Forbidden (role restriction or record-level ownership block) |
| `404` | Resource not found |
| `422` | Validation or CRM domain rule block (DNC, Already Client, Not Interested hold, booking conflict, pipeline guard) |
| `429` | Rate limit exceeded (`POST /api/v1/auth/login`: 60/min per IP + 5 invalid password lockouts/email; authenticated routes: 300/min per user) |

---

## 3. Roles & RBAC Matrix

| Role (`user.role`) | Scope & Key Capabilities |
|--------------------|--------------------------|
| `admin` (Admin / Sales Head) | Unrestricted team-wide access across every module, approvals (Deal Closures, Rescheduling, Disqualifications, DNC removal), user management, Closer schedules, gamification settings, Zoom/ClickUp admin, system settings, and audit logs. |
| `booker` (Meeting Booker) | Scoped to own leads (`assigned_booker_id`), Calling Board, Lead CSV/XLS/XLSX imports, First Meeting booking (`check-availability`, `POST /meetings`), Rescheduling requests/responses, and personal dashboard/targets/achievements. **Blocked** from Zoom join links (`zoom_join_url` is `null` and `/join` returns `403`), Sales Pipeline, Deal Closures, Already Client contract amounts, Follow-up meeting creation, and Google Calendar sync. |
| `closer` (Sales Closer) | Scoped to assigned leads/meetings/deals (`assigned_closer_id` / `closer_id`). Accesses Sales Pipeline, Meeting Outcomes, Qualification & Disqualification requests, Follow-up Meetings, Deal Closures, Zoom join links (when assigned), Google Calendar OAuth, and personal performance/reports. **Blocked** from Calling Board, Lead Import, manual Lead creation, DNC removal, and Admin queues. |

---

## 4. Module-by-Module Endpoint Reference

### Module 1 — Health, Auth, Profile, Tokens & Meta
| Method | Endpoint | Access | Description |
|--------|----------|--------|-------------|
| `GET` | `/api/v1/health` | Public | API health & version check. |
| `POST` | `/api/v1/auth/login` | Public | Body: `email` (req), `password` (req), `device_name` (opt), `expires_in_days` (opt, `1..365`). Returns `token`, `user`, `permissions`. |
| `POST` | `/api/v1/auth/logout` | Auth | Revokes current Bearer token. |
| `POST` | `/api/v1/auth/logout-all` | Auth | Revokes all Bearer tokens for current user. |
| `GET` | `/api/v1/auth/me` | Auth | Returns `user`, `permissions`, `unread_notifications_count`, `gamification_score`. |
| `GET` | `/api/v1/auth/tokens` | Auth | Lists active API tokens/devices for current user. |
| `DELETE` | `/api/v1/auth/tokens/{token}` | Auth (Owner) | Revokes a specific API token ID. |
| `GET` | `/api/v1/profile` | Auth | Returns profile, `gamification_summary`, `featured_timezones`, `timezones`. |
| `POST\|PUT` | `/api/v1/profile` | Auth | Multipart or JSON: `name` (req), `country` (req), `timezone` (req, valid IANA), `theme_preference` (`light\|dark\|gamification`), `phone` (opt), `avatar` (opt image `jpg,jpeg,png,webp` max 3MB), `password` + `password_confirmation` (opt, revokes other tokens). |
| `PATCH` | `/api/v1/theme` | Auth | Body: `theme` (opt: `light\|dark\|gamification`; toggles dark/light if omitted). |
| `GET` | `/api/v1/users/{user}/avatar` | Auth | Streams user avatar image (supports `?token=`). |
| `GET` | `/api/v1/meta` | Auth | Shared enums/dropdowns: roles, lead sources, calling board colors, target metrics, notification categories/severities, gamification catalogs, timezones. |

---

### Module 2 — Dashboard
| Method | Endpoint | Access | Query Params | Description |
|--------|----------|--------|--------------|-------------|
| `GET` | `/api/v1/dashboard` | Auth | `range` (Admin: `today\|7d\|30d\|90d\|month\|all`), `role` (Admin: `all\|booker\|closer`), `user_id` (Admin drill-down) | Role-aware dashboard KPIs, charts, active targets, recent meetings/leads, pending tasks, and gamification summary. |

---

### Module 3 — Performance Analytics
| Method | Endpoint | Access | Query Params | Description |
|--------|----------|--------|--------------|-------------|
| `GET` | `/api/v1/performance` | Auth | `period` (`current_week\|previous_week\|current_month\|previous_month\|custom`), `start_date`, `end_date`, `user_id` (Admin) | Period-over-period comparison, growth %, trend data, active/missed targets, recent activities, leaderboard standing, and achievements. |

---

### Module 4 — Leaderboard
| Method | Endpoint | Access | Params | Description |
|--------|----------|--------|--------|-------------|
| `GET` | `/api/v1/leaderboard` | Auth | Query: `board` (`overall\|booker\|closer`), `period` (`weekly\|monthly\|custom`), `start_date`, `end_date` | Normalized team ranking, Top-3 podium, `my_entry`, and historical snapshots. |
| `POST` | `/api/v1/leaderboard/snapshot` | Admin | Body: `period_type` (`weekly\|monthly`, default `monthly`) | Captures official historical leaderboard snapshot and evaluates achievements. |

---

### Module 5 — Targets & Goals
| Method | Endpoint | Access | Params | Description |
|--------|----------|--------|--------|-------------|
| `GET` | `/api/v1/targets` | Auth | Query (Admin): `scope`, `period`, `status` | Active & archived targets with live progress evaluation, target metrics, and eligible users. |
| `POST` | `/api/v1/targets` | Admin | Body: `title`, `scope_type` (`individual\|role\|team`), `user_id` (if individual), `role_name` (`booker\|closer` if role), `metric`, `period_type` (`daily\|weekly\|monthly\|custom`), `period_start`, `period_end`, `target_value`, `notes` (opt) | Creates a new target. |
| `PUT` | `/api/v1/targets/{target}` | Admin | Body: `title`, `target_value`, `period_end`, `status` (`active\|completed\|archived`), `notes` (opt) | Updates target and preserves immutable snapshot in `target_histories`. |
| `POST` | `/api/v1/targets/{target}/archive` | Admin | None | Finalizes & archives target period with achievement snapshot. |

---

### Module 6 — Achievements
| Method | Endpoint | Access | Params | Description |
|--------|----------|--------|--------|-------------|
| `GET` | `/api/v1/achievements` | Auth | None | Evaluates user progress, pops unseen celebrations, shows unlocked/locked badges & recent team unlocks (Admin also receives `all_rules`). |
| `PUT` | `/api/v1/achievements/rules/{achievement}` | Admin | Body: `title`, `description`, `threshold_value`, `points`, `icon` (opt), `color` (opt), `profile_title` (opt), `reward_label` (opt), `is_active` (opt bool) | Updates achievement threshold/points/rewards with revision log. |

---

### Module 7 — Gamification Hub & Rule Configuration
| Method | Endpoint | Access | Params | Description |
|--------|----------|--------|--------|-------------|
| `GET` | `/api/v1/gamification/history` | Auth | Query: `user_id` (Admin), `month` (`YYYY-MM`), `event_key`, `per_page` | Levels, streaks, missions, point events history, unlocks, celebrations, and activity calendar. |
| `GET` | `/api/v1/gamification/missions/{mission}` | Auth | Query: `user_id` (Admin) | Detailed mission progress and contributing CRM events. |
| `GET` | `/api/v1/gamification/calendar` | Auth | Query: `month` (`YYYY-MM`), `user_id` (Admin) | Monthly activity heatmap data (alias: `/api/v1/gamification/calendar-data`). |
| `GET` | `/api/v1/gamification/settings` | Admin | Query: `role` (`booker\|closer`) | Lists configured levels, point rules, missions, achievements, revisions, and available catalogs. |
| `POST` | `/api/v1/gamification/seed-defaults` | Admin | None | Seeds default gamification levels, point rules, and missions. |
| `POST` | `/api/v1/gamification/levels` | Admin | Body: `role_name` (`booker\|closer`), `name`, `display_order`, `metric_key` (see `GamificationLevel::METRICS`), `threshold_value`, optional retention/badge/reward fields | Creates a gamification progression level. |
| `PUT` | `/api/v1/gamification/levels/{level}` | Admin | Same as create + `is_active` | Updates level (preserves previously earned staff unlocks). |
| `DELETE` | `/api/v1/gamification/levels/{level}` | Admin | None | Deletes level rule (historical earned badges preserved). |
| `POST` | `/api/v1/gamification/point-rules` | Admin | Body: `role_name` (`booker\|closer\|all`), `event_key`, `label`, `points`, `description` (opt), `counts_for_streak` (opt bool) | Creates or updates a point rule by role + event key. |
| `PUT` | `/api/v1/gamification/point-rules/{rule}` | Admin | Body: `label`, `points`, `counts_for_streak` (opt bool), `is_active` (opt bool) | Updates an existing point rule. |
| `POST` | `/api/v1/gamification/missions` | Admin | Body: `role_name` (`booker\|closer`), `period_type` (`daily\|weekly\|monthly`), `title`, `event_key`, `target_value`, `reward_points`, optional reward/badge fields | Creates a daily, weekly, or monthly mission. |
| `PUT` | `/api/v1/gamification/missions/{mission}` | Admin | Same as create (minus `role_name`) + `is_active` | Updates a mission. |
| `DELETE` | `/api/v1/gamification/missions/{mission}` | Admin | None | Deletes a mission rule. |
| `POST` | `/api/v1/gamification/achievements` | Admin | Body: `title`, `description`, `category` (`booker\|closer\|all`), `metric_key`, `threshold_value`, `points`, optional `icon\|color\|profile_title\|reward_label` | Creates a new achievement milestone rule. |

---

### Module 8 — Team Hub & Announcements
| Method | Endpoint | Access | Params | Description |
|--------|----------|--------|--------|-------------|
| `GET` | `/api/v1/team-hub` | Auth | None | Top overall/booker/closer performers, monthly snapshot winners, recent achievements, new team members, pinned/active announcements, and upcoming target reminders. |
| `POST` | `/api/v1/team-hub/announcements` | Admin | Body: `type` (`announcement\|recognition\|update\|target_reminder\|monthly_winner`), `title`, `body`, `recognized_user_id` (opt), `is_pinned` (opt bool), `expires_at` (opt date > today) | Publishes announcement & notifies team. |
| `DELETE` | `/api/v1/team-hub/announcements/{announcement}` | Admin | None | Removes a Team Hub post. |

---

### Module 9 — CRM Calendar
| Method | Endpoint | Access | Query Params | Description |
|--------|----------|--------|--------------|-------------|
| `GET` | `/api/v1/calendar` | Auth | `month` (`YYYY-MM`), `closer_id` (Admin), `status` | Role-scoped monthly calendar grid, meetings grouped by user timezone day, upcoming list, and (for Bookers) recent schedule notifications. |

---

### Module 10 — Notifications & Web Push
| Method | Endpoint | Access | Params | Description |
|--------|----------|--------|--------|-------------|
| `GET` | `/api/v1/notifications` | Auth | Query: `filter=unread`, `category`, `per_page` | Paginated notifications center + `unread_count` and category catalogs. |
| `GET` | `/api/v1/notifications/feed` | Auth | Query: `after_id` (cursor int) | Real-time polling feed returning new notifications with `should_toast` & `should_play_sound` computed from quiet hours & user preferences. |
| `GET` | `/api/v1/notifications/unread-count` | Auth | None | Fast unread counter (`{ count }`). |
| `POST` | `/api/v1/notifications/{notification}/read` | Auth (Owner) | None | Marks a single notification read. |
| `POST` | `/api/v1/notifications/read-all` | Auth | None | Marks all notifications read. |
| `GET` | `/api/v1/notifications/settings` | Auth | None | Returns user notification preferences, VAPID public key/status, and connected push devices. |
| `POST` | `/api/v1/notifications/preferences` | Auth | Body: `in_app_enabled` (bool), `sound_enabled` (bool), `sound_volume` (`0..100`), `browser_push_enabled` (bool), `categories` (map), `quiet_hours_enabled` (bool), `quiet_hours_start` (`HH:mm`), `quiet_hours_end` (`HH:mm`) | Saves notification preferences. |
| `POST` | `/api/v1/notifications/push/subscribe` | Auth | Body: `endpoint` (HTTPS URL), `public_key`, `auth_token`, `content_encoding` (`aes128gcm\|aesgcm`), `device_label` (opt) | Registers Web Push subscription (requires VAPID keys configured on server). |
| `POST` | `/api/v1/notifications/push/unsubscribe` | Auth | Body: `endpoint` (opt), `subscription_id` (opt) | Removes Web Push subscription for current device. |
| `DELETE` | `/api/v1/notifications/push/{subscription}` | Auth (Owner) | None | Removes a specific device push subscription. |
| `POST` | `/api/v1/notifications/test` | Auth | Body: `severity` (`info\|success\|warning\|urgent`) | Dispatches a live test notification for the current user. |

---

### Module 11 — Calling Board
**Role Access:** `admin` and `booker` (column create/rename/reorder endpoints require `admin`).

| Method | Endpoint | Access | Params | Description |
|--------|----------|--------|--------|-------------|
| `GET` | `/api/v1/calling-board` | Admin, Booker | Query: `search`, `category`, `source_of_lead`, `date` (`YYYY-MM-DD`), `sort_by` (`area\|city\|country\|source_of_lead\|industry`), `booker_id` (Admin) | Columns ordered with grouped leads, available categories, and default meeting duration. |
| `GET` | `/api/v1/calling-board/columns` | Admin, Booker | None | Returns ordered columns and allowed color options. |
| `GET` | `/api/v1/calling-board/leads/{lead}` | Admin, Booker (Owner) | None | Full slide-over lead panel payload (meetings, documents, activities, follow-ups, booking restrictions; omits Zoom join URLs for Bookers). |
| `POST` | `/api/v1/calling-board/leads/{lead}/move` | Admin, Booker (Owner) | Body: `column_id` (req) | Moves lead column; enforces Book Meeting lock, 2-month Not Interested hold, logs activity, and records Gamification event. |
| `POST` | `/api/v1/calling-board/leads/{lead}/interested` | Admin, Booker (Owner) | Multipart/JSON: `customer_response` (req), `client_name`, `additional_phones[]` (cross-checked globally against primary+secondary numbers, DNC, Already Clients & Not Interested), `remove_phone_ids[]`, `callback_at`, `document_link`, `document` (file max 20MB), `notes` | Saves Interested call response, secondary phone numbers, callback Follow-Up task, and optional document. |
| `POST` | `/api/v1/calling-board/leads/{lead}/call` | Admin, Booker (Owner) | Body: `notes` (req), `outcome` (opt) | Logs an actual phone call activity & records `logged_call` gamification event. |
| `POST` | `/api/v1/calling-board/leads/{lead}/copy-phone` | Admin, Booker (Owner) | Body: `phone` (opt) | Records distinct `phone_copied` interaction. |
| `POST` | `/api/v1/calling-board/columns` | Admin | Body: `name` (req), `color` (opt) | Creates a custom Calling Board column. |
| `PUT` | `/api/v1/calling-board/columns/{column}` | Admin | Body: `name` (req), `color` (opt) | Renames column (preserves `system_key`). |
| `POST` | `/api/v1/calling-board/columns/reorder` | Admin | Body: `order` (req array of column IDs) | Updates column sort order. |

---

### Module 12 — Leads & Follow-Ups
| Method | Endpoint | Access | Params | Description |
|--------|----------|--------|--------|-------------|
| `GET` | `/api/v1/leads` | Auth | Query: `search`, `status`, `category`, `date`, `sort_by` (`area\|city\|country\|industry`), `booker_id` (Admin), `closer_id` (Admin), `per_page` | Paginated role-scoped leads with categories, pipeline stages & staff lists. |
| `POST` | `/api/v1/leads` | Admin, Booker | Body: `business_name` (req), `phone` (req), `client_name`, `email`, `website`, `country`, `city`, `location`, `industry`, `lead_source`, `notes`, `assigned_booker_id` (Admin) | Creates lead after enforcing DNC, Already Client, Not Interested, and duplicate ownership checks. |
| `GET` | `/api/v1/leads/{lead}` | Auth (Access check) | None | Detailed lead profile (meetings, activities, follow-ups, role-scoped documents, role-scoped deals, ownership history). |
| `PUT` | `/api/v1/leads/{lead}` | Auth (Access check) | Same fields as create + `assigned_closer_id` (Admin) | Updates lead with contact re-verification; locked for non-Admin when `dnc` or `deal_won`. |
| `POST` | `/api/v1/leads/{lead}/activity` | Auth (Access check) | Body: `activity_type` (`call\|email\|note\|status_change\|whatsapp\|other`), `notes` (req), `outcome` (opt) | Logs activity and awards call / client-response gamification events. |
| `POST` | `/api/v1/leads/{lead}/status` | Auth (Access check) | Body: `status` (role allow-listed), `notes` (opt) | Updates lead status cleanly (Bookers limited to `new\|contacted\|interested\|follow_up_required\|not_interested`; cannot directly set `deal_won` or `dnc`). |
| `POST` | `/api/v1/follow-ups/{followUp}/complete` | Auth (Assignee/Admin) | None | Marks follow-up task completed and triggers `followup_completed` gamification event. |

---

### Module 13 — Lead Spreadsheet Import (CSV / XLS / XLSX)
**Role Access:** `admin` and `booker`.

| Method | Endpoint | Access | Params | Description |
|--------|----------|--------|--------|-------------|
| `GET` | `/api/v1/lead-import/batches` | Admin, Booker | Query: `per_page` | Paginated import batch history (Booker sees own; Admin sees all) + enum options. |
| `POST` | `/api/v1/lead-import/direct` | Admin, Booker | Multipart: `import_file` (or `csv_file`, max 15MB `.csv/.xls/.xlsx`), `source_of_lead` (`Facebook\|Instagram\|Google\|LinkedIn`), `source_of_person` (`Myself\|Sales Head\|Owner`) | 1-click import auto-detecting Business Name + Phone Number columns, filtering in-file duplicates, primary+secondary duplicates, DNC, Already Clients, and Not Interested records. |
| `POST` | `/api/v1/lead-import/preview` | Admin, Booker | Multipart: `import_file` (req), `source_of_lead` (opt), `source_of_person` (opt) | Stateless step 1: returns `import_token` (valid 30 mins), sheets list, headers, suggested mapping & sample stats. |
| `POST` | `/api/v1/lead-import/sheet` | Admin, Booker | Body: `import_token` (req), `sheet_name` (req) | Stateless step 2: switches worksheet for multi-sheet XLS/XLSX files. |
| `POST` | `/api/v1/lead-import/process` | Admin, Booker | Body: `import_token` (req), `source_of_lead` (req), `source_of_person` (req), `col_business_name` (req), `col_phone` (req), optional `col_city\|col_location\|col_industry\|col_country\|col_email\|col_website\|col_client_name\|col_notes` | Stateless step 3: processes the mapped import batch. |
| `GET` | `/api/v1/lead-import/batches/{batch}` | Admin, Booker (Owner) | Query: `per_page` | Paginated row-by-row import status & failure reasons. |
| `GET` | `/api/v1/lead-import/batches/{batch}/errors` | Admin, Booker (Owner) | Supports `?token=` | Streams formula-safe CSV report of skipped/blocked/error rows. |
| `GET` | `/api/v1/lead-import/sample-excel` | Admin, Booker | Supports `?token=` | Downloads demo XLSX template (`sales_crm_demo_leads.xlsx`). |

---

### Module 14 — Documents Vault
| Method | Endpoint | Access | Params | Description |
|--------|----------|--------|--------|-------------|
| `POST` | `/api/v1/leads/{lead}/documents` | Auth (Access check) | Multipart: `document` (req max 20MB: `pdf,doc,docx,xls,xlsx,ppt,pptx,jpg,jpeg,png,zip`), `category` (`proposal\|contract\|pricing\|demo_notes\|general`), `deal_closure_request_id` (Closer/Admin opt) | Securely uploads a file to storage vault (Bookers blocked from attaching to deals). |
| `GET` | `/api/v1/documents/{document}/download` | Auth (Record check) | Supports `?token=` | Fail-closed download: deal contracts restricted to Admin & assigned Closer; lead docs require `canAccessLead`. |
| `DELETE` | `/api/v1/documents/{document}` | Auth (Uploader/Admin) | None | Deletes uploaded document (blocks deleting contracts on Admin-approved deals unless Admin). |

---

### Module 15 — Global DNC Registry
| Method | Endpoint | Access | Params | Description |
|--------|----------|--------|--------|-------------|
| `GET` | `/api/v1/dnc` | Auth | Query: `search`, `per_page` | Lists active Global Do Not Call records. |
| `POST` | `/api/v1/dnc` | Auth | Body: `phone` (req), `reason` (req min 5 chars), `business_name`, `email`, `website`, `lead_id` (if supplied, non-Admin must own lead & cannot DNC `deal_won`) | Adds contact/lead to Global DNC Registry. |
| `POST` | `/api/v1/dnc/{record}/remove` | Admin | Body: `removal_reason` (req min 5 chars) | Removes record from Global DNC Registry with audit log. |

---

### Module 16 — Already Clients Directory
| Method | Endpoint | Access | Params | Description |
|--------|----------|--------|--------|-------------|
| `GET` | `/api/v1/already-clients` | Auth | Query: `search`, `per_page` | Lists approved clients (deal revenue masked `null` for Bookers; Closers see own deal amounts; Admin sees all). |
| `GET` | `/api/v1/already-clients/{alreadyClient}` | Admin, Closer (Assigned) | None | Full official client contract & deal history (Bookers blocked `403`). |

---

### Module 17 — Meetings, Closer Availability & Outcomes
| Method | Endpoint | Access | Params | Description |
|--------|----------|--------|--------|-------------|
| `GET` | `/api/v1/meetings` | Auth | Query: `status`, `qualification_status`, `search`, `per_page` | Role-scoped meetings list + `qualification_summary` (`zoom_join_url` masked `null` unless `canJoinMeeting`). |
| `POST` | `/api/v1/meetings/check-availability` | Admin, Booker | Body: `meeting_date` (`YYYY-MM-DD`), `meeting_time` (`HH:mm`), `client_timezone`, `duration_minutes` (opt `15..240`) | Checks working hours, breaks, overrides, conflicts & Google busy times for all Closers plus Sales Head fallback. |
| `POST` | `/api/v1/meetings` | Admin, Booker | Body: `lead_id` (req), `closer_id` (nullable; required if any Closer available; triggers Sales Head fallback only when 0 Closers available), `meeting_date`, `meeting_time`, `client_timezone`, `agenda` (opt), `notes` (opt) | Books First Consultation, locks lead in Book Meeting column, triggers Zoom/Google Calendar/ClickUp/Notifications. Booker bookings start as `pending_review`. |
| `GET` | `/api/v1/meetings/{meeting}` | Auth (Owner/Admin) | None | Full meeting details (`zoom_join_url` hidden from Bookers and unassigned Closers). |
| `GET` | `/api/v1/meetings/{meeting}/join` | Assigned Closer, Sales Head/Admin | None | Returns Zoom join URL strictly for authorized host/joiner (`403` for Bookers). |
| `POST` | `/api/v1/meetings/{meeting}/cancel` | Admin, Booking Booker, Assigned Closer | Body: `cancellation_reason` (req min 3 chars) | Cancels confirmed meeting & reminders while preserving Book Meeting lock. |
| `POST` | `/api/v1/meetings/{meeting}/outcome` | Admin, Assigned Closer | Body: `attendance_status` (`meeting_held\|client_no_show\|closer_did_not_join\|sales_head_did_not_join\|rescheduled\|cancelled`), `closer_attended\|sales_head_attended\|client_attended` (bools), `attendance_notes`, `outcome` (`interested\|not_interested\|follow_up_required\|demo_requested\|proposal_requested\|negotiation\|deal_won\|deal_lost\|client_no_show\|client_requested_reschedule`), `outcome_notes` (req), `client_feedback`, `next_action`, `next_follow_up_at` | Saves attendance + sales outcome, creates FollowUp task if applicable, triggers ClickUp/Gamification. |
| `POST` | `/api/v1/leads/{lead}/follow-up-meeting` | Admin, Assigned Closer | Body: `meeting_date`, `meeting_time`, `client_timezone`, `meeting_type` (`demo\|proposal\|negotiation\|follow_up`), `agenda` (req), `notes` (opt) | Books subsequent demo/proposal/negotiation/follow-up meeting preserving Booker attribution. |

---

### Module 18 — Meeting Qualification & Disqualification
| Method | Endpoint | Access | Params | Description |
|--------|----------|--------|--------|-------------|
| `GET` | `/api/v1/meeting-qualifications` | Auth | Query: `qualification_status` (`all\|pending_review\|qualified\|disqualification_pending_admin\|disqualified`), `per_page` | Role-aware qualification review tracker / Admin approval queue. |
| `POST` | `/api/v1/meetings/{meeting}/qualify` | Admin, Assigned Closer | Body: `qualification_notes` (opt) | Marks confirmed meeting as `qualified`, crediting the Booker's targets & achievements. |
| `POST` | `/api/v1/meetings/{meeting}/disqualify-request` | Admin, Assigned Closer | Body: `disqualification_reason` (req min 10 chars) | Flags booking as `disqualification_pending_admin` and sends urgent Admin alert. |
| `POST` | `/api/v1/meetings/{meeting}/disqualify-review` | Admin | Body: `decision` (`approve\|reject`), `admin_notes` (opt) | Admin approves disqualification (cancels meeting, excludes from Booker targets) OR rejects (confirms `qualified`). |

---

### Module 19 — Rescheduling Requests
| Method | Endpoint | Access | Params | Description |
|--------|----------|--------|--------|-------------|
| `GET` | `/api/v1/rescheduling` | Auth | Query: `per_page` | Lists role-scoped rescheduling requests. |
| `POST` | `/api/v1/meetings/{meeting}/reschedule` | Admin, Booking Booker | Body: `new_date` (`YYYY-MM-DD`), `new_time` (`HH:mm`), `client_timezone`, `reason` (req min 5 chars) | Submits rescheduling request (`pending_admin`) without altering active slot until approved. |
| `GET` | `/api/v1/rescheduling/{reschedulingRequest}` | Auth (Scoped) | None | Single rescheduling request detail. |
| `POST` | `/api/v1/rescheduling/{reschedulingRequest}/review` | Admin | Body: `action` (`approve\|decline\|suggest_alternative`), `admin_notes` (req for decline/alternative), `alt_date`, `alt_time`, `alt_timezone` (req for `suggest_alternative`) | Approves slot (with conflict check & Zoom/Google re-sync), declines, or proposes an alternative time to Booker. |
| `POST` | `/api/v1/rescheduling/{reschedulingRequest}/respond` | Admin, Requesting Booker | Body: `decision` (`accept\|decline`) | Booker accepts or declines Admin's suggested alternative slot. |

---

### Module 20 — Sales Pipeline
**Role Access:** `admin` and `closer` (`booker` receives `403`).

| Method | Endpoint | Access | Params | Description |
|--------|----------|--------|--------|-------------|
| `GET` | `/api/v1/pipeline` | Admin, Closer | Query: `view` (`kanban\|table`), `stage` (in table mode), `closer_id` (Admin), `booker_id` (Admin), `per_page` | Returns stages and grouped Kanban columns or paginated table leads. |
| `POST` | `/api/v1/pipeline/{lead}/stage` | Admin, Assigned Closer | Body: `status` (req) | Moves lead pipeline stage (blocks direct jump to `deal_won` without approved Deal Closure). |

---

### Module 21 — Deal Closures
**Role Access:** `admin` and `closer` (only `admin` can review).

| Method | Endpoint | Access | Params | Description |
|--------|----------|--------|--------|-------------|
| `GET` | `/api/v1/deals` | Admin, Closer | Query: `status`, `per_page` | Lists deals (Closer sees own; Admin sees all). |
| `POST` | `/api/v1/deals` | Admin, Closer | Multipart/JSON: `lead_id` (req), `deal_title`, `services_sold`, `deal_amount` (min 1), `currency` (3 chars), `payment_terms`, `expected_start_date`, `project_timeline`, `additional_notes`, `description`, `items[][name\|qty\|price]`, `documents[]` | Submits Deal Closure Package (`pending_admin`, version 1) & locks lead in `closure_pending`. |
| `GET` | `/api/v1/deals/{deal}` | Admin, Assigned Closer | None | Full deal package, version history, contract documents & AlreadyClient link. |
| `POST` | `/api/v1/deals/{deal}/review` | Admin | Body: `action` (`approve\|return`), `admin_notes` (req min 5 chars) | Approves deal (registers client in Already Clients, sets `deal_won`, awards Gamification & ClickUp task) or returns to Closer with questions. |
| `POST` | `/api/v1/deals/{deal}/resubmit` | Admin, Assigned Closer | Body: `closer_response` (min 5), `deal_amount`, `services_sold`, `payment_terms`, `additional_notes` | Edits and creates next version when `status === 'admin_returned'`. |

---

### Module 22 — Reports & Periodic Performance Snapshots
| Method | Endpoint | Access | Params | Description |
|--------|----------|--------|--------|-------------|
| `GET` | `/api/v1/reports` | Auth | Query: `start_date`, `end_date` | Role-scoped analytics, Booker/Closer tables, overall metrics & chart datasets. |
| `GET` | `/api/v1/reports/export` | Auth (Scoped) | Query: `type` (`bookers\|closers\|leads\|meetings\|deals\|dnc\|already_clients\|targets\|leaderboard`), `start_date`, `end_date`; supports `?token=` | Streams formula-safe CSV export (`dnc\|already_clients\|targets` Admin only; Bookers blocked from `closers\|deals`; Closers blocked from `bookers`). |
| `GET` | `/api/v1/reports/periodic` | Auth | Query: `period_type` (`daily\|weekly\|monthly`), `user_id` (Admin), `role` (Admin `booker\|closer`), `per_page` | Lists generated daily/weekly/monthly snapshots (staff see strictly own). |
| `GET` | `/api/v1/reports/periodic/{report}` | Auth (Owner/Admin) | None | Single periodic performance report detail. |
| `POST` | `/api/v1/reports/periodic/generate` | Admin | Body: `period` (`all\|daily\|weekly\|monthly`) | On-demand idempotent periodic report generation + delivery notifications. |

---

### Module 23 — Integrations (Google Calendar, Zoom, ClickUp)
| Method | Endpoint | Access | Params | Description |
|--------|----------|--------|--------|-------------|
| `GET` | `/api/v1/integrations` | Auth | None | Google Calendar status (`booker` excluded), plus Zoom & ClickUp configs/hierarchy/sync logs for Admin. |
| `POST` | `/api/v1/integrations/google/connect` | Admin, Closer | Body: `redirect_uri` (opt) | Returns `{ auth_url, state, redirect_uri }` for Google Calendar OAuth. |
| `POST` | `/api/v1/integrations/google/callback` | Admin, Closer | Body: `code`, `state` | Exchanges Google authorization code & saves calendar connection. |
| `POST` | `/api/v1/integrations/google/disconnect` | Admin, Closer | None | Disconnects Google Calendar. |
| `POST` | `/api/v1/integrations/zoom/connect` | Admin | None | Connects & validates Zoom Server-to-Server OAuth. |
| `POST` | `/api/v1/integrations/zoom/test` | Admin | None | Tests active Zoom connection. |
| `POST` | `/api/v1/integrations/zoom/disconnect` | Admin | None | Disconnects Zoom integration. |
| `POST` | `/api/v1/integrations/zoom/settings` | Admin | Body: `zoom_account_id`, `zoom_client_id`, `zoom_client_secret` (non-empty overrides), `zoom_waiting_room`, `zoom_mute_upon_entry`, `zoom_join_before_host` | Updates Zoom credentials & meeting defaults. |
| `POST` | `/api/v1/integrations/clickup/connect` | Admin | Body: `redirect_uri` (opt) | Returns ClickUp OAuth `{ auth_url, state, redirect_uri }`. |
| `POST` | `/api/v1/integrations/clickup/callback` | Admin | Body: `code`, `state` | Exchanges ClickUp OAuth code & stores connection. |
| `POST` | `/api/v1/integrations/clickup/disconnect` | Admin | None | Revokes ClickUp webhook & disconnects. |
| `POST` | `/api/v1/integrations/clickup/test` | Admin | None | Verifies ClickUp workspace connectivity. |
| `GET` | `/api/v1/integrations/clickup/hierarchy` | Admin | Query: `type` (`workspaces\|spaces\|folders\|lists\|list_details`), `parent_id` | Dynamic ClickUp hierarchy browser. |
| `POST` | `/api/v1/integrations/clickup/configuration` | Admin | Body: `workspace_id`, `space_id`, `list_id`, `folder_id` (opt), `include_contact_name`, `events`, `status_map_cu`, `status_map_crm`, `register_webhook` | Saves ClickUp workspace routing, event triggers & status mapping. |
| `POST` | `/api/v1/integrations/clickup/register-webhook` | Admin | None | Registers ClickUp webhook against public HTTPS URL. |
| `POST` | `/api/v1/integrations/clickup/user-mappings` | Admin | Body: `mappings[{user_id}][clickup_user_id\|clickup_username\|clickup_email]` | Maps CRM staff to ClickUp workspace members. |
| `POST` | `/api/v1/integrations/clickup/sync/{sync}/retry` | Admin | None | Dispatches retry job for a failed ClickUp sync record. |

> **Note:** ClickUp inbound webhooks (`X-Signature` HMAC-SHA256 verified) use `POST /webhooks/clickup` (in `routes/web.php`).

---

### Module 24 — User Management & Closer Schedules (Admin)
**Role Access:** `admin` only.

| Method | Endpoint | Access | Params | Description |
|--------|----------|--------|--------|-------------|
| `GET` | `/api/v1/users` | Admin | Query: `role`, `status`, `search`, `per_page` | Paginated users list + roles list. |
| `POST` | `/api/v1/users` | Admin | Body: `name`, `email`, `role_id`, `country`, `timezone`, `password`, `password_confirmation`, `phone` (opt) | Creates user; initializes Mon–Fri `09:00–17:00` schedule (lunch `13:00–14:00`) for Closers. |
| `GET` | `/api/v1/users/{user}` | Admin | None | Returns user profile + Closer working schedules & schedule overrides. |
| `PUT` | `/api/v1/users/{user}` | Admin | Body: `name`, `email`, `country`, `timezone`, `status` (`active\|inactive`), `phone` (opt), `password` + `password_confirmation` (opt) | Updates user; prevents self-deactivation; immediately revokes sessions & all API tokens if deactivated or password reset. |
| `POST` | `/api/v1/users/{user}/schedules` | Admin | Body: `schedules[]: { day_of_week (0..6), is_working_day, start_time (HH:mm), end_time, break_start_time, break_end_time }` | Updates Closer weekly working schedule. |
| `POST` | `/api/v1/users/{user}/overrides` | Admin | Body: `date` (`YYYY-MM-DD`), `is_available` (bool), `start_time`, `end_time`, `reason` | Creates/updates date-specific Closer holiday or custom shift override. |
| `DELETE` | `/api/v1/users/{user}/overrides/{override}` | Admin | None | Removes a Closer date override. |

---

### Module 25 — System Settings (Admin)
**Role Access:** `admin` only.

| Method | Endpoint | Access | Params | Description |
|--------|----------|--------|--------|-------------|
| `GET` | `/api/v1/settings` | Admin | None | Centralized company, meeting, ownership, notification, gamification, and spreadsheet import settings. |
| `PUT` | `/api/v1/settings` | Admin | Body: `company_name`, `company_email`, `company_timezone`, `default_currency`, `default_meeting_duration` (`15..240`), `default_work_start`, `default_work_end`, `lead_ownership_days` (`7..365`), `not_interested_days` (`7..365`), `import_max_file_mb` (`1..50`), booleans (`reminder_24h_enabled`, `reminder_30m_enabled`, `achievements_enabled`, `import_formula_protection`) | Saves centralized system settings with audit logging. |

---

### Module 26 — Audit Logs (Admin)
**Role Access:** `admin` only.

| Method | Endpoint | Access | Params | Description |
|--------|----------|--------|--------|-------------|
| `GET` | `/api/v1/audit-logs` | Admin | Query: `role` (`all\|my_activity\|admin\|booker\|closer\|system`), `user_id`, `action`, `from_date` (`YYYY-MM-DD`), `to_date`, `search`, `per_page` | Paginated audit trail with role breakdown counts & filterable actions. |
| `GET` | `/api/v1/audit-logs/export` | Admin | Same filters; supports `?token=` | Streams formula-safe CSV activity log export (up to 5,000 rows). |

---

## 5. Setup & Quick-Start Snippet for `Sales CRM App`

### Backend Database Setup
Ensure the `api_tokens` table migration is applied on your database:
```bash
php artisan migrate
```

### Example TypeScript / Fetch Client (`Sales CRM App`)
```ts
const API_BASE = "http://localhost:8000/api/v1";

export async function login(email: string, password: string) {
  const res = await fetch(`${API_BASE}/auth/login`, {
    method: "POST",
    headers: {
      "Accept": "application/json",
      "Content-Type": "application/json",
    },
    body: JSON.stringify({ email, password, device_name: "Sales CRM App" }),
  });
  return res.json(); // { success, message, data: { token, user, permissions } }
}

export async function apiRequest(path: string, token: string, init: RequestInit = {}) {
  const res = await fetch(`${API_BASE}${path}`, {
    ...init,
    headers: {
      "Accept": "application/json",
      "Authorization": `Bearer ${token}`,
      ...(init.body instanceof FormData ? {} : { "Content-Type": "application/json" }),
      ...(init.headers || {}),
    },
  });
  return res.json();
}
```
