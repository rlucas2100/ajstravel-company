<?php
declare(strict_types=1);

function customerPage(string $screen, array $data = []): void
{
    $intent = $data['intent'] ?? 'register';
    $privacyUrl = $data['privacy_url'] ?? '';
    $error = $data['error'] ?? '';
    $title = match ($screen) {
        'register' => 'Create a customer account',
        'login' => 'Customer sign in',
        'check-email' => 'Check your email',
        'confirm' => $intent === 'login' ? 'Sign in to your account' : 'Confirm your email',
        'account' => 'Your account',
    };
    page($title, function () use ($title, $screen, $data, $intent, $privacyUrl, $error): void { ?>
      <section class="section wrap admin-shell customer-shell<?= $screen === 'account' ? '' : ' customer-sign-in' ?>">
        <?php if ($screen === 'account'): ?>
          <?php customerAccountPage($data, $privacyUrl, $error); ?>
        <?php else: ?>
          <h1><?= e($title) ?></h1>
          <?php if ($screen === 'login' || $screen === 'register'): ?>
            <p><?= $screen === 'register'
                ? 'Use an email address you can access. We’ll send a confirmation link so you can create your account and request a tour.'
                : 'Enter your email address and we’ll send you a single-use link to sign in.' ?></p>
            <form class="form-panel" method="post" action="<?= url('account/' . $screen . '/') ?>">
              <?php formError($error); csrfInput(); ?>
              <label for="customer-email">Email address</label>
              <input id="customer-email" name="email" type="email" maxlength="254" autocomplete="email" required value="<?= e($data['address'] ?? '') ?>">
              <?php if ($privacyUrl !== ''): ?><p class="customer-privacy">Read how we use your details in our <a class="text-link" href="<?= e($privacyUrl) ?>">privacy notice</a>.</p><?php endif; ?>
              <button class="button" type="submit"><?= $screen === 'register' ? 'Send confirmation link' : 'Send sign-in link' ?></button>
            </form>
            <p><a class="text-link" href="<?= url($screen === 'register' ? 'account/login/' : 'account/register/') ?>"><?= $screen === 'register' ? 'Already have an account? Sign in' : 'Create a customer account' ?></a></p>
          <?php elseif ($screen === 'check-email'): ?>
            <p>If the address can be used to <?= $intent === 'login' ? 'sign in' : 'create an account' ?>, you’ll receive a link that expires after 30 minutes. Check your junk folder if the message takes a while to arrive.</p>
            <p><a class="text-link" href="<?= url('account/' . $intent . '/') ?>">Request another link</a></p>
            <p><a class="text-link" href="<?= url($intent === 'register' ? 'account/login/' : 'account/register/') ?>"><?= $intent === 'register' ? 'Sign in to an existing account' : 'Create a customer account' ?></a></p>
          <?php elseif (!empty($data['token'])): ?>
            <p><?= $intent === 'login' ? 'Use this link to open your account.' : 'Confirm your email and open your customer account.' ?></p>
            <form class="form-panel" method="post" action="<?= url('account/confirm/') ?>">
              <?php csrfInput(); ?>
              <input type="hidden" name="token" value="<?= e($data['token']) ?>">
              <?php if ($privacyUrl !== ''): ?><p class="customer-privacy"><a class="text-link" href="<?= e($privacyUrl) ?>">Privacy notice</a></p><?php endif; ?>
              <button class="button" type="submit"><?= $intent === 'login' ? 'Sign in' : 'Confirm email and sign in' ?></button>
            </form>
          <?php else: ?>
            <p>This link has expired or has already been used. Request a fresh link to continue.</p>
            <p><a class="text-link" href="<?= url('account/login/') ?>">Request a sign-in link</a></p>
            <p><a class="text-link" href="<?= url('account/register/') ?>">Request an account confirmation link</a></p>
          <?php endif; ?>
        <?php endif; ?>
      </section>
    <?php });
}

function customerAccountPage(array $data, string $privacyUrl, string $error): void
{
    $states = ['pending' => ['Pending approval', 'available'], 'approved' => ['Approved', 'booking'], 'declined' => ['Declined', 'unavailable']];
    ?>
    <header class="section-heading">
      <div><h1>Your account</h1><p>Signed in as <?= e($data['email']) ?></p></div>
      <form method="post" action="<?= url('account/logout/') ?>">
        <?php csrfInput(); ?><button class="button button-small button-outline" type="submit">Sign out</button>
      </form>
    </header>
    <div class="customer-account-grid">
      <section class="booking-panel" aria-labelledby="customer-slots">
        <h2 id="customer-slots">Available tour slots</h2>
        <p>Choose an open slot to request a tour for up to six guests. Antony will review the request and email you his decision. All times are UK local time.</p>
        <?php formError($error); ?>
        <?php if (!$data['slots']): ?><p>No tour slots are open at the moment.</p><?php endif; ?>
        <?php foreach ($data['slots'] as $slot): customerSlotForm($slot, $data['cities']); endforeach; ?>
        <?php if ($privacyUrl !== ''): ?><p class="customer-privacy"><a class="text-link" href="<?= e($privacyUrl) ?>">Privacy notice</a></p><?php endif; ?>
      </section>
      <section class="booking-panel customer-requests" id="my-requests" tabindex="-1" aria-labelledby="customer-my-requests">
        <h2 id="customer-my-requests">My tour requests</h2>
        <?php if (!empty($data['notice'])): ?><p class="form-notice" role="status"><?= e($data['notice']) ?></p><?php endif; ?>
        <?php if (!$data['requests']): ?><p>Your tour requests will appear here.</p><?php endif; ?>
        <ul class="customer-request-list" role="list">
          <?php foreach ($data['requests'] as $request): [$label, $style] = $states[$request['status']]; ?>
            <li>
              <h3><?= e($request['city']) ?></h3>
              <p><?= customerSlotTime($request) ?> · <?= e($request['party_size']) ?> <?= (int) $request['party_size'] === 1 ? 'guest' : 'guests' ?></p>
              <p><span class="booking-status booking-status-<?= e($style) ?>"><?= e($label) ?></span></p>
            </li>
          <?php endforeach; ?>
        </ul>
      </section>
    </div>
    <?php
}

function customerSlotTime(array $slot): string
{
    return '<time datetime="' . e($slot['date']) . '">' . e(dateLabel($slot['date'] . 'T00:00:00Z')) . '</time> '
        . e($slot['start_time']) . '–' . e($slot['end_time']);
}

function customerSlotForm(array $slot, array $cities): void
{
    $id = $slot['id'];
    ?>
    <details class="customer-slot">
      <summary><strong><?= customerSlotTime($slot) ?></strong> · <?= e($slot['city'] ?: 'Choose a city') ?></summary>
      <form class="form-panel" method="post" action="<?= url('account/request/') ?>">
        <?php csrfInput(); ?>
        <input type="hidden" name="slot_id" value="<?= e($id) ?>">
        <input type="hidden" name="revision" value="<?= e($slot['revision']) ?>">
        <label for="client-<?= e($id) ?>">Name for the booking</label>
        <input id="client-<?= e($id) ?>" name="client_name" maxlength="100" autocomplete="name" required>
        <div class="customer-request-fields">
          <?php if ($slot['city'] !== ''): ?>
            <input type="hidden" name="city" value="<?= e($slot['city']) ?>">
          <?php else: ?>
            <div>
              <label for="city-<?= e($id) ?>">City</label>
              <select id="city-<?= e($id) ?>" name="city" required>
                <option value="">Choose a city</option>
                <?php foreach ($cities as $city): ?><option><?= e($city) ?></option><?php endforeach; ?>
              </select>
            </div>
          <?php endif; ?>
          <div>
            <label for="guests-<?= e($id) ?>">Number of guests</label>
            <select id="guests-<?= e($id) ?>" name="party_size" required>
              <?php foreach (range(1, 6) as $size): ?><option><?= e($size) ?></option><?php endforeach; ?>
            </select>
          </div>
        </div>
        <button class="button" type="submit">Request this tour</button>
      </form>
    </details>
    <?php
}
