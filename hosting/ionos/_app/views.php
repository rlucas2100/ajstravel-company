<?php
declare(strict_types=1);

const AJ_FILTERS = ['article' => 'Articles', 'photo' => 'Photos', 'video' => 'Videos'];
const AJ_LABELS = ['article' => 'Article', 'photo' => 'Photo post', 'video' => 'Video'];

function e(string|int $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function url(string $route = ''): string
{
    return e(AJ_BASE . ltrim($route, '/'));
}

function dateLabel(string $date): string
{
    return (new DateTimeImmutable($date))->setTimezone(new DateTimeZone('Europe/London'))->format('j F Y');
}

function displayValue(array $form, string $key, string $fallback = ''): string
{
    return is_string($form[$key] ?? null) ? $form[$key] : $fallback;
}

function page(string $title, callable $body, bool $journal = false): void
{
    $header = $journal ? 'journal-header.html' : 'header.html';
    echo str_replace('%%PAGE_TITLE%%', e($title), file_get_contents(__DIR__ . '/' . $header));
    $body();
    echo customerFooterLink(file_get_contents(__DIR__ . '/footer.html'));
}

function customerFeatureEnabled(): bool
{
    require_once __DIR__ . '/customer-mail.php';
    try {
        return customerSettings() !== null;
    } catch (Throwable) {
        error_log('AJ customer: account configuration is invalid.');
        return false;
    }
}

function customerFooterLink(string $html): string
{
    $marker = '<!-- AJ_CUSTOMER_ACCOUNT_LINK -->';
    if (!str_contains($html, $marker) || !customerFeatureEnabled()) {
        return $html;
    }
    return str_replace($marker, '<a href="' . url('account/') . '">Customer account</a>', $html);
}

function problem(string $title, string $detail, int $status): void
{
    http_response_code($status);
    page($title, function () use ($title, $detail): void { ?>
        <section class="section wrap admin-shell">
          <h1><?= e($title) ?></h1>
          <p><?= e($detail) ?></p>
          <a class="button" href="<?= url() ?>">Back to home</a>
        </section>
        <?php
    });
}

function mediaKind(array $item): string
{
    return AJ_MEDIA_TYPES[$item['mime']][0];
}

function firstPhoto(array $post): ?array
{
    foreach ($post['media'] as $item) {
        if (mediaKind($item) === 'image') {
            return $item;
        }
    }
    return null;
}

function postKind(array $post): string
{
    foreach ($post['media'] as $item) {
        if (mediaKind($item) === 'video') {
            return 'video';
        }
    }
    return $post['media'] ? 'photo' : 'article';
}

function mediaUrl(array $item): string
{
    return url('media/' . $item['id'] . '/');
}

function postUrl(array $post): string
{
    return url('journal/' . ($post['id'] ?? $post['slug']) . '/');
}

function postCard(array $post): void
{
    $kind = postKind($post);
    $photo = firstPhoto($post);
    $cover = $post['cover'] ?? null;
    $uri = $photo ? mediaUrl($photo) : ($cover ? url($cover['url']) : null);
    $excerpt = $post['excerpt'] ?? trim(preg_replace('/\s+/u', ' ', $post['body']));
    $summary = mb_strlen($excerpt, 'UTF-8') > 161 ? rtrim(mb_substr($excerpt, 0, 161, 'UTF-8')) . '…' : $excerpt;
    ?>
    <article class="post-card">
      <a class="post-card-link" href="<?= postUrl($post) ?>">
        <?php if ($uri): ?>
          <img src="<?= $uri ?>" alt="<?= e($photo['alt'] ?? $cover['alt']) ?>" width="600" height="360" loading="lazy">
        <?php else: ?>
          <div class="post-placeholder<?= $kind === 'video' ? ' post-placeholder-video' : '' ?>" aria-hidden="true"><span><?= $kind === 'video' ? '▶' : 'AJ' ?></span></div>
        <?php endif; ?>
        <div class="post-card-copy">
          <p class="eyebrow"><?= e(AJ_LABELS[$kind]) ?></p>
          <h3><?= e($post['title']) ?></h3>
          <?php if ($summary !== ''): ?><p><?= e($summary) ?></p><?php endif; ?>
        </div>
      </a>
    </article>
    <?php
}

function homePage(array $posts): void
{
    ob_start();
    foreach (array_slice($posts, 0, 2) as $post) {
        postCard($post);
    }
    $cards = ob_get_clean();
    echo customerFooterLink(str_replace('<!-- AJ_JOURNAL_CARDS -->', $cards, file_get_contents(__DIR__ . '/home.html')));
}

function journalPage(array $posts, string $filter, ?array $editor): void
{
    $posts = array_filter($posts, fn ($post) => match ($filter) {
        'photo' => firstPhoto($post) !== null,
        'video', 'article' => postKind($post) === $filter,
        default => true,
    });
    page('Travel journal', function () use ($posts, $filter, $editor): void { ?>
        <section class="inner-intro section journal-intro">
          <div class="wrap">
            <p class="eyebrow">AJ’s travel journal</p>
            <h1>Notes from the road</h1>
            <p>Accessible travel tips, photos and videos from AJ’s Travel &amp; Developmental Services.</p>
          </div>
        </section>
        <section class="wrap section journal-section">
          <div class="journal-toolbar">
            <nav class="filters" aria-label="Filter journal">
              <a href="<?= url('journal/') ?>" <?= $filter === '' ? 'aria-current="page"' : '' ?>>All posts</a>
              <?php foreach (AJ_FILTERS as $key => $label): ?>
                <a href="<?= url('journal/?type=' . $key) ?>" <?= $filter === $key ? 'aria-current="page"' : '' ?>><?= e($label) ?></a>
              <?php endforeach; ?>
            </nav>
            <?php if ($editor): ?>
              <a class="button button-small" href="<?= url('admin/posts/new/') ?>">Upload or write a post</a>
            <?php else: ?>
              <a class="button button-small button-outline" href="<?= url('admin/login/') ?>">Editor sign in</a>
            <?php endif; ?>
          </div>
          <?php if ($posts): ?>
            <div class="journal-grid"><?php foreach ($posts as $post) postCard($post); ?></div>
          <?php else: ?>
            <div class="empty"><h2>No <?= e(strtolower(AJ_FILTERS[$filter])) ?> yet</h2><a class="text-link" href="<?= url('journal/') ?>">Browse all posts</a></div>
          <?php endif; ?>
        </section>
        <?php
    }, true);
}

function postPage(array $post): void
{
    page($post['title'], function () use ($post): void { ?>
        <article class="section wrap post">
          <a class="text-link" href="<?= url('journal/') ?>">Back to the journal</a>
          <header>
            <p class="eyebrow"><?= e(AJ_LABELS[postKind($post)]) ?></p>
            <h1><?= e($post['title']) ?></h1>
            <?php if ($post['published_at'] ?? null): ?>
              <p class="post-meta">By <?= e($post['author']) ?> <span aria-hidden="true">·</span> <time datetime="<?= e($post['published_at']) ?>"><?= e(dateLabel($post['published_at'])) ?></time></p>
            <?php endif; ?>
          </header>
          <?php if ($cover = $post['cover'] ?? null): ?>
            <img class="post-hero" src="<?= url($cover['url']) ?>" alt="<?= e($cover['alt']) ?>" width="1000" height="750">
          <?php endif; ?>
          <?php if ($post['body'] !== ''): ?><div class="post-body"><?= e($post['body']) ?></div><?php endif; ?>
          <?php foreach ($post['media'] as $item): ?>
            <figure class="post-media">
              <?php if (mediaKind($item) === 'video'): ?>
                <video controls playsinline preload="metadata" aria-label="<?= e($item['title'] ?: $post['title']) ?>"><source src="<?= mediaUrl($item) ?>" type="<?= e($item['mime']) ?>"><a href="<?= mediaUrl($item) ?>">Download video</a></video>
              <?php else: ?>
                <img src="<?= mediaUrl($item) ?>" alt="<?= e($item['alt']) ?>" loading="lazy">
              <?php endif; ?>
              <?php if ($item['title'] !== '' || $item['caption'] !== ''): ?>
                <figcaption>
                  <?php if ($item['title'] !== ''): ?><strong><?= e($item['title']) ?></strong><?php endif; ?>
                  <?php if ($item['caption'] !== ''): ?><p><?= e($item['caption']) ?></p><?php endif; ?>
                </figcaption>
              <?php endif; ?>
            </figure>
          <?php endforeach; ?>
        </article>
        <?php
    }, true);
}

function csrfInput(): void
{
    ?><input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>"><?php
}

function formError(string $error): void
{
    if ($error !== '') {
        ?><p class="form-error" role="alert"><?= e($error) ?></p><?php
    }
}

function signInPage(bool $setup, bool $canActivate, string $error = ''): void
{
    $title = $setup ? 'Activate editor account' : 'Editor sign in';
    page($title, function () use ($setup, $canActivate, $error, $title): void { ?>
        <section class="section wrap admin-shell login-shell">
          <p class="eyebrow">Journal dashboard</p>
          <h1><?= e($title) ?></h1>
          <form class="form-panel" method="post" action="<?= url($setup ? 'admin/setup/' : 'admin/login/') ?>">
            <?php formError($error); csrfInput(); ?>
            <?php if ($setup): ?>
              <label for="code">One-time setup code</label>
              <input id="code" name="code" maxlength="32" autocomplete="off" required>
            <?php endif; ?>
            <label for="email">Email address</label>
            <input id="email" name="email" type="email" autocomplete="username" value="<?= e(displayValue($_POST, 'email')) ?>" maxlength="254" required>
            <label for="password">Password<?= $setup ? ' (at least 14 characters)' : '' ?></label>
            <input id="password" name="password" type="password" autocomplete="<?= $setup ? 'new-password' : 'current-password' ?>" <?= $setup ? 'minlength="14"' : '' ?> maxlength="72" required>
            <?php if ($setup): ?>
              <label for="confirmation">Confirm password</label>
              <input id="confirmation" name="confirmation" type="password" autocomplete="new-password" minlength="14" maxlength="72" required>
            <?php endif; ?>
            <button class="button" type="submit"><?= e($setup ? 'Activate account' : 'Sign in') ?></button>
          </form>
          <?php if ($setup || $canActivate): ?>
            <p><a class="text-link" href="<?= url($setup ? 'admin/login/' : 'admin/setup/') ?>"><?= e($setup ? 'Back to sign in' : 'Activate with a setup code') ?></a></p>
          <?php endif; ?>
        </section>
        <?php
    });
}

function dashboardPage(array $editor, array $posts, string $notice): void
{
    page('Journal dashboard', function () use ($editor, $posts, $notice): void { ?>
        <section class="section wrap admin-shell">
          <div class="section-heading">
            <div><p class="eyebrow">Signed in as <?= e($editor['name']) ?></p><h1>Journal dashboard</h1></div>
            <form method="post" action="<?= url('admin/logout/') ?>">
              <?php csrfInput(); ?><button class="button button-small dashboard-action dashboard-action-sign-out" type="submit">Sign out</button>
            </form>
          </div>
          <nav class="dashboard-actions" aria-label="Dashboard actions">
            <a class="button dashboard-action dashboard-action-calendar" href="<?= url('admin/bookings/') ?>"><span class="dashboard-calendar-icon" aria-hidden="true"></span>Tour calendar</a>
            <?php if (customerFeatureEnabled()): ?><a class="button button-outline" href="<?= url('admin/booking-requests/') ?>">Booking requests</a><?php endif; ?>
            <a class="button dashboard-action dashboard-action-post" href="<?= url('admin/posts/new/') ?>">Upload or write a post</a>
            <a class="button dashboard-action dashboard-action-journal" href="<?= url('journal/') ?>">View public journal</a>
          </nav>
          <?php if ($notice !== ''): ?><p class="form-notice" role="status"><?= e($notice) ?></p><?php endif; ?>
          <div class="manage-list">
            <h2>Your posts</h2>
            <?php if (!$posts): ?><p>Start with a photo, a video or a travel tip.</p><?php endif; ?>
            <?php foreach ($posts as $post): ?>
              <article class="manage-row">
                <div><h3><?= e($post['title']) ?></h3><p><?= $post['status'] === 'published' ? 'Published' : 'Draft' ?> · <?= e(dateLabel($post['published_at'] ?? $post['created_at'])) ?></p></div>
                <a class="text-link" href="<?= url('admin/posts/' . $post['id'] . '/') ?>" aria-label="Edit <?= e($post['title']) ?>">Edit post</a>
              </article>
            <?php endforeach; ?>
          </div>
        </section>
        <script src="<?= url('admin-actions.js') ?>" defer></script>
        <?php
    });
}

function attachmentInputs(string $key, array $item = []): void
{
    ?>
    <label for="title_<?= e($key) ?>">Media title <span>(optional)</span></label>
    <input id="title_<?= e($key) ?>" name="title_<?= e($key) ?>" maxlength="120" value="<?= e(displayValue($_POST, 'title_' . $key, $item['title'] ?? '')) ?>">
    <label for="caption_<?= e($key) ?>">Caption <span>(optional)</span></label>
    <textarea id="caption_<?= e($key) ?>" name="caption_<?= e($key) ?>" maxlength="600" rows="2"><?= e(displayValue($_POST, 'caption_' . $key, $item['caption'] ?? '')) ?></textarea>
    <?php if (!$item || mediaKind($item) === 'image'): ?>
      <label for="alt_<?= e($key) ?>">Image description <span>(required for photos)</span></label>
      <input id="alt_<?= e($key) ?>" name="alt_<?= e($key) ?>" maxlength="240" value="<?= e(displayValue($_POST, 'alt_' . $key, $item['alt'] ?? '')) ?>" placeholder="Describe what the photo shows">
    <?php endif;
}

function editPage(?array $post, string $error = ''): void
{
    $title = $post ? 'Edit post' : 'Create a post';
    $route = 'admin/posts/' . ($post['id'] ?? 'new') . '/';
    $published = ($post['status'] ?? '') === 'published';
    $combined = (int) floor(totalUploadLimit() / AJ_MIB);
    $videoMax = (int) floor(min(totalUploadLimit(), iniLimit('upload_max_filesize')) / AJ_MIB);
    page($title, function () use ($post, $error, $title, $route, $published, $combined, $videoMax): void { ?>
        <section class="section wrap admin-shell editor-shell">
          <a class="text-link" href="<?= url('admin/') ?>">Back to dashboard</a>
          <h1><?= e($title) ?></h1>
          <form class="form-panel edit-form" method="post" enctype="multipart/form-data" action="<?= url($route) ?>">
            <?php formError($error); csrfInput(); ?>
            <input type="hidden" name="revision" value="<?= e(displayValue($_POST, 'revision', (string) ($post['revision'] ?? 0))) ?>">
            <label for="title">Post title</label>
            <input id="title" name="title" maxlength="140" value="<?= e(displayValue($_POST, 'title', $post['title'] ?? '')) ?>" required>
            <label for="body">Post text <span>(optional with media)</span></label>
            <textarea id="body" name="body" rows="7" maxlength="18000"><?= e(displayValue($_POST, 'body', $post['body'] ?? '')) ?></textarea>
            <fieldset class="media-fields">
              <legend>Photos and videos</legend>
              <p id="upload-help">Add up to six files per post, up to <?= $combined ?> MB of new uploads per save. Photos can be JPEG, PNG or WebP (12 MB each). Videos can be MP4 or WebM (<?= $videoMax ?> MB each).</p>
              <?php foreach ($post['media'] ?? [] as $item): ?>
                <details class="media-slot">
                  <summary><?= e($item['title'] ?: (mediaKind($item) === 'image' ? 'Attached photo' : 'Attached video')) ?></summary>
                  <?php if (mediaKind($item) === 'image'): ?>
                    <img class="edit-thumbnail" src="<?= mediaUrl($item) ?>" alt="<?= e($item['alt']) ?>">
                  <?php else: ?>
                    <video class="edit-thumbnail" src="<?= mediaUrl($item) ?>" controls preload="none" aria-label="<?= e($item['title'] ?: 'Attached video') ?>"></video>
                  <?php endif; ?>
                  <?php attachmentInputs($item['id'], $item); ?>
                  <label class="checkbox"><input type="checkbox" name="remove_<?= e($item['id']) ?>" value="yes" <?= ($_POST['remove_' . $item['id']] ?? '') === 'yes' ? 'checked' : '' ?>> Remove this file when saving</label>
                </details>
              <?php endforeach; ?>
              <?php for ($index = 1; $index <= AJ_MAX_ATTACHMENTS; $index++): $key = 'file_' . $index; ?>
                <details class="media-slot" data-upload-slot <?= $index === 1 && empty($post['media']) ? 'open' : '' ?>>
                  <summary><?= $index === 1 ? 'Add a photo or video' : 'Add another photo or video' ?></summary>
                  <label for="<?= e($key) ?>">Choose a file</label>
                  <input id="<?= e($key) ?>" name="<?= e($key) ?>" type="file" accept="image/jpeg,image/png,image/webp,video/mp4,video/webm" aria-describedby="upload-help">
                  <?php attachmentInputs($key); ?>
                </details>
              <?php endfor; ?>
              <button class="button button-outline button-small" data-add-upload type="button" hidden>Add another file</button>
            </fieldset>
            <div class="flex flex-wrap gap-3">
              <button class="button" type="submit" name="intent" value="published"><?= $published ? 'Update published post' : 'Publish post' ?></button>
              <button class="button button-outline" type="submit" name="intent" value="draft"><?= $published ? 'Move to drafts' : 'Save draft' ?></button>
            </div>
            <p class="upload-status" data-upload-status role="status"></p>
          </form>
        </section>
        <script src="<?= url('editor.js') ?>" defer></script>
        <?php
    });
}
