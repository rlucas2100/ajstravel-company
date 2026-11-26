<?php
declare(strict_types=1);

function initializeCustomerStore(PDO $db): void
{
    if ($db->query("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'customers'")->fetchColumn()) {
        return;
    }
    transaction($db, fn () => $db->exec(<<<'SQL'
        CREATE TABLE IF NOT EXISTS customers (
            id INTEGER PRIMARY KEY,
            email TEXT NOT NULL UNIQUE,
            verified_at INTEGER NOT NULL
        );
        CREATE TABLE IF NOT EXISTS customer_email_links (
            token_hash TEXT PRIMARY KEY,
            email TEXT NOT NULL,
            intent TEXT NOT NULL CHECK (intent IN ('register', 'login')),
            expires_at INTEGER NOT NULL
        );
        CREATE INDEX IF NOT EXISTS customer_email_links_by_email ON customer_email_links(email);
        CREATE INDEX IF NOT EXISTS customer_email_links_by_expiry ON customer_email_links(expires_at);
        SQL));
}

function customerExists(PDO $db, string $email): bool
{
    return query($db, 'SELECT 1 FROM customers WHERE email = ?', [$email])->fetchColumn() !== false;
}

function issueCustomerLink(PDO $db, string $email, string $intent): string
{
    $token = bin2hex(random_bytes(32));
    $now = time();
    transaction($db, function () use ($db, $email, $intent, $token, $now): void {
        query($db, 'DELETE FROM customer_email_links WHERE expires_at <= ?', [$now]);
        query($db, 'INSERT INTO customer_email_links (token_hash,email,intent,expires_at) VALUES (?,?,?,?)',
            [hash('sha256', $token), $email, $intent, $now + 1800]);
    });
    return $token;
}

function pendingCustomerLink(PDO $db, mixed $token): ?array
{
    if (!is_string($token) || preg_match('/\A[a-f0-9]{64}\z/', $token) !== 1) {
        return null;
    }
    return query($db, 'SELECT email, intent FROM customer_email_links WHERE token_hash = ? AND expires_at > ?',
        [hash('sha256', $token), time()])->fetch() ?: null;
}

function consumeCustomerLink(PDO $db, string $token): ?array
{
    return transaction($db, function () use ($db, $token): ?array {
        $link = pendingCustomerLink($db, $token);
        if ($link === null) {
            return null;
        }
        $email = $link['email'];
        if ($link['intent'] === 'register') {
            query($db, 'INSERT INTO customers (email,verified_at) VALUES (?,?) ON CONFLICT(email) DO NOTHING',
                [$email, time()]);
        }
        query($db, 'DELETE FROM customer_email_links WHERE email = ?', [$email]);
        return query($db, 'SELECT id, email FROM customers WHERE email = ?', [$email])->fetch() ?: null;
    });
}
