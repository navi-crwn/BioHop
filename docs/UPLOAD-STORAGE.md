# Upload storage protection

BioHop rejects uploads with HTTP **507**, code `storage_unavailable` and `Retry-After: 60` when free disk space is low or unavailable. Avatar, background, block image, thumbnail, icon, QR-logo and inline base64 QR uploads all pass through the same guard, including avatar uploads embedded in a page update. Text-only edits and existing public pages remain available.

The default reserve is the greater of **1024 MiB** and **5%** of disk capacity. `BIO_UPLOAD_MIN_FREE_MB` and `BIO_UPLOAD_MIN_FREE_PERCENT` tune it. Checks cover application storage, PHP temporary storage and the local public upload filesystem. Upload processing uses a local filesystem lock between PHP workers and reserves headroom for three copies of the request. Other services can still consume the same disk; this is not a cross-application filesystem quota. For remote public disks, local staging/storage is measured, not remote bucket capacity.

The editor checks `/bio/upload-status` without caching every 30 seconds, shows a warning and disables file inputs when uploads are paused. Direct requests are checked independently. Uploads recover automatically after capacity returns. PHP/proxy request-body buffering occurs before Laravel's guard: configure request-size limits and temporary paths consistently with the upload filesystem.

Recovery: inspect disk capacity, remove unused/expired media using existing maintenance tools, check log rotation or expand storage. No active profile or upload is automatically deleted in response to low capacity.

## Limits per account

Each account can store 200 MB of files (`BIO_UPLOAD_TOTAL_MB`, or `bio.upload_total_mb` in Imperium; 0 means no limit) and send 120 files in ten minutes (`BIO_UPLOAD_RATE`). Uploading needs a verified e-mail address. The table `bio_uploads` holds the account and size of every file. Files from before that table are added by the first daily check, using the page, block or saved version that names them. An account already above its total keeps every file, sees a notice on My pages and can add files again once there is room.

## Unused files

`bio:uploads:sweep` runs every day at 03:45 and looks for files nothing refers to, including those of accounts the hub deleted. By default it only reports. The full list is in `storage/app/private/bio-uploads-report.txt`, and Imperium shows the last result next to the setting.

1. Read the report after the first night.
2. Switch on `bio.sweep_uploads` in Imperium, or set `BIO_SWEEP_UPLOADS=true`.

A file counts as used when its name appears in any text column of the database, other apps' tables in the same database included. It is always kept when it is younger than 48 hours, when BioHop did not give it its name, or when any table cannot be read. When more than half of all files (and more than 20) look unused, nothing is removed until someone runs `php artisan bio:uploads:sweep --force`.

Removed files stay in `storage/app/private/bio-trash` for 14 days. If a page names one again, for example after a database restore, the next run puts it back. Disk space is free after those 14 days.

A member who is close to the limit can remove their own unused files on My pages. Those go through the same checks and the same 14 days.
