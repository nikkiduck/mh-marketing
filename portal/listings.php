<?php
/**
 * portal/listings.php: MY LISTINGS (Nikki, 2026-12-21: "all the agent's MLS
 * and Pocket Listings plus the option to add a Pocket Listing"). First in the
 * Listings menu.
 *
 * The MLS listings are the ones the profile shows (portal_listings(): the Hot
 * Sheet feed copy, by MLS identity, else by name). The pocket listings are the
 * `pocket_listings` rows of the account and its teams
 * (sql/pocket_listings_v1.sql). Until today only an admin could enter one, on
 * the agent page; here the agent adds and changes their own. Never the admin's
 * notes: this page neither shows nor writes that column. Nothing public reads
 * the table.
 *
 *   GET             both lists
 *   GET  ?add=1     with the form for a new pocket listing
 *   GET  ?edit=ID   with the form filled with that one
 *   POST action=pocket_save   id = 0 adds, else changes one of theirs
 *
 * A row may be changed when its intake_id is one of the context's ids; a new
 * one is saved for the person, or for one of their teams ("For"). Marked Sold
 * or Withdrawn, it leaves this page and stays on the admin agent page.
 */
require_once __DIR__ . '/../inc/portal.php';
require_once __DIR__ . '/../inc/creatives.php';

$ctx  = portal_context($conn);
$self = fn(array $q = []): string => portal_url($ctx, '/portal/listings.php', $q);
$has_pocket = mk_table_exists($conn, 'pocket_listings');
$in   = implode(',', array_map('intval', $ctx['ids']));   // from the context, never the request
$statuses = ['available' => 'Available', 'under_contract' => 'Under Contract', 'sold' => 'Sold', 'withdrawn' => 'Withdrawn'];

/** One of their pocket listings by id, any status, or null. */
$pl_own = function (int $pid) use ($conn, $in, $has_pocket): ?array {
    if (!$has_pocket || $pid <= 0) return null;
    $st = $conn->prepare("SELECT * FROM pocket_listings WHERE id = ? AND intake_id IN ({$in}) LIMIT 1");
    $st->bind_param('i', $pid); $st->execute();
    $row = $st->get_result()->fetch_assoc(); $st->close();
    return $row ?: null;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $pid  = (int)($_POST['id'] ?? 0);
    $back = $pid > 0 ? ['edit' => $pid] : ['add' => 1];
    $fail = function (string $why) use ($self, $back): never {
        $_SESSION['pt_pl_flash'] = ['err', $why];
        $_SESSION['pt_pl_draft'] = array_intersect_key($_POST, array_flip(['for', 'address', 'city', 'list_price', 'beds', 'baths', 'sqft', 'status', 'is_rental']));
        header('Location: ' . $self($back) . '#form'); exit;
    };
    if (!portal_csrf_ok()) $fail('That page had been open too long. Please try again.');
    if (!$has_pocket || ($_POST['action'] ?? '') !== 'pocket_save') { header('Location: ' . $self()); exit; }

    $own = $pid > 0 ? $pl_own($pid) : null;
    if ($pid > 0 && !$own) { $_SESSION['pt_pl_flash'] = ['err', 'That pocket listing could not be found.']; header('Location: ' . $self()); exit; }

    $address = mb_substr(trim((string)($_POST['address'] ?? '')), 0, 255);
    if ($address === '') $fail('A pocket listing needs an address.');
    $city   = mb_substr(trim((string)($_POST['city'] ?? '')), 0, 100);
    $num    = function (string $k): ?string { $v = str_replace([',', '$', ' '], '', trim((string)($_POST[$k] ?? ''))); return $v === '' || !is_numeric($v) || (float)$v < 0 ? null : $v; };
    $price  = $num('list_price'); $beds = $num('beds'); $baths = $num('baths'); $sqft = $num('sqft');
    $rental = !empty($_POST['is_rental']) ? 1 : 0;
    $allowed = $own ? array_keys($statuses) : ['available', 'under_contract'];
    $status = in_array($_POST['status'] ?? '', $allowed, true) ? (string)$_POST['status'] : ($own['status'] ?? 'available');
    // For: the person's own account, or one of their teams. Only on a new one; never an id the context did not list.
    $for = (int)$ctx['acct']['id'];
    foreach ($ctx['scopes'] as $sc) if ((int)$sc['id'] === (int)($_POST['for'] ?? 0)) $for = (int)$sc['id'];

    // The photo is optional and stored like a creative (inc/creatives.php); a PDF is not a photo.
    $photo = mk_store_creative('photo');
    if ($photo && isset($photo['error'])) $fail($photo['error']);
    if ($photo && strtolower(pathinfo($photo['file'], PATHINFO_EXTENSION)) === 'pdf') {
        mk_delete_creative_files($photo['file'], $photo['thumb']);
        $fail('The photo must be a JPG, PNG or GIF.');
    }
    $pf = $photo['file'] ?? null; $po = $photo['orig'] ?? null; $pt = $photo['thumb'] ?? null; $pu = $photo ? date('Y-m-d H:i:s') : null;

    if (!$own) {
        $s = $conn->prepare("INSERT INTO pocket_listings (intake_id, address, city, list_price, beds, baths, sqft, is_rental, status, photo_file, photo_orig_name, photo_thumb, photo_uploaded_at)
                             VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)");
        // 13 placeholders: i s s s s s s i s s s s s
        $s->bind_param('issssssisssss', $for, $address, $city, $price, $beds, $baths, $sqft, $rental, $status, $pf, $po, $pt, $pu);
        $s->execute(); $s->close();
        $pid = (int)$conn->insert_id;
        $_SESSION['pt_pl_flash'] = ['ok', $address . ' is added to your pocket listings.'];
    } else {
        $sql   = "UPDATE pocket_listings SET address=?, city=?, list_price=?, beds=?, baths=?, sqft=?, is_rental=?, status=?";
        $types = 'ssssssis'; $vals = [$address, $city, $price, $beds, $baths, $sqft, $rental, $status];
        if ($photo || !empty($_POST['remove_photo'])) {   // a new photo replaces the old file; "remove" clears it
            mk_delete_creative_files($own['photo_file'], $own['photo_thumb']);
            $sql .= ", photo_file=?, photo_orig_name=?, photo_thumb=?, photo_uploaded_at=?";
            $types .= 'ssss'; array_push($vals, $pf, $po, $pt, $pu);
        }
        $sql .= " WHERE id=? AND intake_id IN ({$in})"; $types .= 'i'; $vals[] = $pid;
        $s = $conn->prepare($sql);
        $s->bind_param($types, ...$vals); $s->execute(); $s->close();
        $gone = in_array($status, ['sold', 'withdrawn'], true);
        $_SESSION['pt_pl_flash'] = ['ok', $gone ? $address . ' is marked ' . strtolower($statuses[$status]) . ' and is off this page.' : $address . ' is saved.'];
        if ($gone) { header('Location: ' . $self() . '#pocket'); exit; }
    }
    unset($_SESSION['pt_pl_draft']);
    header('Location: ' . $self() . '#pocket-' . $pid); exit;
}

$flash = $_SESSION['pt_pl_flash'] ?? null;
$draft = (array)($_SESSION['pt_pl_draft'] ?? []);
unset($_SESSION['pt_pl_flash'], $_SESSION['pt_pl_draft']);

$listings = portal_listings($conn, $ctx);
$pocket   = portal_pocket_listings($conn, $ctx);
$edit     = isset($_GET['edit']) ? $pl_own((int)$_GET['edit']) : null;
$adding   = $has_pocket && !$edit && isset($_GET['add']);
$kit      = kit_open();
$conn->close();
// ── Nothing below this line may touch the database. ─────────────────────────

$form = $edit ?: ($adding ? [] : null);
if ($form !== null) $form = $draft + $form;   // what was typed, after a refused save
$price = fn($v) => $v !== null && (float)$v > 0 ? '$' . number_format((float)$v) : '';
$n     = fn(string $k): string => isset($form[$k]) && $form[$k] !== '' && $form[$k] !== null && is_numeric($form[$k]) ? (string)(0 + $form[$k]) : '';
$teams = array_values(array_filter($ctx['scopes'], fn($s) => $s['team']));
$whose = [];   // a team's pocket listing says whose it is, for a person with a team
foreach ($teams as $t) $whose[(int)$t['id']] = (string)$t['name'];

portal_header($ctx, 'My Listings', 'mylistings');
?>
  <h1 class="pt-h1">My Listings</h1>
  <?php if ($flash): ?><div class="pt-flash <?= $flash[0] === 'ok' ? 'ok' : 'err' ?>"><?= ph($flash[1]) ?></div><?php endif; ?>

  <section class="pt-section pl-section" id="mls">
    <h2 class="pt-h2">MLS Listings</h2>
    <?php if (!$listings): ?>
      <div class="pt-card"><p class="pt-card-sub">We do not see any live listings under your name in the MLS right now. If that is wrong, email <a href="mailto:<?= PORTAL_MARKETING_EMAIL ?>"><?= PORTAL_MARKETING_EMAIL ?></a>.</p></div>
    <?php else: ?>
      <div class="pt-lgrid">
        <?php foreach ($listings as $l):
          $lst   = (string)$l['status'];
          $lstat = $lst === 'Pending' || $lst === 'Active Under Contract' ? 'pending' : 'active';
          $llab  = ($lst === 'Active Under Contract' ? 'Under Contract' : $lst) . ((int)$l['is_rental'] ? ' · For Rent' : '');
          $u = trim((string)($l['url'] ?? ''));
        ?>
        <div class="pt-lcard">
          <?php if (trim((string)$l['primary_photo']) !== ''): ?>
            <img class="pt-lphoto" src="<?= ph($l['primary_photo']) ?>" alt="" loading="lazy">
          <?php else: ?>
            <div class="pt-lphoto"></div>
          <?php endif; ?>
          <div class="pt-lbody">
            <div class="pt-lstatus <?= $lstat ?>"><?= ph($llab) ?></div>
            <div class="pt-laddr"><?= ph($l['address']) ?></div>
            <?php if (trim((string)$l['city']) !== ''): ?><div class="pt-lcity"><?= ph(trim((string)$l['city'])) ?>, CO</div><?php endif; ?>
            <?php if ($price($l['list_price']) !== ''): ?><div class="pt-lprice"><?= ph($price($l['list_price'])) ?></div><?php endif; ?>
            <div class="pl-links">
              <?php if ($kit): ?><a class="pt-llink" href="<?= ph(portal_url($ctx, '/portal/kit.php', ['l' => $l['market'] . '|' . $l['listing_key']])) ?>">Listing Kit ›</a><?php endif; ?>
              <?php if ($u !== ''): ?><a class="pt-llink" href="<?= ph($u) ?>" target="_blank" rel="noopener">View on the website ↗</a><?php endif; ?>
            </div>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>

  <?php if ($has_pocket): ?>
  <section class="pt-section pl-section" id="pocket">
    <div class="pl-head">
      <h2 class="pt-h2">Pocket Listings</h2>
      <?php if ($form === null): ?><a class="pt-btn main pl-btn" href="<?= ph($self(['add' => 1])) ?>#form">Add a Pocket Listing</a><?php endif; ?>
    </div>
    <p class="pt-card-sub">Your listings that are not on the MLS. They are never shown on the website.</p>

    <?php if ($form !== null): ?>
    <form method="post" enctype="multipart/form-data" class="pt-card pl-form" id="form" action="<?= ph($self()) ?>">
      <input type="hidden" name="csrf_token" value="<?= ph($_SESSION['csrf_token']) ?>">
      <input type="hidden" name="action" value="pocket_save">
      <input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
      <h3 class="pl-form-h"><?= $edit ? 'Edit Pocket Listing' : 'New Pocket Listing' ?></h3>
      <?php if (!$edit && $teams): ?>
      <label class="pl-f pl-w2">For
        <select name="for">
          <option value="<?= (int)$ctx['acct']['id'] ?>">Me</option>
          <?php foreach ($teams as $t): ?><option value="<?= (int)$t['id'] ?>" <?= (int)($form['for'] ?? 0) === (int)$t['id'] ? 'selected' : '' ?>><?= ph($t['name']) ?></option><?php endforeach; ?>
        </select>
      </label>
      <?php endif; ?>
      <div class="pl-grid">
        <label class="pl-f pl-w4">Address <input type="text" name="address" required maxlength="255" value="<?= ph($form['address'] ?? '') ?>"></label>
        <label class="pl-f pl-w2">City <input type="text" name="city" maxlength="100" value="<?= ph($form['city'] ?? '') ?>"></label>
        <label class="pl-f pl-w2">Price <input type="text" name="list_price" inputmode="numeric" value="<?= $n('list_price') ?>"></label>
        <label class="pl-f">Beds <input type="text" name="beds" inputmode="decimal" value="<?= $n('beds') ?>"></label>
        <label class="pl-f">Baths <input type="text" name="baths" inputmode="decimal" value="<?= $n('baths') ?>"></label>
        <label class="pl-f">Sq ft <input type="text" name="sqft" inputmode="numeric" value="<?= $n('sqft') ?>"></label>
        <label class="pl-f pl-w2">Status
          <select name="status">
            <?php foreach ($statuses as $sv => $sl): if (!$edit && !in_array($sv, ['available', 'under_contract'], true)) continue; ?>
            <option value="<?= $sv ?>" <?= ($form['status'] ?? 'available') === $sv ? 'selected' : '' ?>><?= $sl ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label class="pl-tick"><input type="checkbox" name="is_rental" value="1" <?= !empty($form['is_rental']) ? 'checked' : '' ?>> For rent</label>
      </div>
      <div class="pl-photo">
        <?php if (!empty($edit['photo_file'])): ?>
          <img src="<?= ph(portal_url($ctx, '/portal/asset.php', ['pocket' => (int)$edit['id']] + (!empty($edit['photo_thumb']) ? ['thumb' => 1] : []))) ?>" alt="">
        <?php endif; ?>
        <div>
          <label class="pl-f"><?= !empty($edit['photo_file']) ? 'Replace photo' : 'Photo' ?>
            <input type="file" name="photo" accept="image/jpeg,image/png,image/gif"></label>
          <?php if (!empty($edit['photo_file'])): ?><label class="pl-tick"><input type="checkbox" name="remove_photo" value="1"> Remove photo</label><?php endif; ?>
        </div>
      </div>
      <div class="pl-acts">
        <button type="submit" class="pt-btn main pl-btn">Save</button>
        <a class="pt-btn quiet pl-btn" href="<?= ph($self()) ?>#pocket">Cancel</a>
      </div>
    </form>
    <?php endif; ?>

    <?php if (!$pocket && $form === null): ?>
      <div class="pt-card"><p class="pt-card-sub">You have no pocket listings.</p></div>
    <?php elseif ($pocket): ?>
      <div class="pt-lgrid">
        <?php foreach ($pocket as $p): [$plab, $pcls] = portal_pocket_state($p);
          $specs = [];
          if ($p['beds']  !== null && $p['beds']  !== '') $specs[] = (0 + $p['beds'])  . ' bd';
          if ($p['baths'] !== null && $p['baths'] !== '') $specs[] = (0 + $p['baths']) . ' ba';
          if ((int)$p['sqft'] > 0) $specs[] = number_format((int)$p['sqft']) . ' sq ft';
          $psrc = ['pocket' => (int)$p['id']] + (!empty($p['photo_thumb']) ? ['thumb' => 1] : []);
        ?>
        <div class="pt-lcard pt-lpocket" id="pocket-<?= (int)$p['id'] ?>">
          <?php if (!empty($p['photo_file'])): ?>
            <img class="pt-lphoto" src="<?= ph(portal_url($ctx, '/portal/asset.php', $psrc)) ?>" alt="" loading="lazy">
          <?php else: ?>
            <div class="pt-lphoto"></div>
          <?php endif; ?>
          <div class="pt-lbody">
            <div class="pt-lstatus <?= $pcls ?>"><?= ph($plab) ?><?= (int)$p['is_rental'] ? ' · For Rent' : '' ?> <span class="pt-lpocket-badge">Pocket listing</span></div>
            <div class="pt-laddr"><?= ph($p['address']) ?></div>
            <?php if (trim((string)$p['city']) !== ''): ?><div class="pt-lcity"><?= ph(trim((string)$p['city'])) ?>, CO</div><?php endif; ?>
            <?php if ($price($p['list_price']) !== ''): ?><div class="pt-lprice"><?= ph($price($p['list_price'])) ?></div><?php endif; ?>
            <?php if ($specs): ?><div class="pt-lcity" style="margin-top:4px"><?= ph(implode(' · ', $specs)) ?></div><?php endif; ?>
            <?php if (isset($whose[(int)$p['intake_id']])): ?><div class="pt-lcity" style="margin-top:4px"><?= ph($whose[(int)$p['intake_id']]) ?></div><?php endif; ?>
            <div class="pl-links">
              <a class="pt-llink" href="<?= ph($self(['edit' => (int)$p['id']])) ?>#form">Edit</a>
              <?php if ($kit): ?><a class="pt-llink" href="<?= ph(portal_url($ctx, '/portal/kit.php', ['l' => 'p:' . (int)$p['id']])) ?>">Listing Kit ›</a><?php endif; ?>
            </div>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>
  <?php endif; ?>
<?php portal_footer();
