<?php

class AttachmentException extends RuntimeException {}

/**
 * Authenticated file attachments for locations and racks.
 * Files are kept outside the web root; database values never select arbitrary paths.
 */
class Attachments
{
    public const MAX_FILE_SIZE = 20 * 1024 * 1024;

    public const MAX_FILES = 20;

    private const TYPES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'application/pdf' => 'pdf',
    ];

    private $Database;

    private $User;

    private string $root;

    public function __construct($Database, $User)
    {
        $this->Database = $Database;
        $this->User = $User;
        $this->root = $this->storage_root();
    }

    public static function enabled(): bool
    {
        return is_string(Config::ValueOf('attachments_path')) && Config::ValueOf('attachments_path') !== '';
    }

    private function storage_root(): string
    {
        $configured = Config::ValueOf('attachments_path');
        $root = is_string($configured) && $configured !== '' ? realpath($configured) : false;
        $public = realpath(__DIR__.'/../../public');
        if ($root === false || ! is_dir($root) || ! is_readable($root) || $root === DIRECTORY_SEPARATOR) {
            throw new AttachmentException(_('Attachment storage is not configured or is unavailable'));
        }

        $root = rtrim($root, DIRECTORY_SEPARATOR);
        $webroots = array_filter([$public, realpath($_SERVER['DOCUMENT_ROOT'] ?? __DIR__.'/../../public')]);
        foreach ($webroots as $webroot) {
            if ($root === $webroot || str_starts_with($root.DIRECTORY_SEPARATOR, $webroot.DIRECTORY_SEPARATOR)) {
                throw new AttachmentException(_('Attachment storage must be outside the web root'));
            }
        }

        return $root;
    }

    public function check_object(string $type, int $id, bool $write = false): void
    {
        $module = match ($type) {
            'location' => 'locations',
            'rack' => 'racks',
            default => throw new AttachmentException(_('Invalid attachment type')),
        };
        $setting = $type === 'location' ? 'enableLocations' : 'enableRACK';
        if ($this->User->get_module_permissions($module) < ($write ? User::ACCESS_RW : User::ACCESS_R)
            || $this->User->settings->{$setting} != '1') {
            throw new AttachmentException(_('Insufficient permissions'));
        }

        if ($id < 1 || ! $this->Database->getObject($module, $id)) {
            throw new AttachmentException(_('Object not found'));
        }
    }

    public function listing(string $type, int $id): array
    {
        $this->check_object($type, $id);

        return $this->Database->getObjectsQuery('objectAttachments',
            'SELECT * FROM `objectAttachments` WHERE `object_type` = ? AND `object_id` = ? ORDER BY `id`',
            [$type, $id]) ?: [];
    }

    public function get(int $id, bool $write = false): object
    {
        $attachment = $this->Database->getObject('objectAttachments', $id);
        if (! $attachment) {
            throw new AttachmentException(_('Attachment not found'));
        }

        $this->check_object($attachment->object_type, (int) $attachment->object_id, $write);

        return $attachment;
    }

    private function folder(string $type, int $id, bool $create = false): string
    {
        if (! in_array($type, ['location', 'rack'], true) || $id < 1) {
            throw new AttachmentException(_('Invalid attachment type or object'));
        }

        // Check each component before traversing it, including existing directories.
        $folder = $this->root;
        foreach ([$type, (string) $id] as $part) {
            $folder .= DIRECTORY_SEPARATOR.$part;
            if (is_link($folder)) {
                throw new AttachmentException(_('Invalid attachment storage path'));
            }

            if ($create && ! is_dir($folder) && ! mkdir($folder, 0700) && ! is_dir($folder)) {
                throw new AttachmentException(_('Unable to create attachment folder'));
            }

            if (is_dir($folder) && realpath($folder) !== $folder) {
                throw new AttachmentException(_('Invalid attachment storage path'));
            }
        }

        return $folder;
    }

    public function file(object $attachment): string
    {
        if (! preg_match('/\A[a-f0-9]{64}\.(jpg|png|webp|pdf)\z/D', $attachment->stored_filename)) {
            throw new AttachmentException(_('Invalid attachment filename'));
        }

        $file = $this->folder($attachment->object_type, (int) $attachment->object_id).DIRECTORY_SEPARATOR.$attachment->stored_filename;
        if (is_link($file) || ! is_file($file) || ! is_readable($file)) {
            throw new AttachmentException(_('Attachment file is unavailable'));
        }

        return $file;
    }

    /**
     * Only explicitly supported, revalidated formats may be displayed inline.
     * Ignore the original filename and database MIME type when choosing headers.
     */
    public function delivery_headers(object $attachment, string $file, bool $inline = false): array
    {
        $mime = 'application/octet-stream';
        if ($inline) {
            if (! extension_loaded('fileinfo')) {
                throw new AttachmentException(_('The PHP fileinfo extension is required to open attachments'));
            }

            $detected = (new finfo(FILEINFO_MIME_TYPE))->file($file);
            if (! isset(self::TYPES[$detected]) || ! str_ends_with($attachment->stored_filename, '.'.self::TYPES[$detected])) {
                throw new AttachmentException(_('This attachment cannot be opened in the browser'));
            }

            $mime = $detected;
        }

        $name = html_entity_decode($attachment->original_filename, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $disposition = $inline ? 'inline' : 'attachment';
        // Let the browser's native PDF/image viewer handle allowlisted content.
        $policy = $inline
            ? "default-src 'none'; script-src 'none'; object-src 'none'; base-uri 'none'; frame-ancestors 'none'"
            : "sandbox; default-src 'none'; frame-ancestors 'none'";

        return [
            'Content-Type: '.$mime,
            'Content-Disposition: '.$disposition.'; filename="attachment"; filename*=UTF-8\'\''.rawurlencode($name),
            'Cache-Control: private, no-store',
            'X-Content-Type-Options: nosniff',
            'Content-Security-Policy: '.$policy,
            'Cross-Origin-Opener-Policy: same-origin',
            'Referrer-Policy: no-referrer',
        ];
    }

    public function upload(string $type, int $id, array $files, string $description): void
    {
        $this->check_object($type, $id, true);
        if (! extension_loaded('fileinfo')) {
            throw new AttachmentException(_('The PHP fileinfo extension is required for uploads'));
        }

        if (! isset($files['name'], $files['tmp_name'], $files['error']) || ! is_array($files['name'])
            || ! is_array($files['tmp_name']) || ! is_array($files['error'])
            || count($files['name']) < 1 || count($files['name']) > self::MAX_FILES) {
            throw new AttachmentException(_('Select between 1 and 20 files'));
        }

        if (strlen($description) > 2000) {
            throw new AttachmentException(_('Description is too long'));
        }

        $validated = [];
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        foreach ($files['name'] as $key => $name) {
            $tmp = $files['tmp_name'][$key] ?? null;
            if (! is_string($name) || ! is_string($tmp) || ($files['error'][$key] ?? null) !== UPLOAD_ERR_OK || ! is_uploaded_file($tmp)) {
                throw new AttachmentException(_('One or more files failed to upload'));
            }

            $size = filesize($tmp);
            $mime = $finfo->file($tmp);
            if ($size === false || $size < 1 || $size > self::MAX_FILE_SIZE || ! isset(self::TYPES[$mime])) {
                throw new AttachmentException(_('Files must be JPEG, PNG, WebP or PDF, up to 20 MB each'));
            }

            $name = basename(str_replace('\\', '/', $name));
            $name = preg_replace('/[\x00-\x1f\x7f]/', '', $name);
            if ($name === '' || strlen($name) > 255 || ! mb_check_encoding($name, 'UTF-8')) {
                throw new AttachmentException(_('Invalid filename'));
            }

            $validated[] = [$tmp, $name, $size, $mime];
        }

        $folder = $this->folder($type, $id, true);
        $saved = [];
        $this->Database->beginTransaction();
        try {
            foreach ($validated as [$tmp, $name, $size, $mime]) {
                $stored = bin2hex(random_bytes(32)).'.'.self::TYPES[$mime];
                $destination = $folder.DIRECTORY_SEPARATOR.$stored;
                if (! move_uploaded_file($tmp, $destination)) {
                    throw new AttachmentException(_('Unable to store uploaded file'));
                }

                $saved[] = $destination;
                if (! chmod($destination, 0600)) {
                    throw new AttachmentException(_('Unable to secure uploaded file'));
                }

                if (! $this->Database->runQuery(
                    'INSERT INTO `objectAttachments` (`object_type`, `object_id`, `original_filename`, `stored_filename`, `description`, `mime_type`, `file_size`, `uploaded_by`) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                    [$type, $id, $name, $stored, $description, $mime, $size, (int) $this->User->user->id])) {
                    throw new AttachmentException(_('Unable to save attachment metadata'));
                }
            }

            $this->Database->commit();
        } catch (Throwable $throwable) {
            $this->Database->rollBack();
            foreach ($saved as $file) {
                if (is_file($file) && ! unlink($file)) {
                    error_log('phpIPAM: unable to clean up an attachment after failed upload');
                }
            }

            throw $throwable;
        }
    }

    public function delete(int $id): object
    {
        $attachment = $this->get($id, true);
        $file = $this->file($attachment);
        if (! $this->Database->runQuery('DELETE FROM `objectAttachments` WHERE `id` = ?', [$id])) {
            throw new AttachmentException(_('Unable to delete attachment metadata'));
        }

        if (! unlink($file)) {
            // Metadata has been removed; the file can no longer be served.
            error_log('phpIPAM: unable to remove an unreferenced attachment file');
        }

        return $attachment;
    }
}
