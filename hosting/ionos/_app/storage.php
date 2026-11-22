<?php
declare(strict_types=1);

const AJ_MIB = 1024 * 1024;
const AJ_MAX_ATTACHMENTS = 6;
const AJ_MEDIA_TYPES = [
    'image/jpeg' => ['image', 'jpg', 12 * AJ_MIB],
    'image/png' => ['image', 'png', 12 * AJ_MIB],
    'image/webp' => ['image', 'webp', 12 * AJ_MIB],
    'video/mp4' => ['video', 'mp4', 60 * AJ_MIB],
    'video/webm' => ['video', 'webm', 60 * AJ_MIB],
];

final class JournalInput extends RuntimeException {}

function storageFolder(): string
{
    return dirname(__DIR__, 3) . '/' . AJ_DATA_NAME;
}

function privateDirectory(string $path): void
{
    if (!is_dir($path) && !@mkdir($path, 0700) && !is_dir($path)) {
        throw new RuntimeException('The journal storage directory is unavailable.');
    }
}

function journalDatabase(): PDO
{
    umask(0077);
    privateDirectory(storageFolder());
    privateDirectory(storageFolder() . '/media');
    privateDirectory(storageFolder() . '/sessions');
    $db = new PDO('sqlite:' . storageFolder() . '/journal.sqlite', options: [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $db->exec('PRAGMA busy_timeout = 5000');
    $db->exec('PRAGMA foreign_keys = ON');
    if (!(int) $db->query('PRAGMA user_version')->fetchColumn()) {
        $db->exec('PRAGMA journal_mode = WAL');
        transaction($db, function () use ($db): void {
            $db->exec(<<<'SQL'
                CREATE TABLE IF NOT EXISTS editors (
                    id INTEGER PRIMARY KEY,
                    email TEXT NOT NULL UNIQUE,
                    name TEXT NOT NULL,
                    password_hash TEXT NOT NULL
                );
                CREATE TABLE IF NOT EXISTS used_invites (
                    hash TEXT PRIMARY KEY
                );
                CREATE TABLE IF NOT EXISTS attempts (
                    key TEXT PRIMARY KEY,
                    count INTEGER NOT NULL,
                    expires_at INTEGER NOT NULL
                );
                CREATE TABLE IF NOT EXISTS posts (
                    id TEXT PRIMARY KEY,
                    title TEXT NOT NULL,
                    body TEXT NOT NULL,
                    editor_id INTEGER NOT NULL REFERENCES editors(id),
                    status TEXT NOT NULL CHECK (status IN ('draft', 'published')),
                    created_at TEXT NOT NULL,
                    published_at TEXT,
                    revision INTEGER NOT NULL DEFAULT 1
                );
                CREATE TABLE IF NOT EXISTS media (
                    id TEXT PRIMARY KEY,
                    post_id TEXT NOT NULL REFERENCES posts(id) ON DELETE CASCADE,
                    position INTEGER NOT NULL,
                    mime TEXT NOT NULL,
                    filename TEXT NOT NULL UNIQUE,
                    title TEXT NOT NULL,
                    caption TEXT NOT NULL,
                    alt TEXT NOT NULL
                );
                CREATE INDEX IF NOT EXISTS media_by_post ON media(post_id, position);
                CREATE INDEX IF NOT EXISTS posts_by_status ON posts(status, published_at);
                PRAGMA user_version = 1;
                SQL);
        });
    }
    return $db;
}

function query(PDO $db, string $sql, array $params = []): PDOStatement
{
    $statement = $db->prepare($sql);
    $statement->execute($params);
    return $statement;
}

function transaction(PDO $db, callable $operation): mixed
{
    $db->exec('BEGIN IMMEDIATE');
    try {
        $result = $operation();
        $db->exec('COMMIT');
        return $result;
    } catch (Throwable $error) {
        $db->exec('ROLLBACK');
        throw $error;
    }
}

function field(array $input, string $key, int $limit, string $label): string
{
    $value = $input[$key] ?? '';
    if (!is_string($value) || !mb_check_encoding($value, 'UTF-8') || mb_strlen($value, 'UTF-8') > $limit) {
        throw new JournalInput("$label must be at most $limit characters.");
    }
    return trim($value);
}

function mediaFor(PDO $db, string $id): array
{
    return query($db, 'SELECT * FROM media WHERE post_id = ? ORDER BY position', [$id])->fetchAll();
}

function postById(PDO $db, string $id, bool $published = false): array|false
{
    $post = query($db, <<<'SQL'
        SELECT posts.*, editors.name AS author FROM posts JOIN editors ON editors.id = posts.editor_id
        WHERE posts.id = ? AND (? = 'all' OR posts.status = 'published')
        SQL, [$id, $published ? 'public' : 'all'])->fetch();
    if ($post) {
        $post['media'] = mediaFor($db, $post['id']);
    }
    return $post;
}

function publicPosts(PDO $db): array
{
    $posts = $db->query(<<<'SQL'
        SELECT posts.*, editors.name AS author FROM posts JOIN editors ON editors.id = posts.editor_id
        WHERE posts.status = 'published' ORDER BY posts.published_at DESC, posts.id DESC
        SQL)->fetchAll();
    $media = $db->query(<<<'SQL'
        SELECT media.* FROM media JOIN posts ON posts.id = media.post_id
        WHERE posts.status = 'published' ORDER BY media.position
        SQL)->fetchAll();
    $grouped = [];
    foreach ($media as $item) {
        $grouped[$item['post_id']][] = $item;
    }
    foreach ($posts as &$post) {
        $post['media'] = $grouped[$post['id']] ?? [];
    }
    return $posts;
}

function iniLimit(string $key): int
{
    $value = trim((string) ini_get($key));
    $number = (int) $value;
    if ($number <= 0) {
        return PHP_INT_MAX;
    }
    return $number * match (strtolower(substr($value, -1))) {
        'g' => 1024 * AJ_MIB,
        'm' => AJ_MIB,
        'k' => 1024,
        default => 1,
    };
}

function totalUploadLimit(): int
{
    return min(60 * AJ_MIB, max(0, iniLimit('post_max_size') - AJ_MIB));
}

function attachmentFields(array $form, string $key, string $kind): array
{
    $alt = $kind === 'image' ? field($form, 'alt_' . $key, 240, 'Image description') : '';
    if ($kind === 'image' && $alt === '') {
        throw new JournalInput('Add an image description for each photo.');
    }
    return [
        'title' => field($form, 'title_' . $key, 120, 'Media title'),
        'caption' => field($form, 'caption_' . $key, 600, 'Media caption'),
        'alt' => $alt,
    ];
}

function inspectAttachments(array $files, array $form): array
{
    $new = [];
    $total = 0;
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    for ($index = 1; $index <= AJ_MAX_ATTACHMENTS; $index++) {
        $key = 'file_' . $index;
        $file = $files[$key] ?? null;
        if (!$file || $file['error'] === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE) {
            throw new JournalInput('A file is larger than the server’s upload limit.');
        }
        if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            throw new JournalInput('An upload did not finish. Choose the file again.');
        }
        $mime = $finfo->file($file['tmp_name']);
        $format = is_string($mime) ? (AJ_MEDIA_TYPES[$mime] ?? null) : null;
        if (!$format || ($format[0] === 'image' && (@getimagesize($file['tmp_name'])['mime'] ?? '') !== $mime)) {
            throw new JournalInput('Choose a JPEG, PNG or WebP photo, or an MP4 or WebM video.');
        }
        $size = filesize($file['tmp_name']);
        $total += $size;
        if ($size < 1 || $size > $format[2] || $total > totalUploadLimit()) {
            throw new JournalInput('The selected files exceed the upload limits shown below.');
        }
        $id = bin2hex(random_bytes(16));
        $new[] = [
            'id' => $id, 'mime' => $mime, 'filename' => $id . '.' . $format[1], 'temp' => $file['tmp_name'],
        ] + attachmentFields($form, $key, $format[0]);
    }
    return $new;
}

function writePost(PDO $db, array $editor, ?array $post, array $form, array $files): string
{
    $title = field($form, 'title', 140, 'Post title');
    $body = field($form, 'body', 18000, 'Post text');
    $status = $form['intent'] ?? '';
    if ($title === '' || !in_array($status, ['draft', 'published'], true)) {
        throw new JournalInput('Enter a title and choose how to save the post.');
    }
    if (($form['revision'] ?? '') !== (string) ($post['revision'] ?? 0)) {
        throw new JournalInput('This post changed. Reopen it from the dashboard before saving.');
    }
    $keep = [];
    $remove = [];
    foreach ($post['media'] ?? [] as $item) {
        if (($form['remove_' . $item['id']] ?? '') === 'yes') {
            $remove[] = $item;
        } else {
            $keep[] = array_replace($item, attachmentFields($form, $item['id'], AJ_MEDIA_TYPES[$item['mime']][0]));
        }
    }
    $new = inspectAttachments($files, $form);
    if (count($keep) + count($new) > AJ_MAX_ATTACHMENTS) {
        throw new JournalInput('Use up to six attachments per post.');
    }
    if ($status === 'published' && $body === '' && !$keep && !$new) {
        throw new JournalInput('Add some text or media before publishing.');
    }

    $id = $post['id'] ?? bin2hex(random_bytes(16));
    $folder = storageFolder() . '/media/';
    $now = gmdate('Y-m-d\TH:i:s\Z');
    $published = $status === 'published' ? ($post['published_at'] ?? $now) : null;
    $moved = [];
    try {
        foreach ($new as $item) {
            $destination = $folder . $item['filename'];
            if (!move_uploaded_file($item['temp'], $destination)) {
                throw new RuntimeException('Unable to store an attachment.');
            }
            $moved[] = $destination;
            chmod($destination, 0600);
        }
        transaction($db, function () use ($db, $editor, $post, $title, $body, $status, $now, $published, $id, $keep, $new, $remove): void {
            if ($post) {
                $updated = query($db, <<<'SQL'
                    UPDATE posts SET title = ?, body = ?, status = ?, published_at = ?, revision = revision + 1
                    WHERE id = ? AND revision = ?
                    SQL, [$title, $body, $status, $published, $id, $post['revision']]);
                if ($updated->rowCount() !== 1) {
                    throw new JournalInput('This post changed. Reopen it from the dashboard before saving.');
                }
            } else {
                query($db, 'INSERT INTO posts (id, title, body, editor_id, status, created_at, published_at) VALUES (?, ?, ?, ?, ?, ?, ?)',
                    [$id, $title, $body, $editor['id'], $status, $now, $published]);
            }
            foreach (array_merge($keep, $new) as $position => $item) {
                query($db, <<<'SQL'
                    INSERT INTO media (id, post_id, position, mime, filename, title, caption, alt)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                    ON CONFLICT (id) DO UPDATE SET position = excluded.position, title = excluded.title,
                        caption = excluded.caption, alt = excluded.alt
                    SQL, [$item['id'], $id, $position, $item['mime'], $item['filename'], $item['title'], $item['caption'], $item['alt']]);
            }
            foreach ($remove as $item) {
                query($db, 'DELETE FROM media WHERE id = ? AND post_id = ?', [$item['id'], $id]);
            }
        });
    } catch (Throwable $error) {
        foreach ($moved as $path) {
            @unlink($path);
        }
        throw $error;
    }
    foreach ($remove as $item) {
        @unlink($folder . $item['filename']);
    }
    return $status === 'draft' && ($post['status'] ?? '') === 'published' ? 'unpublished' : $status;
}
