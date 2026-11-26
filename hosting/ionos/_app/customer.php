<?php
declare(strict_types=1);

const AJ_CUSTOMER_SESSION = 'AJCUSTOMER';

function startCustomerSession(): void
{
    $directory = storageFolder() . '/customer-sessions';
    privateDirectory($directory);
    session_name(AJ_CUSTOMER_SESSION);
    session_save_path($directory);
    session_cache_limiter('');
    session_start([
        'use_only_cookies' => true,
        'use_strict_mode' => true,
        'cookie_path' => AJ_BASE . 'account',
        'cookie_httponly' => true,
        'cookie_samesite' => 'Lax',
        'cookie_secure' => PHP_SAPI !== 'cli-server',
        'gc_maxlifetime' => AJ_SESSION_AGE,
    ]);
}

function customerRoutes(PDO $db, string $route, bool $submit, array $settings): void
{
    header('Referrer-Policy: no-referrer');
    if ($submit && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 6144) {
        problem('Request too large', 'Reduce the amount of data submitted and try again.', 413);
        return;
    }
    startCustomerSession();
    if ($submit) {
        try {
            validateCsrf();
        } catch (JournalInput $error) {
            problem('Request blocked', $error->getMessage(), 403);
            return;
        }
    }

    $privacy = ['privacy_url' => $settings['privacy_url'] ?? ''];
    if ($route === 'account/register' || $route === 'account/login') {
        $intent = $route === 'account/register' ? 'register' : 'login';
        requestCustomerEmail($db, $settings, $intent, $submit, $privacy);
        return;
    }
    if ($route === 'account/check-email' && !$submit) {
        $intent = ($_GET['purpose'] ?? null) === 'login' ? 'login' : 'register';
        customerPage('check-email', $privacy + ['intent' => $intent]);
        return;
    }
    if ($route === 'account/confirm') {
        confirmCustomerEmail($db, $submit, $privacy);
        return;
    }

    $customer = activeCustomer($db);
    if ($route === 'account/logout' && $submit) {
        $_SESSION = [];
        session_destroy();
        setcookie(AJ_CUSTOMER_SESSION, '', [
            'expires' => 1, 'path' => AJ_BASE . 'account', 'secure' => PHP_SAPI !== 'cli-server',
            'httponly' => true, 'samesite' => 'Lax',
        ]);
        redirectTo('account/login/');
    }
    if (($route === 'account' && !$submit) || ($route === 'account/request' && $submit)) {
        if (!$customer) {
            redirectTo('account/login/');
        }
        require_once __DIR__ . '/bookings.php';
        require_once __DIR__ . '/customer-requests.php';
        initializeBookings($db);
        initializeCustomerRequests($db);
        $cities = bookingCities();
        $error = '';
        if ($submit) {
            try {
                submitCustomerRequest($db, $customer, $_POST, $cities);
                redirectTo('account/?requested=1#my-requests');
            } catch (BookingInput $issue) {
                http_response_code($issue->status);
                $error = $issue->getMessage();
            }
        }
        customerPage('account', $privacy + [
            'email' => $customer['email'], 'cities' => $cities, 'slots' => customerOpenSlots($db),
            'requests' => customerRequests($db, (int) $customer['id']), 'error' => $error,
            'notice' => ($_GET['requested'] ?? null) === '1' ? 'Request sent to Antony for review.' : '',
        ]);
        return;
    }
    problem('Page not found', 'The page you’re looking for could not be found.', 404);
}

function activeCustomer(PDO $db): ?array
{
    if (($_SESSION['customer_signed_in'] ?? 0) < time() - AJ_SESSION_AGE) {
        unset($_SESSION['customer_id'], $_SESSION['customer_signed_in']);
        return null;
    }
    $id = $_SESSION['customer_id'] ?? null;
    return $id ? query($db, 'SELECT id, email FROM customers WHERE id = ?', [$id])->fetch() ?: null : null;
}

function requestCustomerEmail(PDO $db, array $settings, string $intent, bool $submit, array $privacy): void
{
    if (!$submit) {
        customerPage($intent, $privacy);
        return;
    }
    $input = $_POST['email'] ?? '';
    $address = is_string($input) ? substr(trim($input), 0, 254) : '';
    $email = strtolower($address);
    if (!is_string($input) || strlen(trim($input)) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        http_response_code(400);
        customerPage($intent, $privacy + ['error' => 'Enter a valid email address.', 'address' => $address]);
        return;
    }
    try {
        attempt($db, 'customer-mail-ip:' . clientAddress(), 25);
        attempt($db, 'customer-mail-email:' . $email, 3);
    } catch (JournalInput $error) {
        http_response_code(429);
        customerPage($intent, $privacy + ['error' => $error->getMessage(), 'address' => $address]);
        return;
    }
    $registered = customerExists($db, $email);
    if ($registered === ($intent === 'login')) {
        $token = issueCustomerLink($db, $email, $intent);
        try {
            sendCustomerLink($settings, $email, $intent, $token);
        } catch (RuntimeException) {
            error_log('AJ customer: the mail transport could not accept an account email.');
        }
    }
    redirectTo('account/check-email/?purpose=' . $intent);
}

function confirmCustomerEmail(PDO $db, bool $submit, array $privacy): void
{
    $token = $submit ? ($_POST['token'] ?? null) : ($_GET['token'] ?? null);
    $link = pendingCustomerLink($db, $token);
    if ($submit && $link) {
        $customer = consumeCustomerLink($db, $token);
        if ($customer) {
            session_regenerate_id(true);
            $_SESSION = ['customer_id' => $customer['id'], 'customer_signed_in' => time()];
            redirectTo('account/');
        }
        $link = null;
    }
    if (!$link) {
        http_response_code(400);
    }
    customerPage('confirm', $privacy + [
        'token' => $link ? $token : '', 'intent' => $link['intent'] ?? 'register',
    ]);
}

function sendCustomerRequestUpdate(array $settings, array $request): void
{
    $approved = $request['status'] === 'approved';
    $subject = $approved ? 'Your tour request was approved' : 'An update on your tour request';
    $result = $approved ? 'Antony approved your tour request.' : 'Antony could not accept your tour request.';
    $date = (new DateTimeImmutable($request['date']))->format('l, j F Y');
    $details = "{$request['city']} on $date, {$request['start_time']} to {$request['end_time']} (UK time).";
    $account = $settings['origin'] . AJ_BASE . 'account/';
    sendCustomerEmail($settings, $request['email'], $subject, "$result\n\n$details\n\nView your requests in your account:\n$account\n");
}
