<?php

// Test-only adapter. Run via test_service.py, never deploy this as an application.
require __DIR__.'/../../functions/classes/class.Attachments.php';

if (! function_exists('_')) {
    throw new RuntimeException('The attachment test harness requires the PHP gettext extension');
}

class Config
{
    public static function ValueOf($key)
    {
        return getenv('ATTACHMENT_TEST_ROOT');
    }
}

class User
{
    public const ACCESS_R = 1;

    public const ACCESS_RW = 2;

    public $settings;

    public $user;

    public function __construct()
    {
        $this->settings = (object) ['enableLocations' => '1', 'enableRACK' => '1'];
        $this->user = (object) ['id' => 1];
    }

    public function get_module_permissions($module)
    {
        return (int) ($_SERVER['HTTP_TEST_PERMISSION'] ?? 2);
    }
}

class TestDatabase
{
    private $pdo;

    public function __construct()
    {
        $this->pdo = new PDO('sqlite:'.getenv('ATTACHMENT_TEST_DB'), null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $this->pdo->exec('CREATE TABLE IF NOT EXISTS objectAttachments (id INTEGER PRIMARY KEY, object_type TEXT, object_id INTEGER, original_filename TEXT, stored_filename TEXT, description TEXT, mime_type TEXT, file_size INTEGER, uploaded_by INTEGER)');
    }

    public function getObject($table, $id)
    {
        if (in_array($table, ['locations', 'racks'], true)) {
            return $id === 1 ? (object) ['id' => 1] : null;
        }

        $statement = $this->pdo->prepare('SELECT * FROM objectAttachments WHERE id = ?');
        $statement->execute([$id]);

        return $statement->fetchObject() ?: null;
    }

    public function getObjectsQuery($table, $query, $values)
    {
        $statement = $this->pdo->prepare($query);
        $statement->execute($values);

        return $statement->fetchAll(PDO::FETCH_OBJ);
    }

    public function runQuery($query, $values)
    {
        // Simulate a database failure on the second file in a batch.
        if (str_starts_with($query, 'INSERT') && $values[2] === 'fail.pdf') {
            throw new RuntimeException('Simulated metadata failure');
        }

        return $this->pdo->prepare($query)->execute($values);
    }

    public function beginTransaction()
    {
        return $this->pdo->beginTransaction();
    }

    public function commit()
    {
        return $this->pdo->commit();
    }

    public function rollBack()
    {
        return $this->pdo->rollBack();
    }
}

header('Content-Type: application/json');
try {
    $attachments = new Attachments(new TestDatabase, new User);
    $type = $_GET['type'] ?? 'location';
    $object_id = (int) ($_GET['object_id'] ?? 1);
    switch ($_GET['action'] ?? 'list') {
        case 'upload':
            $attachments->upload($type, $object_id, $_FILES['files'] ?? [], $_POST['description'] ?? '');
            $result = $attachments->listing($type, $object_id);
            break;
        case 'download':
            $file = $attachments->file($attachments->get((int) $_GET['id']));
            $result = ['sha256' => hash_file('sha256', $file)];
            break;
        case 'headers':
            $attachment = $attachments->get((int) $_GET['id']);
            $file = $attachments->file($attachment);
            $result = $attachments->delivery_headers($attachment, $file, ($_GET['open'] ?? null) === '1');
            break;
        case 'delete':
            $attachments->delete((int) $_GET['id']);
            $result = $attachments->listing($type, $object_id);
            break;
        default:
            $result = $attachments->listing($type, $object_id);
    }

    print json_encode($result, JSON_THROW_ON_ERROR);
} catch (Throwable $throwable) {
    http_response_code(400);
    print json_encode(['error' => $throwable->getMessage()], JSON_THROW_ON_ERROR);
}
