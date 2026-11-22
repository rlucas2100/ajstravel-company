<?php
declare(strict_types=1);

function respondWithMedia(PDO $db, string $id, bool $editor, bool $head): void
{
    $item = query($db, <<<'SQL'
        SELECT media.* FROM media JOIN posts ON posts.id = media.post_id
        WHERE media.id = ? AND (posts.status = 'published' OR CAST(? AS INTEGER) = 1)
        SQL, [$id, (int) $editor])->fetch();
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    $file = $item ? storageFolder() . '/media/' . $item['filename'] : null;
    $stream = $file ? @fopen($file, 'rb') : false;
    if (!$stream) {
        problem('File not found', 'This file is unavailable.', 404);
        return;
    }

    try {
        $size = fstat($stream)['size'];
        $from = 0;
        $to = $size - 1;
        $range = $_SERVER['HTTP_RANGE'] ?? '';
        header('Accept-Ranges: bytes');
        if ($range !== '') {
            if (!preg_match('/^bytes=(\d*)-(\d*)$/D', $range, $parts) || ($parts[1] === '' && $parts[2] === '')) {
                unsatisfiableRange($size);
                return;
            }
            if ($parts[1] === '') {
                $from = max(0, $size - (int) $parts[2]);
            } else {
                $from = (int) $parts[1];
                if ($parts[2] !== '') {
                    $to = min($to, (int) $parts[2]);
                }
            }
            if ($from >= $size || $from > $to) {
                unsatisfiableRange($size);
                return;
            }
            http_response_code(206);
            header("Content-Range: bytes $from-$to/$size");
        }
        $left = $to - $from + 1;
        ini_set('zlib.output_compression', '0');
        header('Content-Type: ' . $item['mime']);
        header('Content-Length: ' . $left);
        if ($head || fseek($stream, $from) !== 0) {
            return;
        }
        while ($left > 0 && !connection_aborted() && !feof($stream)) {
            $data = fread($stream, min($left, 64 * 1024));
            if ($data === false || $data === '') {
                break;
            }
            echo $data;
            $left -= strlen($data);
            flush();
        }
    } finally {
        fclose($stream);
    }
}

function unsatisfiableRange(int $size): void
{
    http_response_code(416);
    header("Content-Range: bytes */$size");
}
