# Database design

Status: implemented in `backend/database/migrations/2026_12_16_120000_create_marketplace_schema.php`. The one-owner and one-subject checks are added as MySQL `CHECK` constraints. SQLite, used by PHPUnit, enforces the same rule in the portfolio and review services. Money is still stored in minor units.

Engine: MySQL 8, InnoDB, `utf8mb4`. Primary keys are `bigint` except Laravel's `notifications.id` and `personal_access_tokens.id`, which stay on the framework defaults (`uuid` and `bigint`). Every application table has `created_at` and `updated_at` unless noted. Foreign keys are `restrict` on delete unless the row is a child that should disappear with its parent (`cascade`).

Money is stored as integer minor units in `budget_min` and `budget_max` with a `currency` char(3). The API can present dollars. Shot counts are unsigned integers.

## Account and organization

```mermaid
erDiagram
  users ||--o{ organization_members : joins
  organizations ||--o{ organization_members : has
  users ||--o| provider_profiles : has
  organizations ||--o| studio_profiles : has
  users {
    bigint id
    string account_type
    bool can_hire
    bool can_provide_services
    string status
  }
  organizations {
    bigint id
    string type
    string slug
  }
```

### users

Extends Laravel's users table.

| Column | Notes |
|---|---|
| `id` | Primary key. |
| `name` | Required. |
| `email` | Unique. |
| `password` | Hashed by Laravel. Never stored by the current frontend preview. |
| `account_type` | `freelancer`, `independent_team`, `vfx_studio`, `production_company`, `admin`. |
| `can_hire` | Independent of `account_type`. |
| `can_provide_services` | Independent of `account_type`. |
| `status` | `active`, `invited`, `suspended`. |
| `email_verified_at` | Nullable. |
| `remember_token` | Framework column. |

Indexes: unique `email`, index `account_type`, index `status`.

A freelancer does not need an organization row. Team, studio, and production accounts are linked through `organization_members`.

### organizations

| Column | Notes |
|---|---|
| `id` | Primary key. |
| `name` | Required. |
| `slug` | Unique. |
| `type` | `independent_team`, `vfx_studio`, `production_company`. |
| `location` | Nullable. |
| `website` | Nullable. |
| `about` | Nullable text. |

Index: unique `slug`, index `type`.

### organization_members

| Column | Notes |
|---|---|
| `organization_id` | Foreign key, cascade on delete. |
| `user_id` | Foreign key, cascade on delete. |
| `role` | `owner`, `admin`, `member`. |
| `is_primary` | One primary membership per user. Enforced in the service layer. |

Unique (`organization_id`, `user_id`). Index `user_id`.

### provider_profiles

One row per user who provides services.

| Column | Notes |
|---|---|
| `user_id` | Unique foreign key, cascade on delete. |
| `title` | Professional title. |
| `discipline` | Primary category name or later `category_id`. |
| `location` | Nullable. |
| `bio` | Nullable text. |
| `years_experience` | Unsigned integer, nullable. |
| `availability` | `available`, `limited`, `booked`. |
| `hourly_rate_min` | Unsigned integer, nullable, minor units. |
| `hourly_rate_max` | Unsigned integer, nullable. |

### studio_profiles

One row per VFX studio organization. A production company uses `organizations` only.

| Column | Notes |
|---|---|
| `organization_id` | Unique foreign key, cascade on delete. |
| `headline` | Nullable. |
| `about` | Nullable text. |
| `team_size` | Unsigned integer, nullable. |
| `location` | Nullable. |

## Catalog

### categories

`id`, `name`, `slug` unique, `description` nullable, `sort_order` unsigned integer.

### services

`id`, `category_id` foreign key restrict, `name`, `slug` unique, `summary`, `tools` json, `examples` json, `sort_order`.

A service is a marketplace discipline page, not a purchasable SKU.

## Work

```mermaid
erDiagram
  organizations ||--o{ projects : posts
  users ||--o{ projects : owns
  categories ||--o{ projects : classifies
  projects ||--o{ project_attachments : has
  projects ||--o{ proposals : receives
  users ||--o{ proposals : submits
  proposals ||--o| assignments : may_become
  projects ||--o{ assignments : has
  assignments ||--o{ deliverables : has
```

### projects

| Column | Notes |
|---|---|
| `owner_user_id` | Foreign key to users, restrict. |
| `organization_id` | Nullable foreign key, restrict. Set when the owner posts for an organization. |
| `category_id` | Foreign key, restrict. |
| `title`, `slug` | `slug` unique. |
| `summary`, `overview`, `requirements` | Text. |
| `project_type` | `feature`, `commercial`, `episodic`, `game`, `short`. |
| `status` | `draft`, `open`, `in_review`, `assigned`, `completed`, `cancelled`. |
| `budget_min`, `budget_max` | Unsigned integers. `budget_max >= budget_min`, enforced in the form request and again in the service. |
| `currency` | Default `USD`. |
| `deadline` | Date, nullable while draft. |
| `shot_count` | Unsigned integer, nullable while draft. |
| `timeline` | String, nullable. |
| `nda_required` | Boolean, default false. |
| `published_at` | Nullable timestamp. |

Indexes: `status`, `category_id`, `organization_id`, `owner_user_id`, `deadline`.

### project_attachments

`project_id` cascade, `disk`, `path`, `original_name`, `mime`, `size` unsigned bigint. Index `project_id`.

Bytes are not stored in MySQL. `disk` names the future S3 or Wasabi disk. No upload client is installed in this phase.

### proposals

| Column | Notes |
|---|---|
| `project_id` | Cascade. |
| `user_id` | Restrict. The provider. |
| `status` | `submitted`, `withdrawn`, `declined`, `accepted`. |
| `role_title` | String. |
| `letter` | Text. |
| `rate` | String or unsigned integer minor units. Store as string for the first migration so "day rate" and a fixed bid can both be recorded. |
| `availability` | String. |

Unique (`project_id`, `user_id`). Index `status`.

### assignments

`project_id` restrict, `proposal_id` nullable unique foreign key restrict, `assignee_user_id` restrict, `organization_id` nullable restrict, `status` (`pending`, `active`, `submitted`, `completed`, `cancelled`), `started_at` nullable, `completed_at` nullable.

Index (`project_id`, `status`).

### deliverables

`assignment_id` cascade, `title`, `description` nullable, `status` (`expected`, `submitted`, `accepted`, `rejected`), `submitted_at` nullable. Index `assignment_id`.

## Portfolio and media

### portfolios

`user_id` nullable restrict, `organization_id` nullable restrict, `title`, `summary` nullable. A check constraint requires exactly one owner: user or organization.

### media_assets

`portfolio_id` nullable cascade, `owner_user_id` restrict, `disk`, `path`, `kind` (`image`, `still`, `video`), `mime`, `size` unsigned bigint, `external_id` nullable. `external_id` is reserved for a future Bunny video id. Nothing writes it yet.

Index `portfolio_id`, index `owner_user_id`.

## Reviews, conversation, notification

### reviews

`project_id` restrict, `reviewer_user_id` restrict, `subject_user_id` nullable restrict, `subject_organization_id` nullable restrict, `rating` tinyint, `body` text. A check constraint requires exactly one subject. Unique (`project_id`, `reviewer_user_id`, `subject_user_id`, `subject_organization_id`) so a reviewer writes one review per subject on a project.

Index `subject_user_id`, index `subject_organization_id`.

### conversations

`project_id` nullable restrict, `subject` nullable string. Index `project_id`.

### conversation_user

Not in the original name list. It is the participant join, not a second conversation store.

`conversation_id` cascade, `user_id` cascade, `last_read_at` nullable. Unique (`conversation_id`, `user_id`).

### messages

`conversation_id` cascade, `sender_user_id` restrict, `body` text. Index (`conversation_id`, `id`).

### notifications

Use Laravel's `notifications` table: `id` uuid, `type`, `notifiable_type`, `notifiable_id`, `data` json, `read_at` nullable, `created_at`, `updated_at`. Do not add a second notifications table.

Index (`notifiable_type`, `notifiable_id`).

### media_assets

Existing table, extended for images and YouTube submissions. Storage metadata stays on this table: `disk`, `path` (object key or private video path), `original_filename`, `mime`, `size`, `storage_provider`, `visibility`, and `upload_status`. Video workflow columns: `source_type`, `category`, `review_status`, `external_id`, `external_channel_id`, `submitted_at`, `approved_at`, `published_at`.

Indexes: `owner_user_id`, `portfolio_id`, (`owner_user_id`, `category`), (`review_status`, `source_type`), (`organization_id`, `visibility`), `content_hash`.

### media_review_logs

`media_asset_id` cascade, `admin_user_id` restrict, `decision`, `notes`, `decided_at`. Index (`media_asset_id`, `decided_at`).

### media_publications

`media_asset_id` cascade, `channel_id`, `video_id`, `visibility`, `status`, `published_by` restrict, `published_at`, `unpublished_at`, `failure_reason`. Unique (`media_asset_id`, `video_id`).

### media_consent_records

`media_asset_id` unique cascade, `owner_user_id` restrict, copyright, publication permission, NDA confirmation, `terms_version`, `consented_at`.

### personal_access_tokens

Sanctum's table. Created by `php artisan install:api` or Sanctum's migration. Do not duplicate it.

## Enums to add with the migrations

- `AccountType`: freelancer, independent_team, vfx_studio, production_company, admin
- `UserStatus`: active, invited, suspended
- `ProjectStatus`: draft, open, in_review, assigned, completed, cancelled
- `ProposalStatus`: submitted, withdrawn, declined, accepted
- `AssignmentStatus`: pending, active, submitted, completed, cancelled

MySQL 8 stores these as `varchar` with application enums, not as native ENUM types, so new values do not require an `ALTER` of the column type.
