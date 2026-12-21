# Media storage and video publishing

## MySQL

The application database is MySQL 8, database name `rebbastudio`. Copy `backend/.env.example` and set `DB_USERNAME` and `DB_PASSWORD`. Do not commit credentials. Run `php artisan migrate`. Do not run `migrate:fresh`.

The local `.env` stays on SQLite until a MySQL user can connect. `backend/database/database.sqlite` is the backup and must not be deleted. PHPUnit uses SQLite `:memory:`.

Existing SQLite rows are not copied automatically. A data copy should be planned separately, after the MySQL schema is verified, and must not overwrite MySQL rows.

## Wasabi images

Images and other non-video files use the `wasabi` filesystem disk. Video files are never stored on Wasabi.

Prefixes:

- `profiles/freelancers/`
- `profiles/teams/`
- `profiles/studios/`
- `portfolio/images/`
- `projects/references/`
- `services/thumbnails/`

Object keys use generated unique filenames. MySQL stores metadata on `media_assets`: owner, category, disk, object key, original filename, MIME type, size, visibility, and upload status. A separate `media_storage_records` table is not used.

Public profile, logo, cover, portfolio, and service images are delivered through short-lived signed access URLs. Project reference images stay private and are not listed on public profiles. Wasabi credentials stay in the environment.

## Two video options

Providers open `/media`.

Option 1 accepts a YouTube URL, extracts the video ID, and checks YouTube oEmbed for access and embedding. The link stays private until an admin approves it. Personal videos are not downloaded.

Option 2 stores the uploaded file on the private local disk, records consent, and sets `pending_review`. Admins review the file, approve or reject it, then publish it manually on the official RebbaStudio YouTube channel. The publication endpoint records the YouTube video ID and channel ID. It does not call the YouTube API. Providers cannot publish to the official channel.

Review history is stored in `media_review_logs`. Publication history is stored in `media_publications`. Consent is stored in `media_consent_records`.

## Temporary video storage

Uploaded review files live under `storage/app/private/video-submissions`. Paths are not returned by the API. Admins preview a file through an authorized route. The original file is kept until publication is confirmed. `php artisan media:cleanup` removes rejected, removed, published, and abandoned files after `MEDIA_RETENTION_DAYS` and keeps the database history.

Local temporary storage is suitable only for a single-server MVP with persistent disk storage.

## Admin review

Filament resource: Media submissions. Admins can filter by type, preview uploads, read consent, approve, reject with a reason, record publication, and complete removal requests.

## Future Bunny Stream

Bunny Stream remains configured for the existing showreel playback authorization. This phase does not host new showreel videos on Bunny Stream, Wasabi, or S3. A later phase can move published playback to Bunny Stream after the YouTube workflow is stable.
