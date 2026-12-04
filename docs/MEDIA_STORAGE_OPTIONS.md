# Media storage: where images and video live today, and what moving them takes

Written Dec 4, 2026. This is a decision note, not a migration plan that has been executed.

## What the code does today

- Uploads go through `App\Services\Media\PostMediaStore`, which writes to the `public` disk: `storage/app/public`, served at `/storage/...` after `php artisan storage:link`.
- Allowed types and size limits are enforced on upload (MIME checked against the real file, size capped per type).
- Deleting a post, comment or message deletes its stored files from the same disk.
- A per-plan storage allowance is enforced by counting bytes already stored for that user. The default allowance is provisional (100 MB) because no plan prices or allowances have been approved yet.
- URLs are rendered root-relative (`/storage/...`) so they work on any host or port.

## What that means in practice

- Files live on the application server's disk. They are lost if that server is lost, and they are not shared between servers, so a second app server would serve broken images.
- Nothing transcodes video, nothing resizes images, and nothing scans uploads for malware.
- Storage counts against the app server's disk, not a bucket.

## Options, in rough order of effort

1. **Stay on the local disk.** Correct for one server and a small number of images. Requires the server's disk in the backup plan, or the media is not really backed up.
2. **S3-compatible object storage** (AWS S3, Cloudflare R2, Backblaze B2, DigitalOcean Spaces, Wasabi, or a self-hosted MinIO). The code change is small: add a disk in `config/filesystems.php`, point `PostMediaStore` at it, and switch URLs to the disk's public URL. Private media would need signed URLs. This is the usual answer for a product that expects growth.
3. **A managed media service** (Cloudinary, imgix, Mux for video, Cloudflare Images). Adds resizing, transcoding and a CDN in one step, at a per-asset price. The code change is larger because uploads and URLs go through their API, and deletion must call their API too.

## What the user has to decide

- Where the files should live (option 1, 2 or 3), and which provider if 2 or 3.
- Whether media should be private by default or public: today post media is public because posts are public; profile photos are public; anything attached to a private message would need private storage with signed links.
- A real per-plan storage allowance, once plan prices are approved.
- Whether video uploads are wanted at all. They are the expensive part: transcoding, bandwidth and storage all grow with them.

## What does not change either way

The upload validation, the quota check, the deletion path and the tests are written against a disk, not against a provider. Moving to another disk is a configuration change plus a URL change, not a rewrite. Until a destination is chosen, the honest statement is: media is stored on this server's disk, and it is not a managed media service.
