<?php
declare(strict_types=1);

require __DIR__ . '/_app/config.php';
require __DIR__ . '/_app/storage.php';
require __DIR__ . '/_app/auth.php';
require __DIR__ . '/_app/views.php';
require __DIR__ . '/_app/media.php';

ini_set('display_errors', '0');
header("Content-Security-Policy: default-src 'self'; object-src 'none'; base-uri 'self'; frame-ancestors 'self'; form-action 'self'");
header('Referrer-Policy: same-origin');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex');
header('Cache-Control: private, no-store');

function redirectTo(string $route, int $status = 303): never
{
    header('Location: ' . AJ_BASE . ltrim($route, '/'), true, $status);
    exit;
}

function dispatch(): void
{
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
    if (!is_string($path) || !str_starts_with($path, AJ_BASE)) {
        problem('Page not found', 'The page you’re looking for could not be found.', 404);
        return;
    }
    $route = trim(substr($path, strlen(AJ_BASE)), '/');
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if (!in_array($method, ['GET', 'HEAD', 'POST'], true)) {
        header('Allow: GET, HEAD, POST');
        problem('Method not allowed', 'Open the page in your browser.', 405);
        return;
    }

    $db = journalDatabase();
    $submit = $method === 'POST';
    if ($route === 'account' || str_starts_with($route, 'account/')) {
        $settings = loadCustomerFeature($db);
        if ($settings) {
            customerRoutes($db, $route, $submit, $settings);
        } else {
            problem('Page not found', 'The page you’re looking for could not be found.', 404);
        }
        return;
    }
    $adminPage = $route === 'admin' || str_starts_with($route, 'admin/');
    $editor = null;
    if ($adminPage || isset($_COOKIE[AJ_SESSION_NAME])) {
        startEditorSession();
        $editor = activeEditor($db);
    }
    if ($adminPage) {
        editorRequest($db, $route, $editor, $submit);
        return;
    }
    if ($submit) {
        header('Allow: GET, HEAD');
        problem('Method not allowed', 'Open the page in your browser.', 405);
        return;
    }
    if (preg_match('#^media/([a-f0-9]{32})$#D', $route, $match)) {
        respondWithMedia($db, $match[1], $editor !== null, $method === 'HEAD');
        return;
    }

    $starter = json_decode(file_get_contents(__DIR__ . '/_app/starter.json'), true, flags: JSON_THROW_ON_ERROR);
    if ($route === '' || $route === 'index.php') {
        homePage([...publicPosts($db), $starter]);
        return;
    }
    if ($route === 'journal') {
        $type = $_GET['type'] ?? '';
        $filter = is_string($type) && isset(AJ_FILTERS[$type]) ? $type : '';
        journalPage([...publicPosts($db), $starter], $filter, $editor);
        return;
    }
    if ($route === 'journal/' . $starter['slug']) {
        postPage($starter);
        return;
    }
    foreach (AJ_FILTERS as $key => $label) {
        if ($route === 'journal/' . strtolower($label)) {
            redirectTo('journal/?type=' . $key, 301);
        }
    }
    if (preg_match('#^journal/([a-f0-9]{32})$#D', $route, $match) && ($post = postById($db, $match[1], true))) {
        postPage($post);
        return;
    }
    problem('Page not found', 'The page you’re looking for could not be found.', 404);
}

function editorRequest(PDO $db, string $route, ?array $editor, bool $submit): void
{
    if ($route === 'admin/login' || $route === 'admin/setup') {
        if ($editor) {
            redirectTo('admin/');
        }
        $setup = $route === 'admin/setup';
        $invites = availableInvites($db);
        if ($setup && !$invites) {
            problem('Setup code unavailable', 'Ask the website administrator for a current setup code.', 404);
            return;
        }
        $error = '';
        if ($submit) {
            try {
                validateCsrf();
                if ($setup) {
                    activateEditor($db, $invites, $_POST);
                } else {
                    authenticateEditor($db, $_POST);
                }
                redirectTo('admin/');
            } catch (JournalInput $issue) {
                http_response_code($setup ? 400 : 401);
                $error = $issue->getMessage();
            }
        }
        signInPage($setup, (bool) $invites, $error);
        return;
    }
    if (!$editor) {
        redirectTo('admin/login/');
    }
    if ($route === 'admin/logout' && $submit) {
        try {
            validateCsrf();
            signOut();
            redirectTo('journal/');
        } catch (JournalInput $issue) {
            problem('Sign-out failed', $issue->getMessage(), 400);
        }
        return;
    }
    if ($route === 'admin' && !$submit) {
        $posts = $db->query('SELECT id, title, status, created_at, published_at FROM posts ORDER BY created_at DESC, id DESC')->fetchAll();
        $messages = ['published' => 'Post published.', 'draft' => 'Draft saved.', 'unpublished' => 'Post moved back to drafts.'];
        $saved = $_GET['saved'] ?? '';
        dashboardPage($editor, $posts, is_string($saved) ? ($messages[$saved] ?? '') : '');
        return;
    }
    if ($route === 'admin/bookings') {
        bookingRequest($db, $editor, $submit);
        return;
    }
    if ($route === 'admin/booking-requests') {
        $settings = loadCustomerFeature($db);
        if ($settings) {
            require_once __DIR__ . '/_app/bookings.php';
            require_once __DIR__ . '/_app/customer-requests.php';
            require_once __DIR__ . '/_app/customer-request-review.php';
            initializeBookings($db);
            initializeCustomerRequests($db);
            customerRequestReview($db, $settings, $submit);
        } else {
            problem('Page not found', 'The page you’re looking for could not be found.', 404);
        }
        return;
    }
    if (preg_match('#^admin/posts/(new|[a-f0-9]{32})$#D', $route, $match)) {
        $post = $match[1] === 'new' ? null : postById($db, $match[1]);
        if ($post === false) {
            problem('Post not found', 'This post is unavailable.', 404);
            return;
        }
        $error = '';
        if ($submit) {
            try {
                if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > iniLimit('post_max_size')) {
                    throw new JournalInput('This upload is too large. Choose smaller files and try again.');
                }
                validateCsrf();
                $saved = writePost($db, $editor, $post, $_POST, $_FILES);
                redirectTo('admin/?saved=' . $saved);
            } catch (JournalInput $issue) {
                http_response_code(400);
                $error = $issue->getMessage();
            }
        }
        editPage($post, $error);
        return;
    }
    problem('Page not found', 'The page you’re looking for could not be found.', 404);
}

function loadCustomerFeature(PDO $db): ?array
{
    require_once __DIR__ . '/_app/customer-mail.php';
    $settings = customerSettings();
    if ($settings !== null) {
        require_once __DIR__ . '/_app/customer-store.php';
        require_once __DIR__ . '/_app/customer-view.php';
        require_once __DIR__ . '/_app/customer.php';
        initializeCustomerStore($db);
    }
    return $settings;
}

function bookingRequest(PDO $db, array $editor, bool $submit): void
{
    if ($submit) {
        if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 12 * 1024) {
            problem('Request is too large', 'Reduce the amount of data submitted and try again.', 413);
            return;
        }
        try {
            validateCsrf();
        } catch (JournalInput $issue) {
            problem('Request blocked', $issue->getMessage(), 403);
            return;
        }
    }

    require __DIR__ . '/_app/bookings.php';
    require __DIR__ . '/_app/booking-view.php';
    initializeBookings($db);
    $cities = bookingCities();
    $id = $submit ? ($_POST['id'] ?? '') : ($_GET['edit'] ?? '');
    $entry = calendarEntry($db, $id);
    if ($id !== '' && !$entry) {
        problem('Calendar entry not found', 'This entry is unavailable. Open the calendar again to see the current schedule.', 404);
        return;
    }

    $error = '';
    $submission = null;
    $date = $_GET['date'] ?? null;
    if ($submit) {
        $date = $_POST['date'] ?? null;
        try {
            $result = writeCalendarEntry($db, $entry, $_POST, $cities);
            redirectTo('admin/bookings/?date=' . $result['date'] . '&saved=' . $result['saved'] . '#booking-agenda');
        } catch (BookingInput $issue) {
            http_response_code($issue->status);
            $error = $issue->getMessage();
            $submission = ($_POST['intent'] ?? null) === 'delete' ? null : $_POST;
        }
    }

    bookingView(bookingCalendar(
        $db, $cities, $editor['name'], $entry['date'] ?? $date, $entry, $submission, $error,
        saved: $submit ? null : ($_GET['saved'] ?? null),
        confirmDelete: !$submit && $entry !== null && ($_GET['confirm'] ?? null) === 'delete',
    ));
}

try {
    dispatch();
} catch (Throwable $error) {
    error_log('AJ journal: ' . $error->getMessage());
    if (!headers_sent()) {
        problem('Something went wrong', 'Try again in a moment.', 500);
    }
}
