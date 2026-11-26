<?php
declare(strict_types=1);

function bookingEntryName(array $item): string
{
    if (($item['client_name'] ?? '') !== '') return $item['client_name'];
    if (($item['label'] ?? '') !== '') return $item['label'];
    return $item['kind'] === 'available' ? 'Available slot' : 'Blocked time';
}

function bookingView(array $calendar): void
{
    page('Tour calendar', function () use ($calendar): void {
        $route = 'admin/bookings/';
        $date = $calendar['date'];
        $dayUrl = $route . '?date=' . $date;
        $entry = $calendar['entry'];
        $editUrl = $dayUrl . '&edit=' . ($entry['id'] ?? '');
        $form = $calendar['form'];
        $error = $calendar['error'];
        $weekdays = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
        $kinds = ['booking' => 'Booked', 'available' => 'Available', 'unavailable' => 'Unavailable'];
        ?>
        <section class="section wrap admin-shell booking-shell">
          <a class="text-link" href="<?= url('admin/') ?>">Back to dashboard</a>
          <header class="section-heading booking-heading">
            <div>
              <p class="eyebrow">Signed in as <?= e($calendar['adminName']) ?></p>
              <h1>Tour calendar</h1>
              <p>Manage private tours and availability. All times are UK local time.</p>
            </div>
            <a class="button" href="<?= $entry ? url($dayUrl) : '' ?>#booking-form">Add calendar entry</a>
          </header>

          <section class="booking-panel" aria-labelledby="booking-month" <?= $error !== '' || $entry ? 'hidden' : '' ?>>
            <div class="booking-month-heading">
              <h2 id="booking-month" tabindex="-1"><?= e($calendar['monthLabel']) ?></h2>
              <nav class="booking-month-nav" aria-label="Calendar months">
                <?php if ($calendar['previousDate']): ?>
                  <a class="button button-small button-outline" href="<?= url($route . '?date=' . $calendar['previousDate']) ?>#booking-month">Previous month</a>
                <?php endif; ?>
                <?php if ($calendar['nextDate']): ?>
                  <a class="button button-small button-outline" href="<?= url($route . '?date=' . $calendar['nextDate']) ?>#booking-month">Next month</a>
                <?php endif; ?>
                <a class="button button-small button-outline" href="<?= url($route . '?date=' . $calendar['today']) ?>#booking-agenda">Today</a>
              </nav>
            </div>
            <div class="booking-date-tools">
              <form method="get" action="<?= url($route) ?>#booking-agenda" class="booking-date-jump">
                <label for="booking-jump-date">Go to date</label>
                <input id="booking-jump-date" name="date" type="date" value="<?= e($date) ?>" required>
                <button class="button button-small button-outline" type="submit">Go</button>
              </form>
              <a class="text-link" href="#booking-agenda">Skip to day’s schedule</a>
            </div>
            <ul class="booking-key" role="list" aria-label="Calendar key">
              <?php foreach ($kinds as $kind => $kindLabel): ?>
                <li><span class="booking-status booking-status-<?= e($kind) ?>" aria-hidden="true"><?= e($kindLabel[0]) ?></span> <?= e($kindLabel) ?></li>
              <?php endforeach; ?>
            </ul>
            <table class="booking-calendar" aria-labelledby="booking-month">
              <thead><tr>
                <?php foreach ($weekdays as $weekday): ?>
                  <th scope="col"><span aria-hidden="true"><?= e(substr($weekday, 0, 3)) ?></span><span class="sr-only"><?= e($weekday) ?></span></th>
                <?php endforeach; ?>
              </tr></thead>
              <tbody>
                <?php foreach ($calendar['weeks'] as $week): ?>
                  <tr>
                    <?php foreach ($week as $day): ?>
                      <td>
                        <?php if ($day): $isToday = $day['date'] === $calendar['today']; ?>
                          <a class="booking-day" href="<?= url($route . '?date=' . $day['date']) ?>#booking-agenda" <?= $day['date'] === $date ? 'aria-current="date"' : '' ?> <?= $isToday ? 'data-today' : '' ?>>
                            <span aria-hidden="true"><?= e($day['number']) ?></span>
                            <span class="sr-only"><?= e($day['label']) ?><?= $isToday ? ', today' : '' ?><?php foreach ($kinds as $kind => $kindLabel) {
                                if (!empty($day['counts'][$kind])) echo ', ' . e($day['counts'][$kind]) . ' ' . e(strtolower($kindLabel));
                            } ?></span>
                            <span class="booking-day-status" aria-hidden="true">
                              <?php foreach ($kinds as $kind => $kindLabel): if (!empty($day['counts'][$kind])): ?>
                                <span class="booking-status booking-status-<?= e($kind) ?>"><?= e($kindLabel[0]) ?></span>
                              <?php endif; endforeach; ?>
                            </span>
                          </a>
                        <?php endif; ?>
                      </td>
                    <?php endforeach; ?>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </section>

          <div class="booking-detail-grid">
            <section class="booking-panel booking-agenda" id="booking-agenda" tabindex="-1" aria-labelledby="booking-agenda-title">
              <h2 id="booking-agenda-title"><time datetime="<?= e($date) ?>"><?= e($calendar['dateLabel']) ?></time></h2>
              <?php if ($calendar['notice'] !== ''): ?><p class="form-notice" role="status"><?= e($calendar['notice']) ?></p><?php endif; ?>
              <?php if ($error !== '' || $entry): ?><p><a class="text-link" href="<?= url($dayUrl) ?>#booking-month">Back to month view</a></p><?php endif; ?>
              <?php if (!$calendar['entries']): ?><p>No bookings or availability recorded for this day.</p><?php endif; ?>
              <ul class="booking-agenda-list" role="list">
                <?php foreach ($calendar['entries'] as $item): $name = bookingEntryName($item); ?>
                  <li class="booking-entry booking-period-<?= e($item['period']) ?>">
                    <div class="booking-entry-meta">
                      <span class="booking-period"><?= e($item['periodLabel']) ?></span>
                      <span class="booking-status booking-status-<?= e($item['kind']) ?>"><?= e($item['kindLabel']) ?></span>
                    </div>
                    <p class="booking-entry-time"><?= e($item['timeLabel']) ?></p>
                    <h3><?= e($name) ?></h3>
                    <?php if (!empty($item['city'])): ?><p><?= e($item['city']) ?><?php if ($item['kind'] === 'booking'): ?> · <?= e($item['party_size']) ?> <?= (int) $item['party_size'] === 1 ? 'guest' : 'guests' ?><?php endif; ?></p><?php endif; ?>
                    <a class="text-link booking-entry-edit" href="<?= url($dayUrl . '&edit=' . $item['id']) ?>#booking-form" aria-label="Edit entry for <?= e($name) ?>, <?= e($item['timeLabel']) ?>">Edit entry</a>
                  </li>
                <?php endforeach; ?>
              </ul>
            </section>

            <section class="form-panel booking-panel booking-form" id="booking-form" tabindex="-1" aria-labelledby="booking-form-title">
              <?php if (!empty($calendar['confirmDelete']) && $entry): ?>
                <h2 id="booking-form-title">Delete calendar entry</h2>
                <p>Remove <strong><?= e(bookingEntryName($entry)) ?></strong> from <?= e($calendar['dateLabel']) ?> at <?= e($entry['timeLabel']) ?>?</p>
                <form method="post" action="<?= url($route) ?>#booking-form">
                  <?php formError($error); csrfInput(); ?>
                  <input type="hidden" name="intent" value="delete">
                  <input type="hidden" name="id" value="<?= e($entry['id']) ?>">
                  <input type="hidden" name="revision" value="<?= e($entry['revision']) ?>">
                  <input type="hidden" name="date" value="<?= e($date) ?>">
                  <div class="booking-actions">
                    <button type="submit" class="button booking-delete">Delete entry</button>
                    <a class="text-link" href="<?= url($editUrl) ?>#booking-form">Keep entry</a>
                  </div>
                </form>
              <?php else: ?>
                <h2 id="booking-form-title"><?= $entry ? 'Edit calendar entry' : 'New calendar entry' ?></h2>
                <form method="post" action="<?= url($route) ?>#booking-form">
                  <?php formError($error); csrfInput(); ?>
                  <input type="hidden" name="intent" value="save">
                  <input type="hidden" name="id" value="<?= e($form['id']) ?>">
                  <input type="hidden" name="revision" value="<?= e($form['revision']) ?>">
                  <fieldset class="booking-kind" aria-describedby="booking-kind-help">
                    <legend>Entry type</legend>
                    <p id="booking-kind-help">To reserve an available slot for a client, edit it and choose Client booking.</p>
                    <div class="booking-kind-options">
                      <?php foreach ($kinds as $kind => $kindLabel): ?>
                        <label><input type="radio" name="kind" value="<?= e($kind) ?>" <?= $form['kind'] === $kind ? 'checked' : '' ?> required> <?= e($kind === 'booking' ? 'Client booking' : $kindLabel) ?></label>
                      <?php endforeach; ?>
                    </div>
                  </fieldset>
                  <div class="booking-form-fields">
                    <div>
                      <label for="booking-date">Date</label>
                      <input id="booking-date" name="date" type="date" value="<?= e($form['date']) ?>" required>
                    </div>
                    <div>
                      <label for="booking-city">City <span>(required for bookings)</span></label>
                      <div class="booking-select"><select id="booking-city" name="city">
                        <option value="">Choose a city</option>
                        <?php foreach ($calendar['cities'] as $city): ?><option <?= $form['city'] === $city ? 'selected' : '' ?>><?= e($city) ?></option><?php endforeach; ?>
                      </select></div>
                    </div>
                    <div>
                      <label for="booking-start">Start time</label>
                      <input id="booking-start" name="start_time" type="time" value="<?= e($form['start_time']) ?>" required>
                    </div>
                    <div>
                      <label for="booking-end">End time</label>
                      <input id="booking-end" name="end_time" type="time" value="<?= e($form['end_time']) ?>" required>
                    </div>
                  </div>
                  <fieldset class="booking-client-fields" aria-describedby="booking-client-help">
                    <legend>Client details</legend>
                    <p id="booking-client-help">Client name and guest count are required for bookings.</p>
                    <div class="booking-form-fields booking-client-grid">
                      <div>
                        <label for="booking-client">Client name</label>
                        <input id="booking-client" name="client_name" value="<?= e($form['client_name']) ?>" maxlength="100" autocomplete="off">
                      </div>
                      <div>
                        <label for="booking-party-size">Guests</label>
                        <div class="booking-select"><select id="booking-party-size" name="party_size">
                          <option value="">Choose 1 to 6</option>
                          <?php for ($size = 1; $size <= 6; $size++): ?><option <?= (int) $form['party_size'] === $size ? 'selected' : '' ?>><?= $size ?></option><?php endfor; ?>
                        </select></div>
                      </div>
                    </div>
                  </fieldset>
                  <div class="booking-slot-fields">
                    <label for="booking-label">Slot label <span>(optional)</span></label>
                    <input id="booking-label" name="label" value="<?= e($form['label']) ?>" maxlength="100">
                  </div>
                  <div class="booking-actions">
                    <button class="button" type="submit"><?= $entry ? 'Save changes' : 'Add entry' ?></button>
                    <?php if ($entry): ?>
                      <a class="text-link" href="<?= url($dayUrl) ?>#booking-agenda">Cancel editing</a>
                      <a class="text-link booking-delete-link" href="<?= url($editUrl . '&confirm=delete') ?>#booking-form">Delete entry</a>
                    <?php endif; ?>
                  </div>
                </form>
              <?php endif; ?>
            </section>
          </div>
        </section>
        <?php
    });
}
