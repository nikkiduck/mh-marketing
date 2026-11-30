<?php
/**
 * inc/plan_admin_extras.php — what the ADMIN's plan builders add under the
 * builder's own buttons (Nikki, 2026-11-30: "I need to be able to add to our
 * Link in bio page from any post or reel I make, not just from the Weekly
 * plan ... They all need to work together"). Included by the four template
 * pages right after inc/plan_body.php, which is shared with the agents'
 * Listing Post + Set and is not changed: this file prints a bar and moves it
 * under the builder's buttons.
 *
 *   - Save to the week, on a page that was NOT opened from a week (a post
 *     made from the Video tool's Create Post version, or from the tool's own
 *     card): the day is chosen in the picker (plan_targets(): this week's and
 *     the next four weeks' days of this tool's kind) and the form goes to
 *     plan_save.php as `plan_target`. Opened from a saved video that is filed
 *     with a day of this kind, the picker starts on that day.
 *   - Link in bio, on every page, for a post (hidden on Story: a story is
 *     gone in a day). plan_save.php with then=bio: opened from a week, the
 *     post is saved to its day first; on its own, the form is handed to the
 *     Link in Bio page as it is.
 *
 * Expects the builder's $pk, $pk_plan, and $pk_video when there is one.
 */
if (plan_portal()) return;   // the agents' side has neither
$x_e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$x_targets = !empty($pk_plan) ? [] : plan_targets((string)$pk);
$x_pre = '';
if (empty($pk_plan) && !empty($pk_video['id'])) {
    foreach (plan_video_places((string)$pk_video['id']) as $pl) { $k = $pl['week'] . '|' . $pl['slot']; if (isset($x_targets[$k])) { $x_pre = $k; break; } }
}
?>
<div class="sp-xbar" id="spXbar" hidden>
  <?php if (empty($pk_plan)): ?>
    <?php if ($x_targets): ?>
    <select name="plan_target" form="spForm" id="spXday" aria-label="The day to save this to">
      <option value="">Choose a day…</option>
      <?php foreach ($x_targets as $k => $w): ?><option value="<?= $x_e($k) ?>"<?= $k === $x_pre ? ' selected' : '' ?>><?= $x_e($w) ?></option><?php endforeach; ?>
    </select>
    <button type="submit" form="spForm" formaction="plan_save.php" class="sp-btn sp-btn-soft">Save to the week</button>
    <?php else: ?>
    <span class="sp-xbar-n">No <?= $x_e(plan_kinds()[(string)$pk] ?? 'such') ?> day in the next five weeks. Change a day's content on Weekly Plans to save this there.</span>
    <?php endif; ?>
  <?php endif; ?>
  <button type="submit" form="spForm" formaction="plan_save.php" name="then" value="bio" class="sp-btn sp-btn-soft" id="spXbio"<?= !empty($pk_plan) ? ' title="Saves the post to the week, then opens Link in Bio"' : '' ?>>Link in bio</button>
</div>
<style>
.sp-xbar { display:flex; flex-wrap:wrap; align-items:center; gap:8px 10px; margin:10px 0 8px; padding-top:12px; border-top:1px solid #e6e9ee; }
.sp-xbar[hidden] { display:none; }
.sp-xbar select { font:inherit; font-size:13.5px; color:#434b57; background:#fff; border:1.5px solid #dfe3e8; border-radius:999px; padding:8px 12px; flex:1 1 230px; min-width:0; max-width:100%; cursor:pointer; }
.sp-xbar select:hover, .sp-xbar select:focus { border-color:#4a5566; outline:0; }
.sp-xbar .sp-btn { font-size:14px; padding:9px 18px; }
.sp-xbar-n { font-size:13px; color:#6b7a8f; flex:1 1 230px; }
</style>
<script>
(function () {
  var bar = document.getElementById('spXbar'), form = document.getElementById('spForm');
  var acts = form && form.querySelector('.sp-actions');
  if (!bar || !acts) return;
  acts.parentNode.insertBefore(bar, acts.nextSibling);
  bar.hidden = false;
  var day = document.getElementById('spXday'), bio = document.getElementById('spXbio');
  if (day) day.addEventListener('input', function (e) { e.stopPropagation(); });   // choosing the day draws no new preview
  var sync = function () { var s = form.elements['size']; bio.hidden = !!s && s.value === 'story'; };   // a story is not a cover
  form.addEventListener('input', sync); sync(); setTimeout(sync, 0);
  form.addEventListener('submit', function (e) {
    var b = e.submitter;
    if (b && bar.contains(b) && b !== bio && day && !day.value) { e.preventDefault(); day.focus(); alert('Choose the day to save this to.'); }
  });
})();
</script>
