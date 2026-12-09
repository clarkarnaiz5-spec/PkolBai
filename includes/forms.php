<?php
// =====================================================================================
// Shared form code: reading + checking input and the form markup for
//   * venue information (Main Admin "Courts" pages)
//   * the Court Admin account
//   * opening hours
//   * the Add / Edit Court popup of court owners (My Courts and Court Settings)
//   * the individual courts table with its Edit popup
// Saving lives in includes/venues.php.
// =====================================================================================


// ---------- Small helpers for field errors ----------

// Inline message under a field, e.g. field_error($errors, 'venue_name')
function field_error($errors, $key)
{
    return isset($errors[$key]) ? '<span class="field-error" role="alert">' . icon('alert') . e($errors[$key]) . '</span>' : '';
}

// ' aria-invalid="true"' on a field that has an error
function invalid_attr($errors, $key)
{
    return isset($errors[$key]) ? ' aria-invalid="true"' : '';
}

function hour_options($selected)
{
    $o = '';
    for ($h = 0; $h < 24; $h++) {
        $o .= '<option value="' . $h . '"' . ((string)$selected === (string)$h ? ' selected' : '') . '>' . hour_label($h) . '</option>';
    }
    return $o;
}

// "6:00 AM – 5:00 PM" / "6:00 PM – 5:00 AM": the start hours that use the day / night rate
function rate_hours_text($period)
{
    return $period === 'day'
        ? hour_label(OPEN_HOUR) . ' – ' . hour_label(NIGHT_START_HOUR - 1)
        : hour_label(NIGHT_START_HOUR) . ' – ' . hour_label((OPEN_HOUR + 23) % 24);
}


// ---------- Venue (Pickleball Court): Main Admin form ----------

function venue_read_input($src)
{
    $v = [
        'name'             => trim($src['venue_name'] ?? ''),
        'location'         => trim($src['location'] ?? ''),
        'description'      => trim($src['description'] ?? ''),
        'number_of_courts' => trim((string)($src['number_of_courts'] ?? '1')),
        'day_price'        => $src['day_price'] ?? '',
        'night_price'      => $src['night_price'] ?? '',
        'status'           => $src['court_status'] ?? 'available',
    ];

    $err = '';
    if ($v['name'] === '' || mb_strlen($v['name']) > 150) {
        $err = 'Please enter the pickleball court name.';
    } elseif ($v['location'] === '' || mb_strlen($v['location']) > 255) {
        $err = 'Please enter the location.';
    } elseif (!ctype_digit($v['number_of_courts']) || $v['number_of_courts'] < 1 || $v['number_of_courts'] > 100) {
        $err = 'Number of courts must be a whole number from 1 to 100.';
    } elseif (!valid_price($v['day_price']) || !valid_price($v['night_price'])) {
        $err = 'Day and night prices must be valid amounts (0 or more).';
    } elseif (!in_array($v['status'], ['available', 'unavailable'], true)) {
        $err = 'Invalid publication status.';
    }

    $v['number_of_courts'] = (int)$v['number_of_courts'];
    return [$v, $err];
}

// $p = id prefix, so the same fields can appear twice on one page
function venue_fields($v = [], $p = 'v')
{
    $v += [
        'name' => '', 'location' => '', 'description' => '', 'number_of_courts' => 1,
        'day_price' => '', 'night_price' => '', 'status' => 'available',
    ];
    ob_start(); ?>
    <div>
      <label for="<?= $p ?>Name">Pickleball Court Name</label>
      <input name="venue_name" id="<?= $p ?>Name" required maxlength="150" placeholder="e.g. ARD" value="<?= e($v['name']) ?>">
    </div>
    <div>
      <label for="<?= $p ?>Location">Location / Complete Address</label>
      <input name="location" id="<?= $p ?>Location" required maxlength="255" placeholder="e.g. 12 Katipunan Ave, Quezon City" value="<?= e($v['location']) ?>">
    </div>
    <div>
      <label for="<?= $p ?>Courts">Number of Pickleball Courts</label>
      <input type="number" name="number_of_courts" id="<?= $p ?>Courts" min="1" max="100" required value="<?= e($v['number_of_courts']) ?>">
      <span class="hint">Each court gets its own booking schedule.</span>
    </div>
    <div>
      <label for="<?= $p ?>Day">Day Rate per hour <small class="muted"><?= rate_hours_text('day') ?></small></label>
      <input type="number" name="day_price" id="<?= $p ?>Day" min="0" max="100000" step="0.01" required value="<?= e($v['day_price']) ?>">
    </div>
    <div>
      <label for="<?= $p ?>Night">Night Rate per hour <small class="muted"><?= rate_hours_text('night') ?></small></label>
      <input type="number" name="night_price" id="<?= $p ?>Night" min="0" max="100000" step="0.01" required value="<?= e($v['night_price']) ?>">
    </div>
    <div>
      <label for="<?= $p ?>Status">Publication</label>
      <select name="court_status" id="<?= $p ?>Status">
        <option value="available" <?= $v['status'] === 'available' ? 'selected' : '' ?>>Published – players can see and book it</option>
        <option value="unavailable" <?= $v['status'] === 'unavailable' ? 'selected' : '' ?>>Unpublished – hidden from players</option>
      </select>
    </div>
    <div class="full">
      <label for="<?= $p ?>Desc">Description</label>
      <textarea name="description" id="<?= $p ?>Desc" rows="3" placeholder="Surface, parking, amenities…"><?= e($v['description']) ?></textarea>
    </div>
    <?php
    return ob_get_clean();
}


// ---------- Court Admin account ----------

function court_admin_read_input($src)
{
    $a = [
        'name'           => trim($src['admin_name'] ?? ''),
        'email'          => trim($src['admin_email'] ?? ''),
        'contact_number' => trim($src['admin_contact'] ?? ''),
    ];

    $err = '';
    if ($a['name'] === '' || mb_strlen($a['name']) > 100) {
        $err = 'Please enter the Court Admin name.';
    } elseif (!filter_var($a['email'], FILTER_VALIDATE_EMAIL) || strlen($a['email']) > 150) {
        $err = 'Please enter a valid Court Admin email.';
    } elseif (!valid_phone($a['contact_number'])) {
        $err = 'Please enter a valid Court Admin contact number.';
    }
    return [$a, $err];
}


// ---------- Opening hours ----------

// Form values of a venue's hours (open_hour, close_hour, mode = fixed | 24h, max_hours)
function hours_form_values($v)
{
    $sch = venue_schedule($v);
    return [
        'open_hour'  => $sch['open'],
        'close_hour' => $sch['is24'] ? (($sch['open'] + 12) % 24) : $sch['close'] % 24,
        'mode'       => $sch['is24'] ? '24h' : 'fixed',
        'max_hours'  => $v['max_booking_hours'] ?? '',
    ];
}

// Whole hours 0-23. A closing time earlier than the opening time means "closes the next day".
// Returns [['open_time', 'close_time', 'open_24h', 'max_booking_hours'], error].
function hours_read_input($src)
{
    $o    = (string)($src['open_hour'] ?? '');
    $c    = (string)($src['close_hour'] ?? '');
    $is24 = ($src['mode'] ?? '') === '24h';
    $max  = (string)($src['max_hours'] ?? '');
    $okHour = fn($h) => ctype_digit($h) && (int)$h >= 0 && (int)$h <= 23;

    if (!$okHour($o) || (!$is24 && !$okHour($c))) {
        return [null, 'Please choose the opening and closing time.'];
    }
    if (!$is24 && (int)$o === (int)$c) {
        return [null, 'The opening and closing time cannot be the same. Choose “Open 24 hours” instead.'];
    }
    if ($max !== '' && (!ctype_digit($max) || (int)$max < 1 || (int)$max > BOOKING_MAX_HOURS_CAP)) {
        return [null, 'Choose a maximum booking length from 1 to ' . BOOKING_MAX_HOURS_CAP . ' hours, or No limit.'];
    }
    $len = $is24 ? BOOKING_MAX_HOURS_CAP : (((int)$c - (int)$o + 24) % 24);
    if ($max !== '' && (int)$max > $len) {
        return [null, 'The maximum booking length cannot be longer than the opening hours (' . hrs($len) . ').'];
    }

    return [[
        'open_time'         => sprintf('%02d:00:00', $o),
        'close_time'        => sprintf('%02d:00:00', $is24 ? (int)$o : (int)$c),
        'open_24h'          => $is24 ? 1 : 0,
        'max_booking_hours' => $max === '' ? null : (int)$max,
    ], ''];
}

// Opening / closing time, "open 24 hours" and maximum booking length. app.js disables the closing time
// for 24-hour venues and explains overnight hours ([data-hours]).
function hours_fields($in, $p = 'h', $errors = [])
{
    $in += ['open_hour' => OPEN_HOUR, 'close_hour' => CLOSE_HOUR, 'mode' => 'fixed', 'max_hours' => ''];
    ob_start(); ?>
    <div class="grid" data-hours>
      <div class="full">
        <div class="seg" role="radiogroup" aria-label="Closing">
          <label class="seg-opt"><input type="radio" name="mode" value="fixed" <?= $in['mode'] !== '24h' ? 'checked' : '' ?>><span>Closes at a fixed time</span></label>
          <label class="seg-opt"><input type="radio" name="mode" value="24h" <?= $in['mode'] === '24h' ? 'checked' : '' ?>><span>Open 24 hours</span></label>
        </div>
      </div>
      <div>
        <label for="<?= $p ?>Open">Opening time</label>
        <select name="open_hour" id="<?= $p ?>Open"<?= invalid_attr($errors, 'hours') ?>><?= hour_options($in['open_hour']) ?></select>
      </div>
      <div>
        <label for="<?= $p ?>Close">Closing time</label>
        <select name="close_hour" id="<?= $p ?>Close"><?= hour_options($in['close_hour']) ?></select>
        <span class="hint" data-close-hint></span>
      </div>
      <div class="full">
        <label for="<?= $p ?>Max">Maximum booking length</label>
        <select name="max_hours" id="<?= $p ?>Max">
          <option value="">No limit</option>
          <?php for ($h = 1; $h <= BOOKING_MAX_HOURS_CAP; $h++): ?>
            <option value="<?= $h ?>" <?= (string)$in['max_hours'] === (string)$h ? 'selected' : '' ?>><?= hrs($h) ?></option>
          <?php endfor; ?>
        </select>
        <span class="hint">“No limit” lets players book up to the closing time (at most <?= BOOKING_MAX_HOURS_CAP ?> hours when open 24 hours).</span>
        <?= field_error($errors, 'hours') ?>
      </div>
    </div>
    <?php
    return ob_get_clean();
}


// ---------- Court owner: Add / Edit Court popup ----------

// Form values of an existing venue (for the Edit popup)
function venue_form_values($venue, $courtCount)
{
    return [
        'name'             => $venue['name'],
        'location'         => $venue['location'],
        'number_of_courts' => (int)$courtCount,
        'description'      => (string)$venue['description'],
        'day_price'        => $venue['day_price'],
        'night_price'      => $venue['night_price'],
        'status'           => $venue['status'],
        'gcash_name'       => (string)$venue['gcash_name'],
        'gcash_number'     => $venue['gcash_number'] ? gcash_format($venue['gcash_number']) : '',
    ] + hours_form_values($venue);
}

// Reads and checks the whole Add / Edit Court form. Returns [$v, $errors] where $errors maps a field
// name to its message (shown under that field, and the popup opens on the tab that has the first error).
// $v also holds the database values (open_time …, gcash_number normalised) when there are no errors.
function owner_venue_read_input($src)
{
    $v = [
        'name'             => trim((string)($src['venue_name'] ?? '')),
        'location'         => trim((string)($src['location'] ?? '')),
        'number_of_courts' => trim((string)($src['number_of_courts'] ?? '')),
        'description'      => trim((string)($src['description'] ?? '')),
        'day_price'        => trim((string)($src['day_price'] ?? '')),
        'night_price'      => trim((string)($src['night_price'] ?? '')),
        'status'           => ($src['publication'] ?? '') === 'available' ? 'available' : 'unavailable',
        'gcash_name'       => trim((string)($src['gcash_name'] ?? '')),
        'gcash_number'     => trim((string)($src['gcash_number'] ?? '')),
        'open_hour'        => $src['open_hour'] ?? '',
        'close_hour'       => $src['close_hour'] ?? '',
        'mode'             => ($src['mode'] ?? '') === '24h' ? '24h' : 'fixed',
        'max_hours'        => $src['max_hours'] ?? '',
    ];
    $errors = [];

    if ($v['name'] === '') {
        $errors['venue_name'] = 'Please enter the pickleball court name.';
    } elseif (mb_strlen($v['name']) > 150) {
        $errors['venue_name'] = 'The name is too long (150 characters max).';
    }
    if ($v['location'] === '') {
        $errors['location'] = 'Please enter the complete address.';
    } elseif (mb_strlen($v['location']) > 255) {
        $errors['location'] = 'The address is too long (255 characters max).';
    }
    if (!ctype_digit($v['number_of_courts']) || (int)$v['number_of_courts'] < 1 || (int)$v['number_of_courts'] > 100) {
        $errors['number_of_courts'] = 'Enter a whole number from 1 to 100.';
    }
    if (mb_strlen($v['description']) > 2000) {
        $errors['description'] = 'The description is too long (2000 characters max).';
    }
    if ($v['day_price'] === '' || !valid_price($v['day_price'])) {
        $errors['day_price'] = 'Enter the day rate (0 or more, up to 100,000).';
    }
    if ($v['night_price'] === '' || !valid_price($v['night_price'])) {
        $errors['night_price'] = 'Enter the night rate (0 or more, up to 100,000).';
    }

    [$hours, $hoursErr] = hours_read_input($v);
    if ($hoursErr) {
        $errors['hours'] = $hoursErr;
    }

    [$gName, $gNumber, $gErr] = gcash_read_input($v['gcash_name'], $v['gcash_number']);
    if ($gErr) {
        $errors[str_contains($gErr, 'account name') ? 'gcash_name' : 'gcash_number'] = $gErr;
    }

    if (!$errors) {
        $v = $hours + $v;
        $v['number_of_courts'] = (int)$v['number_of_courts'];
        $v['gcash_name']       = $gName;
        $v['gcash_number']     = $gNumber;
    }
    return [$v, $errors];
}

// Which popup tab holds each field (used to open the tab with the first error)
const VENUE_FORM_TABS = [
    'venue_name' => 'details', 'location' => 'details', 'number_of_courts' => 'details', 'description' => 'details',
    'profile_image' => 'photos', 'cover_image' => 'photos',
    'day_price' => 'rates', 'night_price' => 'rates', 'hours' => 'rates',
    'gcash_name' => 'payment', 'gcash_number' => 'payment',
];

// The Add New Court / Edit Court popup.
//   $id      = dialog id          $v = form values          $errors = field errors
//   $opts    = ['title', 'sub', 'venue' => existing venue row (Edit), 'open' => show on load,
//               'action' => hidden action value, 'tab' => tab to open first, 'save' => button label]
function venue_editor_modal($id, $v, $errors, $opts)
{
    $venue = $opts['venue'] ?? null;
    $p = $id . '_';
    $v += [
        'name' => '', 'location' => '', 'number_of_courts' => 1, 'description' => '',
        'day_price' => '', 'night_price' => '', 'status' => 'unavailable',
        'gcash_name' => '', 'gcash_number' => '',
    ];
    $firstTab = $opts['tab'] ?? 'details';
    foreach ($errors as $key => $_) {
        if (isset(VENUE_FORM_TABS[$key])) {
            $firstTab = VENUE_FORM_TABS[$key];
            break;
        }
    }
    $suspended = $venue && $venue['system_status'] === 'suspended';
    $accept = '.jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp';
    $filesLost = $errors && array_filter($_FILES, fn($f) => ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE);
    $tabs = ['details' => ['Details', 'info'], 'photos' => ['Photos', 'image'], 'rates' => ['Rates & Hours', 'clock'], 'payment' => ['Payment', 'wallet']];

    ob_start();
    modal_begin($id, $opts['title'], [
        'sub'  => $opts['sub'] ?? '',
        'size' => 'lg',
        'open' => !empty($opts['open']),
        'form' => 'method="post" enctype="multipart/form-data" data-validate',
    ]); ?>
      <input type="hidden" name="action" value="<?= e($opts['action']) ?>">
      <?php if ($venue): ?><input type="hidden" name="venue_id" value="<?= (int)$venue['id'] ?>"><?php endif; ?>

      <?php if ($errors): ?>
        <?= alert_html('Please fix the ' . (count($errors) === 1 ? 'highlighted field' : count($errors) . ' highlighted fields') . ' and save again.', 'error') ?>
      <?php endif; ?>

      <div class="tabs-ui" data-tabs>
        <div class="tab-list" role="tablist">
          <?php foreach ($tabs as $key => [$label, $ic]): ?>
            <?php $bad = array_filter(VENUE_FORM_TABS, fn($t, $f) => $t === $key && isset($errors[$f]), ARRAY_FILTER_USE_BOTH); ?>
            <button type="button" role="tab" data-tab="<?= $key ?>" aria-selected="<?= $key === $firstTab ? 'true' : 'false' ?>"<?= $bad ? ' class="has-error"' : '' ?>>
              <?= icon($ic) ?><span><?= e($label) ?></span>
            </button>
          <?php endforeach; ?>
        </div>

        <!-- Details -->
        <section class="tab-panel" role="tabpanel" data-panel="details"<?= $firstTab === 'details' ? '' : ' hidden' ?>>
          <div class="grid">
            <div class="full">
              <label for="<?= $p ?>name">Pickleball Court Name <span class="req">*</span></label>
              <input name="venue_name" id="<?= $p ?>name" required maxlength="150" placeholder="e.g. ARD Pickleball – North" value="<?= e($v['name']) ?>"<?= invalid_attr($errors, 'venue_name') ?>>
              <?= field_error($errors, 'venue_name') ?>
            </div>
            <div class="full">
              <label for="<?= $p ?>loc">Court Location / Complete Address <span class="req">*</span></label>
              <input name="location" id="<?= $p ?>loc" required maxlength="255" placeholder="Street, barangay, city" value="<?= e($v['location']) ?>"<?= invalid_attr($errors, 'location') ?>>
              <?= field_error($errors, 'location') ?>
            </div>
            <div>
              <label for="<?= $p ?>courts">Number of Pickleball Courts <span class="req">*</span></label>
              <input type="number" name="number_of_courts" id="<?= $p ?>courts" min="1" max="100" step="1" required value="<?= e($v['number_of_courts']) ?>"<?= invalid_attr($errors, 'number_of_courts') ?>>
              <span class="hint"><?= $venue ? 'Lowering it removes only the newest courts with no bookings.' : 'Creates Court 1, Court 2 … each with its own schedule.' ?></span>
              <?= field_error($errors, 'number_of_courts') ?>
            </div>
            <div>
              <label for="<?= $p ?>pub">Publication</label>
              <?php if ($suspended): ?>
                <input type="hidden" name="publication" value="<?= e($v['status']) ?>">
                <select id="<?= $p ?>pub" disabled><option>Suspended by the Main Admin</option></select>
              <?php else: ?>
                <select name="publication" id="<?= $p ?>pub">
                  <option value="unavailable" <?= $v['status'] !== 'available' ? 'selected' : '' ?>>Unpublished (hidden)</option>
                  <option value="available" <?= $v['status'] === 'available' ? 'selected' : '' ?>>Published (bookable)</option>
                </select>
              <?php endif; ?>
              <span class="hint">Tip: keep it unpublished until the rates and photos are ready.</span>
            </div>
            <div class="full">
              <label for="<?= $p ?>desc">Court Description</label>
              <textarea name="description" id="<?= $p ?>desc" rows="3" maxlength="2000" placeholder="Surface, lights, parking, amenities…"<?= invalid_attr($errors, 'description') ?>><?= e($v['description']) ?></textarea>
              <?= field_error($errors, 'description') ?>
            </div>
          </div>
        </section>

        <!-- Photos -->
        <section class="tab-panel" role="tabpanel" data-panel="photos"<?= $firstTab === 'photos' ? '' : ' hidden' ?>>
          <?php if ($filesLost): ?>
            <?= alert_html('Chosen photos are not kept after an error. Please choose them again.', 'warn') ?>
          <?php endif; ?>
          <div class="photo-pick">
            <div class="photo-cover">
              <span class="label">Court Cover Image</span>
              <div class="cover-frame"><?= str_replace('<img ', '<img id="' . $p . 'coverPrev" ', venue_cover($venue ?? [])) ?></div>
              <div class="photo-actions">
                <input type="file" class="sr" name="cover_image" id="<?= $p ?>cover" accept="<?= $accept ?>"
                       data-crop="cover" data-crop-submit="0" data-preview="<?= $p ?>coverPrev" data-max="<?= COVER_IMAGE_MAX_MB * 1048576 ?>">
                <label class="btn sm out" for="<?= $p ?>cover" tabindex="0" role="button"><?= icon('camera') ?>Choose cover</label>
                <?php if ($venue && $venue['cover_image']): ?>
                  <label class="check inline-check"><input type="checkbox" name="remove_cover_image" value="1"><span>Remove current cover</span></label>
                <?php endif; ?>
              </div>
              <span class="hint">Wide photo, up to <?= COVER_IMAGE_MAX_MB ?> MB (about 1640 × 608 px).</span>
              <?= field_error($errors, 'cover_image') ?>
            </div>
            <div class="photo-logo">
              <span class="label">Court Profile Image / Logo</span>
              <?= str_replace('<img ', '<img id="' . $p . 'logoPrev" ', venue_logo($venue ?? [], 'xl')) ?>
              <div class="photo-actions">
                <input type="file" class="sr" name="profile_image" id="<?= $p ?>logo" accept="<?= $accept ?>"
                       data-crop="profile" data-crop-submit="0" data-preview="<?= $p ?>logoPrev" data-max="<?= PROFILE_IMAGE_MAX_MB * 1048576 ?>">
                <label class="btn sm out" for="<?= $p ?>logo" tabindex="0" role="button"><?= icon('camera') ?>Choose logo</label>
                <?php if ($venue && $venue['profile_image']): ?>
                  <label class="check inline-check"><input type="checkbox" name="remove_profile_image" value="1"><span>Remove current logo</span></label>
                <?php endif; ?>
              </div>
              <span class="hint">Square, up to <?= PROFILE_IMAGE_MAX_MB ?> MB. Shown as a circle.</span>
              <?= field_error($errors, 'profile_image') ?>
            </div>
          </div>
        </section>

        <!-- Rates & hours -->
        <section class="tab-panel" role="tabpanel" data-panel="rates"<?= $firstTab === 'rates' ? '' : ' hidden' ?>>
          <div class="grid">
            <div>
              <label for="<?= $p ?>day">Day Rate <small class="muted">(<?= rate_hours_text('day') ?>)</small> <span class="req">*</span></label>
              <div class="money-input"><span>₱</span><input type="number" name="day_price" id="<?= $p ?>day" min="0" max="100000" step="0.01" required placeholder="0.00" value="<?= e($v['day_price']) ?>"<?= invalid_attr($errors, 'day_price') ?>><span>/hr</span></div>
              <?= field_error($errors, 'day_price') ?>
            </div>
            <div>
              <label for="<?= $p ?>night">Night Rate <small class="muted">(<?= rate_hours_text('night') ?>)</small> <span class="req">*</span></label>
              <div class="money-input"><span>₱</span><input type="number" name="night_price" id="<?= $p ?>night" min="0" max="100000" step="0.01" required placeholder="0.00" value="<?= e($v['night_price']) ?>"<?= invalid_attr($errors, 'night_price') ?>><span>/hr</span></div>
              <?= field_error($errors, 'night_price') ?>
            </div>
          </div>
          <p class="hint" style="margin:-6px 0 16px">A booking that crosses both periods is priced hour by hour. Changing rates never changes existing reservations.</p>
          <h3 class="form-sub">Opening hours</h3>
          <?= hours_fields($v, $p . 'h', $errors) ?>
        </section>

        <!-- Payment -->
        <section class="tab-panel" role="tabpanel" data-panel="payment"<?= $firstTab === 'payment' ? '' : ' hidden' ?>>
          <p class="muted" style="margin-top:0">Players of <b>this court only</b> send GCash payments to this account. Leave both fields empty to accept cash only.</p>
          <div class="grid">
            <div>
              <label for="<?= $p ?>gname">GCash Account Name</label>
              <input name="gcash_name" id="<?= $p ?>gname" maxlength="100" placeholder="e.g. Juan Dela Cruz" value="<?= e($v['gcash_name']) ?>"<?= invalid_attr($errors, 'gcash_name') ?>>
              <?= field_error($errors, 'gcash_name') ?>
            </div>
            <div>
              <label for="<?= $p ?>gnum">GCash Payment Number</label>
              <input name="gcash_number" id="<?= $p ?>gnum" maxlength="16" inputmode="tel" placeholder="09XX XXX XXXX" value="<?= e($v['gcash_number']) ?>"<?= invalid_attr($errors, 'gcash_number') ?>>
              <span class="hint">11-digit number starting with 09 (or +63 9…).</span>
              <?= field_error($errors, 'gcash_number') ?>
            </div>
          </div>
        </section>
      </div>
    <?php
    modal_finish($opts['save'] ?? 'Save Court');
    return ob_get_clean();
}


// ---------- Individual courts of a venue ----------
// (set_court_count(), update_court() and venue_courts() are in includes/venues.php)

// The table of individual courts. Each row has an Edit button that opens ONE shared popup
// (court_edit_modal) filled from the row's data-fill values. $readonly hides the buttons.
function courts_table($courts, $readonly = false)
{
    ob_start(); ?>
    <div class="tw">
      <table>
        <thead>
          <tr>
            <th>Court</th>
            <th>Status</th>
            <th class="num">Reservations</th>
            <?= $readonly ? '' : '<th class="actions-col"><span class="sr">Actions</span></th>' ?>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($courts as $c): ?>
            <tr>
              <td><span class="name-cell"><span class="court-chip"><?= icon('court') ?></span><b><?= e($c['court_name']) ?></b></span></td>
              <td><?= badge($c['status']) ?></td>
              <td class="num"><?= (int)$c['res'] ?></td>
              <?php if (!$readonly): ?>
                <td class="actions">
                  <button type="button" class="btn sm out" data-modal-open="courtEdit"
                          data-fill="<?= e(json_encode(['court_id' => (int)$c['id'], 'court_name' => $c['court_name'], 'status' => $c['status']])) ?>">
                    <?= icon('edit') ?>Edit
                  </button>
                </td>
              <?php endif; ?>
            </tr>
          <?php endforeach; ?>
          <?php if (!$courts) echo empty_row(4, 'No courts yet.'); ?>
        </tbody>
      </table>
    </div>
    <?php
    return ob_get_clean();
}

// The Edit Court popup used by courts_table(). $action = hidden "action" value, $in = values after an error.
function court_edit_modal($action, $err = '', $in = [])
{
    ob_start();
    modal_begin('courtEdit', 'Edit court', [
        'sub'  => 'Rename the court or stop new bookings on it, for example during repairs.',
        'open' => $err !== '',
        'form' => 'method="post"',
    ]); ?>
      <input type="hidden" name="action" value="<?= e($action) ?>">
      <input type="hidden" name="court_id" value="<?= (int)($in['court_id'] ?? 0) ?>">
      <?php if ($err): ?><?= alert_html($err, 'error') ?><?php endif; ?>
      <div class="grid one">
        <div>
          <label for="ceName">Court name</label>
          <input name="court_name" id="ceName" required maxlength="100" value="<?= e($in['court_name'] ?? '') ?>">
        </div>
        <div>
          <label for="ceStatus">Status</label>
          <select name="status" id="ceStatus">
            <option value="available" <?= ($in['status'] ?? '') === 'available' ? 'selected' : '' ?>>Available – players can book it</option>
            <option value="unavailable" <?= ($in['status'] ?? '') === 'unavailable' ? 'selected' : '' ?>>Unavailable – no new bookings</option>
          </select>
          <span class="hint">Existing reservations on this court are kept either way.</span>
        </div>
      </div>
    <?php
    modal_finish('Save court');
    return ob_get_clean();
}
