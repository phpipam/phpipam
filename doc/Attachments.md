# Location and rack attachments

Attachments let authenticated users store photographs, diagrams and PDF documents
alongside a location or rack. The feature is disabled until storage is configured.
It supports JPEG, PNG, WebP and PDF, up to 20 files per request and 20 MiB per file.
A description applies to all files in an upload batch.

## Setup

1. Apply the normal phpIPAM database upgrade. New installations include the
   `objectAttachments` table; existing installations create it in schema revision 49.
2. Create a persistent directory **outside every web-served directory**. Give the
   PHP service account read/write access. For example, on a host using `www-data`:

   ```sh
   install -d -o www-data -g www-data -m 0700 /var/lib/phpipam/attachments
   ```

3. Set the absolute path in `config.php`:

   ```php
   $attachments_path = '/var/lib/phpipam/attachments';
   ```

4. Install/enable PHP's `fileinfo` extension for uploads. Configure `upload_max_filesize`
   to at least `20M`, `max_file_uploads` to at least `20`, and `post_max_size` to a
   value larger than the largest batch you want to permit. Also check web server
   and reverse proxy request size limits. Lower PHP limits still apply.

With `config.docker.php`, set `IPAM_ATTACHMENTS_PATH` and mount persistent storage at
that path. The path must not be under `/phpipam/public`. Runtime image packaging of
the `fileinfo` extension is outside this application change.

An empty or unset path hides the UI and disables file endpoints. An invalid storage
path shows an unavailable message. Removing the setting does not delete files.

## Permissions and storage

- The corresponding Locations/Racks module must be enabled.
- Read access permits listing/downloading attachments.
- Read/write access permits uploading and deleting them.
- All endpoints check the active session and the parent object's existence and
  module permission. Upload/delete require POST and the session CSRF token.
- Subnet/section permissions do not grant attachment access independently of the
  parent module. Attachments are shared with everyone who can read that module.
- Upload types are detected from file contents. Stored names are random; original
  filenames and descriptions are escaped for display. Downloads use attachment
  disposition and `nosniff`, never inline rendering in the application's origin.
- A batch is validated before saving. A failed metadata insert rolls back the batch
  and removes files already stored by that request.
- Back up the directory **and** the database together. Monitor disk usage and apply
  filesystem quotas if necessary; this change does not add a per-user storage quota.
- Deleting a parent location/rack makes its attachments inaccessible. Their metadata
  and files are retained for administrator-managed cleanup; automatic orphan cleanup
  is not included in this initial contribution.

This uses a new upstream table and storage layout; it does not automatically import
tables or files created by third-party attachment modifications.

## Verification

Run the standalone service regression suite with PHP 8.2 or newer and its `fileinfo`,
`mbstring`, `pdo_sqlite` extensions plus Python 3:

```sh
python3 tests/attachments/test_service.py
```

The suite uses a temporary SQLite metadata adapter, a PHP development server bound
to loopback and disposable files. It does not connect to a phpIPAM installation.
It covers the storage/permission service, including real multipart uploads; it does
not replace an end-to-end UI/session test against MySQL/MariaDB.
