<?php
declare(strict_types=1);

const AJ_SESSION_AGE = 12 * 60 * 60;
const AJ_SESSION_NAME = 'AJEDITOR';

function startEditorSession(): void
{
    session_name(AJ_SESSION_NAME);
    session_save_path(storageFolder() . '/sessions');
    session_cache_limiter('');
    session_start([
        'use_only_cookies' => true,
        'use_strict_mode' => true,
        'cookie_path' => AJ_BASE,
        'cookie_httponly' => true,
        'cookie_samesite' => 'Lax',
        'cookie_secure' => PHP_SAPI !== 'cli-server',
        'gc_maxlifetime' => AJ_SESSION_AGE,
    ]);
}

function activeEditor(PDO $db): ?array
{
    if (($_SESSION['signed_in'] ?? 0) < time() - AJ_SESSION_AGE) {
        unset($_SESSION['editor_id'], $_SESSION['signed_in']);
        return null;
    }
    $id = $_SESSION['editor_id'] ?? null;
    return $id ? query($db, 'SELECT id, name FROM editors WHERE id = ?', [$id])->fetch() ?: null : null;
}

function signIn(int $id): void
{
    session_regenerate_id(true);
    $_SESSION = ['editor_id' => $id, 'signed_in' => time()];
}

function signOut(): void
{
    $_SESSION = [];
    session_destroy();
    setcookie(AJ_SESSION_NAME, '', [
        'expires' => 1, 'path' => AJ_BASE, 'secure' => PHP_SAPI !== 'cli-server', 'httponly' => true, 'samesite' => 'Lax',
    ]);
}

function csrfToken(): string
{
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(24));
}

function validateCsrf(): void
{
    if (!is_string($_POST['csrf'] ?? null) || !hash_equals(csrfToken(), $_POST['csrf'])) {
        throw new JournalInput('Reload the page and try again.');
    }
}

function attempt(PDO $db, string $scope, int $limit): void
{
    $now = time();
    query($db, 'DELETE FROM attempts WHERE expires_at <= ?', [$now]);
    $response = query($db, <<<'SQL'
        INSERT INTO attempts (key, count, expires_at) VALUES (?, 1, ?)
        ON CONFLICT (key) DO UPDATE SET count = count + 1 WHERE count < CAST(? AS INTEGER)
        SQL, [hash('sha256', $scope), $now + 15 * 60, $limit]);
    if ($response->rowCount() === 0) {
        throw new JournalInput('Too many attempts. Try again in 15 minutes.');
    }
}

function clientAddress(): string
{
    return (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
}

function authenticateEditor(PDO $db, array $form): void
{
    $email = strtolower(field($form, 'email', 254, 'Email address'));
    $password = $form['password'] ?? '';
    attempt($db, 'login-ip:' . clientAddress(), 25);
    attempt($db, 'login-email:' . $email, 10);
    $editor = query($db, 'SELECT id, password_hash FROM editors WHERE email = ?', [$email])->fetch();
    $dummy = '$2y$12$xfdFAMbiUR8RNko.OrDzY.igpgSBnFnNAqNYmX8GLqgZ45FbFrrJ6';
    if (!is_string($password) || strlen($password) > 72 || str_contains($password, "\0")
        || !password_verify($password, $editor['password_hash'] ?? $dummy) || !$editor) {
        throw new JournalInput('Check your email address and password.');
    }
    query($db, 'DELETE FROM attempts WHERE key = ?', [hash('sha256', 'login-email:' . $email)]);
    signIn((int) $editor['id']);
}

function availableInvites(PDO $db): array
{
    $path = storageFolder() . '/invites.json';
    if (!is_file($path)) {
        return [];
    }
    $invites = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
    $used = $db->query('SELECT hash FROM used_invites')->fetchAll(PDO::FETCH_COLUMN);
    return array_filter($invites, fn ($invite) => $invite['expires'] > time() && !in_array($invite['hash'], $used, true));
}

function activateEditor(PDO $db, array $available, array $form): void
{
    attempt($db, 'activation-ip:' . clientAddress(), 15);
    $code = field($form, 'code', 32, 'Setup code');
    $hash = hash('sha256', $code);
    $name = null;
    foreach ($available as $invite) {
        if (hash_equals($invite['hash'], $hash)) {
            $name = $invite['name'];
        }
    }
    if ($name === null) {
        throw new JournalInput('Check the setup code and try again.');
    }
    $email = strtolower(field($form, 'email', 254, 'Email address'));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new JournalInput('Enter a valid email address.');
    }
    $password = $form['password'] ?? '';
    if (!is_string($password) || strlen($password) < 14 || strlen($password) > 72 || str_contains($password, "\0")) {
        throw new JournalInput('Choose a password of at least 14 characters and up to 72 bytes.');
    }
    if ($password !== ($form['confirmation'] ?? null)) {
        throw new JournalInput('The two passwords need to match.');
    }
    $passwordHash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
    $id = transaction($db, function () use ($db, $hash, $email, $name, $passwordHash): int {
        if (query($db, 'INSERT OR IGNORE INTO used_invites (hash) VALUES (?)', [$hash])->rowCount() !== 1) {
            throw new JournalInput('This setup code has already been used.');
        }
        if (query($db, 'INSERT OR IGNORE INTO editors (email, name, password_hash) VALUES (?, ?, ?)',
            [$email, $name, $passwordHash])->rowCount() !== 1) {
            throw new JournalInput('An editor already uses this email address.');
        }
        return (int) $db->lastInsertId();
    });
    signIn($id);
}
