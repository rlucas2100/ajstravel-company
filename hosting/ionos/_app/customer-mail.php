<?php
declare(strict_types=1);

function customerSettings(): ?array
{
    if (PHP_SAPI === 'cli-server') {
        $origin = getenv('AJ_CUSTOMER_PREVIEW_ORIGIN');
        if ($origin === false || $origin === '') {
            return null;
        }
        if (!filter_var($origin, FILTER_VALIDATE_URL)
            || preg_match('#\Ahttp://(?:127\.0\.0\.1|localhost|\[::1\])(?::[0-9]{1,5})?/?\z#i', $origin) !== 1) {
            throw new RuntimeException('Configure a loopback HTTP origin for the customer preview.');
        }
        return ['origin' => rtrim($origin, '/'), 'privacy_url' => '', 'capture' => true];
    }

    $path = storageFolder() . '/customer-accounts.json';
    if (!is_file($path)) {
        return null;
    }
    $contents = file_get_contents($path);
    $config = is_string($contents) ? json_decode($contents, true) : null;
    $origin = customerHttpsUrl($config['origin'] ?? null);
    $privacyUrl = customerHttpsUrl($config['privacy_url'] ?? null);
    $from = $config['from'] ?? null;
    if ($origin === null || $privacyUrl === null || !customerMailAddress($from)
        || !in_array($origin['path'] ?? '', ['', '/'], true) || isset($origin['query']) || isset($origin['fragment'])) {
        throw new RuntimeException('Customer accounts require a permanent HTTPS origin, a sender and a privacy notice URL.');
    }
    return ['origin' => rtrim($config['origin'], '/'), 'privacy_url' => $config['privacy_url'], 'from' => $from, 'capture' => false];
}

function customerHttpsUrl(mixed $url): ?array
{
    if (!is_string($url) || !filter_var($url, FILTER_VALIDATE_URL)) {
        return null;
    }
    $parts = parse_url($url);
    if (!$parts || strtolower($parts['scheme'] ?? '') !== 'https' || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
        return null;
    }
    return $parts;
}

function customerMailAddress(mixed $address): bool
{
    return is_string($address) && strlen($address) <= 254 && preg_match('/[\x00-\x20\x7f]/', $address) === 0
        && filter_var($address, FILTER_VALIDATE_EMAIL) !== false;
}

function sendCustomerLink(array $settings, string $email, string $intent, string $token): void
{
    $registration = $intent === 'register';
    $subject = $registration ? 'Confirm your AJ’s Travel account' : 'Sign in to AJ’s Travel';
    $action = $registration ? 'Confirm your email to create your account.' : 'Open this link to sign in to your account.';
    $link = $settings['origin'] . AJ_BASE . 'account/confirm/?token=' . rawurlencode($token);
    sendCustomerEmail($settings, $email, $subject, "$action\n\n$link\n\nThe link expires in 30 minutes and works once.\n");
}

function sendCustomerEmail(array $settings, string $email, string $subject, string $message): void
{
    if (!customerMailAddress($email) || (!($settings['capture'] ?? false) && !customerMailAddress($settings['from'] ?? null))
        || preg_match('/[\r\n\x00]/', $subject)) {
        throw new RuntimeException('The account email could not be prepared.');
    }
    if ($settings['capture']) {
        $directory = storageFolder() . '/customer-mail-preview';
        privateDirectory($directory);
        $path = $directory . '/' . bin2hex(random_bytes(16)) . '.json';
        $outgoing = json_encode(['to' => $email, 'subject' => $subject, 'text' => $message], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        if (file_put_contents($path, $outgoing, LOCK_EX) !== strlen($outgoing)) {
            throw new RuntimeException('The preview email could not be stored.');
        }
        return;
    }
    $encodedSubject = mb_encode_mimeheader($subject, 'UTF-8');
    if (!mail($email, $encodedSubject, $message, ['From' => $settings['from'], 'Content-Type' => 'text/plain; charset=UTF-8'])) {
        throw new RuntimeException('The mail transport did not accept the account email.');
    }
}
