<?php
// =====================================================================================
// Court logo, cover photo and payment screenshots
// =====================================================================================
// Each venue has venues.profile_image (circular logo) and venues.cover_image (wide cover photo),
// managed by its own Court Admin on My Court. The page crops the photo in the browser
// (assets/js/app.js) and the server checks and normalises it again here.
//
// Files are stored under random names; the database keeps only the relative path:
//   uploads/courts/<32 hex>.<jpg|png|webp>     logo / cover (public)
//   uploads/payments/<32 hex>.<jpg|png|webp>   GCash screenshots (private, see payment_proof.php)
// When no logo / cover is uploaded, assets/img/default-logo.svg / default-cover.svg are shown instead.
// =====================================================================================

const COVER_RATIO = 2.7;            // cover photo width : height (like a Facebook cover)
const LOGO_SIZE   = 600;            // stored logo: at most 600 x 600 px
const COVER_WIDTH = 1640;           // stored cover: at most 1640 px wide
const PROOF_MAX_SIDE = 2000;        // stored payment screenshot: longest side at most 2000 px

const UPLOAD_PATH_RE = '#^uploads/(courts|payments)/[a-f0-9]{32}\.(jpg|png|webp)$#';


// ---------- Showing images ----------

// URL of a venue image, or the default image when none was uploaded (or the file has gone missing).
function venue_image_url($path, $kind)
{
    if ($path
        && preg_match('#^uploads/courts/[a-f0-9]{32}\.(jpg|png|webp)$#', $path)
        && is_file(dirname(__DIR__) . '/' . $path)) {
        return BASE . '/' . $path;
    }
    return BASE . '/assets/img/' . ($kind === 'cover' ? 'default-cover.svg' : 'default-logo.svg');
}

function venue_logo($v, $class = '')
{
    $src = venue_image_url($v['profile_image'] ?? null, 'profile');
    $alt = ($v['name'] ?? 'Court') . ' logo';
    return '<img class="court-logo ' . e($class) . '" src="' . e($src) . '" alt="' . e($alt) . '" loading="lazy">';
}

function venue_cover($v, $class = '', $id = '')
{
    $src = venue_image_url($v['cover_image'] ?? null, 'cover');
    $alt = ($v['name'] ?? 'Court') . ' cover photo';
    return '<img class="court-cover ' . e($class) . '"' . ($id ? ' id="' . e($id) . '"' : '')
        . ' src="' . e($src) . '" alt="' . e($alt) . '" loading="lazy">';
}


// ---------- Saving uploads ----------

// Validates and stores ONE uploaded image.
//   $field = name of the <input type="file">
//   $kind  = 'profile' (court logo) | 'cover' (cover photo) | 'proof' (GCash payment screenshot)
// Returns null when no file was chosen, ['path' => 'uploads/...'] on success or ['error' => '...'].
// Rules: real JPG / PNG / WebP image (checked by extension AND file content), size limit per kind,
// stored under a random name, and re-saved with GD when available (removes anything hidden in the file).
// With GD the logo is cut to a square and the cover to COVER_RATIO (centre crop, in case the browser
// could not crop it), and large photos are scaled down.
function save_image_upload($field, $kind)
{
    $f = $_FILES[$field] ?? null;
    if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    $label = ['profile' => 'Court logo', 'cover' => 'Cover photo', 'proof' => 'Payment screenshot'][$kind];
    $maxMb = ['profile' => PROFILE_IMAGE_MAX_MB, 'cover' => COVER_IMAGE_MAX_MB, 'proof' => PAYMENT_PROOF_MAX_MB][$kind];
    $dir   = $kind === 'proof' ? 'uploads/payments' : 'uploads/courts';

    // ---- Upload status and size ----
    if (is_array($f['error'])) {
        return ['error' => "$label: upload one file only."];
    }
    if (in_array($f['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || $f['size'] > $maxMb * 1048576) {
        return ['error' => "$label is too large. The limit is {$maxMb} MB."];
    }
    if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
        return ['error' => "$label could not be uploaded. Please try again."];
    }

    // ---- Extension of the original name ----
    $origExt = strtolower(pathinfo((string)$f['name'], PATHINFO_EXTENSION));
    if (!in_array($origExt, ['jpg', 'jpeg', 'png', 'webp'], true)) {
        return ['error' => "$label must be a JPG, JPEG, PNG or WebP file."];
    }

    // ---- MIME type from the file content (fileinfo; getimagesize as a fallback if fileinfo is off) ----
    if (class_exists('finfo')) {
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    } else {
        $mime = (@getimagesize($f['tmp_name']))['mime'] ?? '';
    }
    $ext  = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime] ?? null;
    $info = $ext ? @getimagesize($f['tmp_name']) : false;
    if (!$ext || !$info || $info[0] < 1 || $info[1] < 1) {
        return ['error' => "$label must be a JPG, JPEG, PNG or WebP image."];
    }
    if ($info[0] > 8000 || $info[1] > 8000) {
        return ['error' => "$label is too big in pixels (8000 × 8000 maximum)."];
    }

    // ---- Folder ----
    $abs = dirname(__DIR__) . '/' . $dir;
    if (!is_dir($abs) && !mkdir($abs, 0755, true)) {
        return ['error' => 'The upload folder is missing. Ask the administrator to create ' . $dir . '.'];
    }

    // ---- Save (re-encoded with GD when available, otherwise the checked original) ----
    $name  = bin2hex(random_bytes(16)) . '.' . $ext;
    $saved = false;
    if (function_exists('imagecreatefromstring') && ($img = @imagecreatefromstring(file_get_contents($f['tmp_name'])))) {
        $img = fit_image($img, $kind, $ext);
        if ($ext === 'jpg') {
            $saved = imagejpeg($img, "$abs/$name", 88);
        } elseif ($ext === 'png') {
            $saved = imagepng($img, "$abs/$name", 6);
        } elseif (function_exists('imagewebp')) {
            $saved = imagewebp($img, "$abs/$name", 88);
        }
        imagedestroy($img);
    }
    if (!$saved && !move_uploaded_file($f['tmp_name'], "$abs/$name")) {
        return ['error' => "$label could not be saved. Check that the $dir folder is writable."];
    }

    return ['path' => "$dir/$name"];
}

// Centre-crops a logo to a square and a cover to COVER_RATIO, and scales big images down (GD).
function fit_image($img, $kind, $ext)
{
    $w = imagesx($img);
    $h = imagesy($img);

    // ---- Area of the source to keep ----
    $sx = 0;
    $sy = 0;
    $sw = $w;
    $sh = $h;
    if ($kind === 'profile' && abs($w - $h) > 1) {
        $sw = $sh = min($w, $h);
        $sx = (int)(($w - $sw) / 2);
        $sy = (int)(($h - $sh) / 2);
    } elseif ($kind === 'cover' && abs($w / $h - COVER_RATIO) > 0.02) {
        if ($w / $h > COVER_RATIO) {
            $sw = (int)round($h * COVER_RATIO);
            $sx = (int)(($w - $sw) / 2);
        } else {
            $sh = (int)round($w / COVER_RATIO);
            $sy = (int)(($h - $sh) / 2);
        }
    }

    // ---- Output size ----
    if ($kind === 'profile') {
        $scale = min(1, LOGO_SIZE / $sw);
    } elseif ($kind === 'cover') {
        $scale = min(1, COVER_WIDTH / $sw);
    } else {
        $scale = min(1, PROOF_MAX_SIDE / max($sw, $sh));
    }
    $dw = max(1, (int)round($sw * $scale));
    $dh = max(1, (int)round($sh * $scale));

    if ($sx === 0 && $sy === 0 && $dw === $w && $dh === $h) {
        if ($ext !== 'jpg') {
            imagealphablending($img, false);
            imagesavealpha($img, true);
        }
        return $img;
    }

    $out = imagecreatetruecolor($dw, $dh);
    if ($ext !== 'jpg') {
        imagealphablending($out, false);
        imagesavealpha($out, true);
        imagefill($out, 0, 0, imagecolorallocatealpha($out, 0, 0, 0, 127));
    }
    imagecopyresampled($out, $img, 0, 0, $sx, $sy, $dw, $dh, $sw, $sh);
    imagedestroy($img);

    return $out;
}

// Deletes a stored upload (only files inside uploads/courts or uploads/payments, never anything else).
function delete_upload($path)
{
    if (!$path || !preg_match(UPLOAD_PATH_RE, $path)) {
        return;
    }
    $abs = dirname(__DIR__) . '/' . $path;
    if (is_file($abs)) {
        @unlink($abs);
    }
}


// ---------- Venue logo / cover ----------

// Handles the upload / remove buttons of the logo and cover for ONE venue. Returns an error message or ''.
// Only the image that was sent changes, so replacing the cover never touches the logo and vice versa.
function update_venue_images($venueId)
{
    global $pdo;

    $v = row("SELECT profile_image, cover_image FROM venues WHERE id = ?", [$venueId]);

    foreach (['profile' => 'profile_image', 'cover' => 'cover_image'] as $kind => $col) {
        $up = save_image_upload($col, $kind);
        if (isset($up['error'])) {
            return $up['error'];
        }

        if ($up) {
            $pdo->prepare("UPDATE venues SET $col = ? WHERE id = ?")->execute([$up['path'], $venueId]);
            delete_upload($v[$col]);
        } elseif (!empty($_POST['remove_' . $col]) && $v[$col]) {
            $pdo->prepare("UPDATE venues SET $col = NULL WHERE id = ?")->execute([$venueId]);
            delete_upload($v[$col]);
        }
    }
    return '';
}

// Facebook-style profile header: wide cover photo, circular logo overlapping it, name and location.
//   $opts['editable'] = true shows the Upload / Remove buttons (Court Admin, My Court)
//   $opts['meta']     = extra HTML under the location (badges, hours…)
//   $opts['actions']  = HTML shown at the right (e.g. a Reserve button)
//   $opts['heading']  = 'h1' or 'h2' (default h2)
function venue_profile_header($v, $opts = [])
{
    $editable = !empty($opts['editable']);
    $tag      = ($opts['heading'] ?? 'h2') === 'h1' ? 'h1' : 'h2';
    $hasLogo  = !empty($v['profile_image']);
    $hasCover = !empty($v['cover_image']);
    $accept   = '.jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp';

    ob_start(); ?>
<section class="fb-profile<?= $editable ? ' editable' : '' ?>">
  <div class="fb-cover">
    <?= venue_cover($v, '', 'coverImg') ?>

    <?php if ($editable): ?>
      <div class="fb-cover-tools">
        <form method="post" enctype="multipart/form-data" class="crop-form">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="images">
          <input type="file" class="sr" name="cover_image" id="f_cover_image" accept="<?= $accept ?>"
                 data-crop="cover" data-preview="coverImg" data-max="<?= COVER_IMAGE_MAX_MB * 1048576 ?>">
          <label class="btn sm fb-btn" for="f_cover_image" tabindex="0" role="button">
            <?= icon('camera') ?><span><?= $hasCover ? 'Change Cover Photo' : 'Upload Cover Photo' ?></span>
          </label>
          <noscript><button class="btn sm"><?= icon('upload') ?>Save cover photo</button></noscript>
        </form>

        <?php if ($hasCover): ?>
          <form method="post" data-confirm="Remove the cover photo? The default image will be shown instead.">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="images">
            <input type="hidden" name="remove_cover_image" value="1">
            <button class="btn sm out fb-btn red-text"><?= icon('x') ?>Remove</button>
          </form>
        <?php endif; ?>
      </div>
    <?php endif; ?>
  </div>

  <div class="fb-bar">
    <div class="fb-logo">
      <?= str_replace('<img ', '<img id="logoImg" ', venue_logo($v, 'xl')) ?>
      <?php if ($editable): ?>
        <label class="fb-cam" for="f_profile_image" tabindex="0" role="button" title="Upload court logo">
          <?= icon('camera') ?><span class="sr">Upload court logo</span>
        </label>
      <?php endif; ?>
    </div>

    <div class="fb-title">
      <<?= $tag ?>><?= e($v['name']) ?></<?= $tag ?>>
      <p><?= icon('pin') ?><?= e($v['location']) ?></p>
      <?= $opts['meta'] ?? '' ?>
    </div>

    <div class="fb-actions">
      <?= $opts['actions'] ?? '' ?>

      <?php if ($editable): ?>
        <form method="post" enctype="multipart/form-data" class="crop-form">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="images">
          <input type="file" class="sr" name="profile_image" id="f_profile_image" accept="<?= $accept ?>"
                 data-crop="profile" data-preview="logoImg" data-max="<?= PROFILE_IMAGE_MAX_MB * 1048576 ?>">
          <label class="btn out" for="f_profile_image" tabindex="0" role="button">
            <?= icon('camera') ?><span><?= $hasLogo ? 'Change Court Logo' : 'Upload Court Logo' ?></span>
          </label>
          <noscript><button class="btn"><?= icon('upload') ?>Save logo</button></noscript>
        </form>

        <?php if ($hasLogo): ?>
          <form method="post" data-confirm="Remove the court logo? The default logo will be shown instead.">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="images">
            <input type="hidden" name="remove_profile_image" value="1">
            <button class="btn ghost"><?= icon('x') ?>Remove logo</button>
          </form>
        <?php endif; ?>
      <?php endif; ?>
    </div>
  </div>
</section>
<?php
    return ob_get_clean();
}

// The photo cropper dialog used by every <input type="file" data-crop="profile|cover"> (see assets/js/app.js).
function cropper_dialog()
{
    ob_start(); ?>
<dialog class="dlg cropper" id="cropDlg" aria-labelledby="cropTitle">
  <h2 id="cropTitle">Adjust photo</h2>
  <p class="muted" id="cropHelp">Drag the photo to reposition it and use the slider to zoom.</p>
  <div class="crop-stage" id="cropStage">
    <canvas id="cropCanvas"></canvas>
  </div>
  <div class="crop-zoom">
    <?= icon('image', 'sm') ?>
    <label class="sr" for="cropZoom">Zoom</label>
    <input type="range" id="cropZoom" min="1" max="4" step="0.01" value="1">
    <?= icon('image') ?>
  </div>
  <div class="dlg-actions">
    <button type="button" class="btn out" id="cropCancel">Cancel</button>
    <button type="button" class="btn" id="cropSave"><?= icon('check') ?>Save photo</button>
  </div>
</dialog>
<?php
    return ob_get_clean();
}
