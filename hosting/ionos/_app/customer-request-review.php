<?php
declare(strict_types=1);

function customerRequestReview(PDO $db, array $settings, bool $submit): void
{
    $route = 'admin/booking-requests/';
    $error = '';
    if ($submit) {
        try {
            validateCsrf();
        } catch (JournalInput $issue) {
            problem('Request blocked', $issue->getMessage(), 403);
            return;
        }
        try {
            $request = reviewCustomerRequest($db, $_POST['id'] ?? null, $_POST['intent'] ?? null);
            $notice = $request['status'] === 'approved' ? 'Request approved and booked in the calendar.' : 'Request declined.';
            try {
                sendCustomerRequestUpdate($settings, $request);
            } catch (Throwable) {
                error_log('AJ booking requests: a decision email could not be sent.');
                $notice .= ' The email update could not be sent.';
            }
            $_SESSION['booking_request_notice'] = $notice;
            redirectTo($route);
        } catch (BookingInput $issue) {
            http_response_code($issue->status);
            $error = $issue->getMessage();
        }
    }

    $now = customerBookingNow();
    $requests = query($db, <<<'SQL'
        SELECT request.*, customers.email,
            (slot.kind = 'available' AND slot.revision = request.slot_revision
                AND slot.date = request.date AND slot.start_time = request.start_time AND slot.end_time = request.end_time
                AND (slot.city = '' OR slot.city = request.city)
                AND (slot.date, slot.start_time) > (?, ?)) AS can_approve
        FROM customer_booking_requests AS request
        JOIN customers ON customers.id = request.customer_id
        LEFT JOIN tour_slots AS slot ON slot.id = request.slot_id
        ORDER BY CASE WHEN request.status = 'pending' THEN 0 ELSE 1 END, request.date, request.start_time, request.id
        SQL, [$now->format('Y-m-d'), $now->format('H:i')])->fetchAll();
    $notice = $_SESSION['booking_request_notice'] ?? '';
    unset($_SESSION['booking_request_notice']);
    $statusStyles = ['approved' => 'booking', 'declined' => 'unavailable', 'pending' => 'available'];

    page('Booking requests', function () use ($route, $requests, $error, $notice, $statusStyles): void { ?>
      <section class="section wrap admin-shell booking-shell">
        <a class="text-link" href="<?= url('admin/') ?>">Back to dashboard</a>
        <header class="section-heading booking-heading">
          <div><h1>Booking requests</h1><p>Review requests for open tour slots. All times are UK local time.</p></div>
          <a class="button button-outline" href="<?= url('admin/bookings/') ?>">Tour calendar</a>
        </header>
        <?php formError($error); ?>
        <?php if ($notice !== ''): ?><p class="form-notice" role="status"><?= e($notice) ?></p><?php endif; ?>
        <?php if (!$requests): ?><p>No booking requests yet.</p><?php endif; ?>
        <ul class="booking-agenda-list" role="list">
          <?php foreach ($requests as $request):
              $status = $request['status'];
              $date = $request['date'];
              $when = dateLabel($date . 'T00:00:00Z');
              $time = $request['start_time'] . '–' . $request['end_time'];
              $guests = (int) $request['party_size'];
          ?>
            <li class="booking-panel">
              <h2><?= e($request['client_name']) ?></h2>
              <p class="break-all"><?= e($request['email']) ?></p>
              <p><time datetime="<?= e($date) ?>"><?= e($when) ?></time>, <?= e($time) ?> · <?= e($request['city']) ?> · <?= e($guests) ?> <?= $guests === 1 ? 'guest' : 'guests' ?></p>
              <p><span class="booking-status booking-status-<?= e($statusStyles[$status]) ?>"><?= $status === 'pending' ? 'Pending review' : e(ucfirst($status)) ?></span></p>
              <?php if ($status === 'pending'): ?>
                <?php if (!$request['can_approve']): ?><p>The requested time has changed or passed.</p><?php endif; ?>
                <form class="booking-actions" method="post" action="<?= url($route) ?>">
                  <?php csrfInput(); ?>
                  <input type="hidden" name="id" value="<?= e($request['id']) ?>">
                  <?php if ($request['can_approve']): ?>
                    <button class="button button-small" type="submit" name="intent" value="approve" aria-label="Approve request for <?= e($request['client_name']) ?> on <?= e($when) ?> at <?= e($request['start_time']) ?>">Approve request</button>
                  <?php endif; ?>
                  <button class="button button-small button-outline" type="submit" name="intent" value="decline" aria-label="Decline request for <?= e($request['client_name']) ?> on <?= e($when) ?> at <?= e($request['start_time']) ?>">Decline request</button>
                </form>
              <?php endif; ?>
            </li>
          <?php endforeach; ?>
        </ul>
      </section>
    <?php });
}
