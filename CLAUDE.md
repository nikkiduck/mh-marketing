# marketing.monthaus.com — Project Conventions

The Mont Haus marketing tool, standalone on its own subdomain.
PHP 8 / MySQL 8 on an AWS Lightsail instance (Debian, LAMP blueprint).

**Site + marketing are one system (2026-10-02).** Start sessions in the parent
folder `/Users/nikkiduck/Mont Haus Master`; its CLAUDE.md has the shared rules
and the new-board checklist for both projects. Board, agent and feed changes
are made in both repos in the same piece of work. Planned single board
registry: site.monthaus.com docs/HANDOFF-board-registry.md.

Replicated from `monthausint.com/marketing`, and fully independent of it.
Its own code, its own database, its own cron. Nothing is shared with the hub
(the Spark MLS API credentials were the last shared thing; removed here
2026-10-19) — so a fix made here does not reach monthausint.com, and a fix
made there does not reach here.

## Admin Home and the main nav (2026-11-14)

Nikki: "Agent Roster page should be just for agent management."

- **`index.php` is Admin Home**, the landing page after sign-in: one card per
  area (Agent Roster, Social Media, Digital + Print, Corporate Marketing,
  Advertising, MH Send, Blog, Market
  Reports, Hot Sheets, QR Codes, Agent Billing, Brand Guidelines, Portal
  Users, What's New, Anyprop Feed: her order), from the `$cards` list in that
  file. A card whose page a role cannot open is not drawn (MH Send, Blog,
  Portal Users, What's New: super admin). The Pipeline count that sat on the
  roster's Hot Sheets button is on the Hot Sheets card.
- **Social Media holds every Instagram tool; Digital + Print holds the ads
  and the printed pieces (Nikki, 2026-11-28: "can we combine Social Media and
  Templates? It's weird that they are two sections").** `social_media.php` is
  one list in groups (The Plan, Listings, Features + Branding, Market Stats +
  Video, For an Agent); `digital_print.php` lists Digital Ads, Listing Flyer
  and One-Page Brochure. Both open for every admin and draw a card only for a
  role that can open its page (the Plan's tools and Digital Ads stay super
  admin, `plan_gate()`); the group whose tools work from an agent's listings
  carries the agent picker. A new tool is one row in that page's `$groups`.
  The admin `templates.php` only redirects to Social Media (the agents'
  `portal/templates.php` is untouched). The Blog card opens
  `send.monthaus.com/blog.php` directly. Older notes below that speak of a
  Templates page or a Digital Ads card on the admin side mean these.
- **The Agent Roster is `agents.php`** (it was `index.php` until that day; an
  older note or a commit message that says `index.php` for the roster means
  this file). Its header buttons are agent management only: Agent Billing,
  Teams, Leadership & Staff, Portal Users (super admin), Sync to Website, New Agent.
  A tool that is not about agents gets a card on Admin Home, not a button
  here. `index.php` passes a POST on to `agents.php` with a 307, for a roster
  page somebody still had open.
- **The main nav (`inc/_nav.php`) is the same on every admin page:** Admin
  Home, Agent Roster, Billing. MH Send and Social Media were in it for an
  hour and came out again at her word (they are cards on Admin Home). **MH
  Send is back in it since 2026-12-13, at her word, for the super admin only**
  (as its card is), opening in a new tab. An
  admin whose login is linked to a marketing account also has My Portal. The
  Users gear is gone; the What's New bell stays beside the name. Do not add a
  link without Nikki asking: everything else is reached from Admin Home.
- A page marks its link with `$nav_active` before the include (through
  `'active'` in `admin_tool_header()`): `home`, `roster` (the roster, an agent,
  an intake, Leadership & Staff, Portal Users), `billing`; `whatsnew` marks
  the bell. Unset, or any other value = no link marked (Hot Sheets, Market
  Report, Templates, QR Codes; the Social Media pages still pass `social`).
- **The collapse point is computed per person** (`$mh_bp` in `_nav.php`): the
  width their links need, measured in a browser (825px for an admin, +35px
  for the super admin's bell and +112px for their MH Send link, +115px with My Portal, +122px with a crumb). Measure again before adding or renaming a link.

## Broker page links (2026-10-13)

The public site's broker pages live at `/{slug}` (monthaus.com/bryan-cournoyer).
`qr_profile_url()` (inc/qr.php: QR destinations, the portal's "Profile page"
link) and the profile page's "View public profile" build that form. Each agent
also has `/{slug}-listings` on the site (2026-11-15; `qr_listings_url()`): the
portal's My Profile shows "Profile page" and "Listings page" links. The site
301s the old `broker.php?s=` form, so QR codes printed before this keep working.

## How to work on this project

**Check, don't speculate.** Read the actual file before making any claim about
what it contains or does. Don't offer theories about causes that could be
settled by reading code or running a query.

When something breaks right after a change, **suspect that change first** — not
the server, the host, or the platform. A parse error produces no output when
CLI `display_errors` is off, so "nothing happened" often means "the file is
broken," not "the cron didn't fire."

Server state and the live database are READ-ONLY from here (`ssh
mh-marketing`, and the `claude_ro` MySQL user, see "Claude can read the live
database"). Look before guessing; when the answer needs a write or a query
you cannot run, say so plainly and supply the single command or query that
resolves it, rather than presenting a guess as a likely cause.

**On screen it is "text", never "words"** (Nikki, 2026-11-28: "Use 'Text'
instead of 'Words' for the label please ... everywhere. This is a pet-peeve
of mine"). A label, a card title, a hint or a message, for admins and agents
alike: "Text", "Banner text", "Text for the picture", "your text", "the text
lower left". Every such label on the portal was changed that day. An
ordinary idiom is not a label ("in a few words"), and a count of words is a
count of words.

## SQL — read this before writing any migration

**Never use `IF NOT EXISTS` (or `IF EXISTS`) with `ALTER TABLE`.** It is
MariaDB-only syntax; MySQL throws a syntax error. Verified still true on
MySQL 8.0 — moving off SiteGround did not change this.
This applies to `ADD COLUMN`, `DROP COLUMN`, `ADD INDEX`, and every other `ALTER TABLE`
clause.

```sql
-- WRONG — syntax error
ALTER TABLE foo ADD COLUMN IF NOT EXISTS bar VARCHAR(255) NULL;

-- RIGHT
ALTER TABLE foo ADD COLUMN bar VARCHAR(255) NULL;
```

`IF NOT EXISTS` **is** fine on `CREATE TABLE` — that's standard MySQL and works.

Practical consequences:

- Migrations are **not** idempotent. Write them to be run exactly once, and put a
  `-- STATUS: already run (date)` comment at the top after they've been applied.
- Re-running a migration errors with "Duplicate column name" — that's expected and
  harmless, not a bug to chase.
- If a script genuinely needs to be safe to re-run, check `INFORMATION_SCHEMA.COLUMNS`
  in PHP first, or just tell Nikki which statements to skip.

Migrations live in `sql/`. **This site has its own database** — nothing here
touches the hub. `sql/bootstrap.sql` is the one-time import that created it
from a hub export; everything after that is an ordinary migration.

Note that `assets_tab_v2.sql` was never run on the hub, so
`marketing_asset_links` does not exist there. `agent.php` catches the error
and logs "marketing_asset_links not available" — which is why the Assets &
Docs link list appears to do nothing on monthausint.com. It works here.

## Sign-in — Microsoft Entra ID

**Sign out stays signed out (2026-10-25).** With `SSO_AUTO_REDIRECT` on,
login.php bounced straight to Microsoft, which still had the session, so
"Sign out" looked like nothing happened (Nikki). logout.php now sends the
browser to `/login.php?signed_out=1` and login.php skips the silent bounce
when that parameter is present. The same fix is in send.monthaus.com.

`inc/sso.php` implements the OIDC authorization-code flow with PKCE. It has **no
Composer dependency**: the JWKS fetch, the JWK-to-PEM conversion and the RS256
verification are all in that file, on top of ext/openssl and ext/curl.

Rules for touching it:

- **The algorithm is pinned in code.** `sso_verify_id_token()` requires
  `alg === RS256` before it looks at anything else. Never read the algorithm
  from the token and act on it — that is how `alg: none` and RS256→HS256
  forgeries get in.
- **Every claim check is load-bearing.** `iss`, `aud`, `tid`, `exp`, `nbf` and
  `nonce` are each rejecting a specific attack. `tid` in particular is what
  stops a token from another Microsoft tenant. Don't relax one to fix a
  sign-in problem; find out why the claim is wrong instead.
- **`sso_resolve_user()` never creates accounts.** An unknown Microsoft account
  is refused. Keep it that way.
- **Both sign-in paths set identical session keys.** `login.php` and
  `sso_establish_session()` populate the same eight values, which is why
  `auth.php` needed no changes. If you add a session key, add it to both.

- **`SSO_AUTO_REDIRECT` is true since 2026-10-20 (Nikki, the day the portal
  opened).** A GET of /login.php goes straight to oauth_start.php?silent=1
  (one silent prompt=none attempt per session, then the page). The password
  form for break-glass is at **/login.php?staff=1**, which skips the redirect;
  so does any `?error=` handed back by the callback. Server copy of
  inc/sso_config.php before the change: ~/deploy-backups/20261020/inc/.

Run the test suite after any change to `inc/sso.php` — see `TESTING.md`. It mints
forged tokens and asserts each one is rejected.

### SameSite must stay Lax

`inc/auth.php` sets `session.cookie_samesite` to **`Lax`**, not `Strict`.

This is not an oversight. Microsoft returns the browser to
`oauth_callback.php` by a cross-site top-level navigation. Under `Strict` the
browser withholds the session cookie on that request, so the callback finds no
`sso_state` and every sign-in fails with "that sign-in link has expired."

`Lax` still blocks cross-site POSTs and subresource requests. The callback is
additionally protected by the `state` parameter, which is the mechanism
actually designed for this.

Related: the authorize request uses `response_mode=query`. Do not switch it to
`form_post` — that arrives as a cross-site POST, which even `Lax` strips the
cookie from.

**Client secret lifetime:** set for 24 months (Nikki, 2026-10-01; exact creation
date not recorded). Note the expiry date here when it is next checked in the
Azure portal, and put a reminder on the calendar a month before.

### Break-glass access

`SSO_PASSWORD_LOGIN_ROLES` in `inc/sso_config.php` is `super_admin`. At least one
super_admin must always keep a working password:

```sql
SELECT email FROM users WHERE role='super_admin' AND password IS NOT NULL AND password <> '';
```

If the Entra client secret expires — it does, silently, on its expiry date —
that password is the only way back in. **The current secret expires
2028-08-20** (Nikki, 2026-10-21); the same registration signs people into
send.monthaus.com since 2026-10-21, so a new secret goes into both servers'
inc/sso_config.php on the same day.
With auto-redirect on (2026-10-20), reach the password form at
`/login.php?staff=1`.

## Accounts and roles — users.php

Called **Portal Users** on screen since 2026-11-14. Reached from the Agent
Roster's header buttons and from its card on Admin Home (super admins only).

The only surface that creates a `users` row or writes `users.role`.
`require_role('super_admin')`. The gear that linked to it from the header was
removed 2026-11-14 (Nikki).

**Accounts are created without a password.** A new user gets a name, an email
and a role; `sso_resolve_user()` matches that address at their first Microsoft
sign-in and stamps `entra_object_id`, after which the address can change and the
link holds. There is no temp password to send, leak, or forget to rotate. The
one password that must exist — break-glass — is not created here: the page warns
when no active super_admin has one and otherwise never touches the column.

**No migration.** Every column it uses already exists: `role` got its third
value in `alter_users_role_v1.sql` and `password` became nullable in
`sso_schema.sql`, both already run.

### Social Media Coordinator (role `coordinator`, 2026-12-20)

Staff who work for the accounts they are given, with those accounts' portal
(Nikki: "a purely Social Media Coordinator or Marketing Coordinator tier";
first Matt James for Weber Boxer Group). Needs `sql/users_role_coordinator.sql`
(the enum value and the `coordinator_accounts` table); until it has run Portal
Users does not offer the role.

- **Their account is `users.intake_id`**, set on Portal Users, and it may be a
  TEAM's row (for every other role a team row is refused there and by the
  portal). `portal_context()` then gives the team's own context: `ids` = the
  team and its members, so the listing pickers show everything a member lists
  or co-lists on any board; `ctx['coordinator']` is true.
- **More accounts (2026-12-21, Nikki: "we may offer his services to other
  agents")**: ticked on their Edit form on Portal Users under "Also works
  for", kept in `coordinator_accounts` (user_id, intake_id).
  `coordinator_accounts()` in inc/portal.php lists the Portal account first,
  then the ticked ones (active agents and teams only). **They work for one at
  a time**: with more than one, the bar at the top of their portal is a
  dropdown (`?work_for=<id>` on any portal page sets
  `$_SESSION['coord_account']` when the account is theirs and goes to
  the portal's home); `portal_context()` then builds that account's context, so the
  listings, Presented by and saved work are that account's. The gate does not
  change with the account.
- **They have the whole agent portal of that account except Spend**
  (Nikki, 2026-12-22: "able to access everything except Spend"; until then
  only Templates, Market Report and Brand Tools). `COORDINATOR_CLOSED` in
  inc/auth.php (spend.php, receipt.php) is what answers 403 inside
  /portal/; every page outside /portal/ is a 403 too (`coordinator_gate()`,
  called by `require_login()` on the session role and again by
  `portal_context()` with the role as the database has it). **A new portal
  page is open to them unless it is added to that list: a page about money
  is added there when it is made.** They are shown no amount anywhere:
  `portal_no_spend()` (inc/portal.php) empties `portal_item_spend_html()`
  and `portal_campaign_cost_words()`, and the home's Spend card and an
  order's "What it cost" card ask it. A page that prints an amount asks it
  first. Their menu is the agent's without Spend.
- **MH Send is a separate tick** (Nikki, 2026-12-22: "it shouldn't be
  included by default"): "MH Send" on their Edit form on Portal Users,
  kept in `users.send_access` (`sql/users_send_access.sql`; until it has run
  there is no tick). `portal_send_access()` then gives them one menu link,
  to MH Send's home, and the bell shows B2B and Client Emails notices.
  api/roster.php sends MH Send (its token only) `coordinators`: each active,
  ticked coordinator with `agents`, the web addresses of the brokers they
  work for, Portal account first, a team as its members. MH Send lets them
  work as one of those brokers at a time (its inc/coordinator.php). A
  change to that list's shape is made in both projects.
- **What they save is the account's too**: a design is kept in their own
  folder with `agent` = the account, and every member of that team sees, opens
  and saves it (`design_accounts()` in inc/designs.php; a team's design stays
  the team's when a member saves over it). Of their own designs they see
  only the ones made for the account they are working for (`design_file()`).
  Saved VIDEOS are still per person: every saved video records `acct` since
  2026-12-21, and a coordinator sees only the current account's
  (`video_saved_mine()` in inc/video.php); the account's agents do not see
  them.
- **View as** (Nikki, 2026-12-22: "see what he sees"): an admin's
  `/portal/?as=<user id>` is the portal as that coordinator gets it (their
  accounts and dropdown, their menu, no Spend, no amounts, MH Send only if
  ticked); `?preview=` beside it says which of their accounts. It is a
  preview (`ctx['preview']` and `ctx['view_as']`; `portal_url()` carries
  both), nothing is kept in the session, and the closed pages are closed in
  it too. Opened from "View as" on Portal Users (every login with a Portal
  account has the button: an agent's is the account preview) and from the
  eye in the **Staff** block under the Agent Roster (agents.php), which
  lists the active coordinators with who they work for.

### The role is never taken from the post

It is checked against a whitelist before any write. This is not routine input
hygiene — it is the specific failure `alter_users_role_v1.sql` documents.
Assigning a value the enum does not carry stores the **empty string** outside
strict mode, `$hierarchy['']` misses, `$user_level` becomes `-1`, and that
person is below every threshold: locked out of every page in the app, with
nothing in any log. It is the known origin of the blank role on
nikki.boxer@monthaus.com.

Same reason the page checks `information_schema` for the enum's contents and
**removes** `super_admin` from the forms when the column cannot store it, rather
than offering it and letting the write mangle itself. An account already holding
a role the enum has lost still shows it, so nobody is silently demoted by a
stale schema — but it cannot be saved, because writing it back would blank it.

### The three lockout guards

All server-side, all asserted by tripping them in `tests/render_users.php`. The
disabled controls in the markup are a courtesy; the redirect is the guard.

- **You cannot change your own role.** The role is copied into the session at
  sign-in, so demoting yourself leaves a session that still works until it ends
  and an account that cannot get back in afterwards. Another super_admin can do
  it.
- **You cannot deactivate yourself.**
- **The last *active* super_admin can be neither demoted nor deactivated.**
  Counted with a query at the moment of the write, not from the rendered list —
  the page in the browser could be minutes stale, and this is the one mistake
  with no way back except the database.

Deleting a user is deliberately not offered. Deactivating is the offboard:
`marketing_billing_months.billed_by`, `paid_by_user` and every other reference
still resolve to a name, and Billing's tabs 2 and 3 exist precisely so a former
person's history stays visible.

### The allowlist is shown, not managed

**Opened 2026-10-20 (Nikki):** `ACCESS_ALLOWLIST` is `''` on the server and
in git, so every Microsoft sign-in with a `users` row gets in (all active
agents had one by then). `HOT_SHEET_ALLOWED_RECIPIENTS` was cleared the same
minute: the 13:00 UTC send reaches every active subscriber from 2026-10-21.
The before copies are in ~/deploy-backups/20261020/inc/config.php.before-open.
Checklist: docs/HANDOFF-portal-go-live.md.

`ACCESS_ALLOWLIST` in `inc/config.php` is a **second gate**, enforced in
`require_login()` and independent of `users.role`. Somebody added here signs in
perfectly and then gets a 403 until their address is on that line — a confusing
failure, so the page renders an Access column and names the file and constant.

It is not editable from the page on purpose. Making it so would mean either a
migration moving the gate into the database — a real change to how access works,
worth a decision of its own — or a web page with write access to its own config.
While the list is short and temporary, saying plainly who is on it is worth more
than a checkbox.

### The bell is in the user block, not the nav run

`inc/_nav.php` renders the What's New bell inside `.mh-user`, icon-only,
`is_super_admin()` only: a 26px icon beside the avatar does not move where the
bar runs out of room. The Users gear that sat beside it was removed
2026-11-14; see "Admin Home and the main nav".

**Print advertising lives on the Advertising tab (2026-10-05).** A print ad
is a placement (publication, run, recurring cost, creative, who pays), not a
collateral order (vendor, order number, tracking), so it is a row in
`marketing_campaigns` with `medium = 'print'` and an `ad_size`
(sql/campaign_medium_v1.sql; `$has_medium` guards everything until it has
run). The form's Medium select swaps the fields: print shows Ad size, hides
the UTM builder and relabels Target URL as an optional QR / landing URL.
Cards carry a Print / Digital chip and the list has an All / Digital / Print
filter. medium and ad_size are written by a follow-up UPDATE after the
INSERT (add and duplicate), deliberately not added to the hand-counted
bind strings. Billing modes, Financials, Billing and the portal are
unchanged. The tab names stay Collateral and Advertising (a rename to
Printed Marketing / Digital Advertising was tried and reverted the same day).

**Sharing a placement among agents (2026-10-05).** "Share" on a placement
(`share_campaign` in agent.php; sql/campaign_share_v1.sql) divides one ad
among several agents. Every agent (or team; never staff) has their own
identical placement (outlet, run, billing mode, creatives) carrying their own
amount, linked by `split_group`. The form is LINES, "Share with agent(s)": a
fixed first line for this page's agent, then an agent dropdown and a dollar
amount per line, "Add agent", "Split equally", and the full amount they must
add up to, to the cent (Nikki: dollars, not percentages; lines, not a wall of
checkboxes). Amounts are of the base figure: budget, or the day rate for
per-day. No percentage mode: a placement with no figure gets its full amount
typed into the form.

- **Every copy shows the whole arrangement** (Nikki, 2026-10-05): the card
  line "Shared placement: $3,000.00 in total" with each agent and amount
  (others linked to their copy), and "share of $3,000.00" beside the budget.
- **Share can be reopened from ANY copy** and its lines are everyone in the
  group. Saving sets each copy to its agent's amount (its other figures
  follow, new ÷ old), makes a copy from this page's placement for a new
  agent, DELETES the copy of an agent left off the lines (the browser asks
  first), and clears `split_group` when one agent is left. The full amount
  itself may be changed there.
- First share: this placement is scaled to its agent's amount and the others
  get copies; entered months and who-pays amounts are divided by largest
  remainder, so the parts sum to the original exactly.
- It divides the WHOLE run. A change partway through a run is done by ending
  the placement and starting a new one (Duplicate); the form says so on
  recurring placements.
- Editing a card directly (budget, a month) still changes only that copy.
  That is deliberate (Nikki: "keep it local to the agent").
- The form posts `share_seen` (each copy id and figure); if a copy changed
  since the page loaded the save is refused.

**A placement's receipt (2026-10-05, sql/campaign_receipt_v1.sql).** One
receipt (the vendor's invoice) per placement: `receipt_file`,
`receipt_orig_name`, `receipt_uploaded_at` on `marketing_campaigns`, the same
three columns and the same storage as collateral (RECEIPTS_DIR, outside the
web root), served by `receipt.php?campaign_id=`. On the card: a Receipt row
(Open / Download / Remove) and an "Add Receipt" / "Replace Receipt" button
with its own upload form. A shared placement is one invoice, so (Nikki: it
"should carry over to shared agents"):

- uploading on ANY copy puts the receipt on every agent's copy;
- sharing a placement that has a receipt, or adding an agent later, gives the
  new copy the receipt too;
- every copy has its OWN physical file, as with collateral, so Remove is
  local to that agent's copy and breaks nobody else's link;
- deleting a placement, or removing an agent from a share, deletes that
  copy's file.

Admin only for now: placement receipts are not in Financials or the agent
portal (a shared ad's invoice shows the full amount, every agent's part).
The receipt file helpers (`mk_store_receipt`, `mk_delete_receipt_file`,
`mk_copy_receipt_file`) live in `inc/receipts.php`; the first two moved there
unchanged from inside agent.php's POST block so every handler can use them.

`inc/campaign_share.php` holds the arithmetic and
`tests/test_campaign_share.php` (52 assertions) tests the real functions.
`split_pct` is each copy's percentage of the whole, for the record only. Same
principle as order_split.php: each agent's own record carries their own
figure, so inc/financials.php is untouched. This is separate from Who Pays,
which splits one agent's placement between that agent and Mont Haus.

**Memberships live on the Advertising tab too (2026-10-14).** A chamber of
commerce, association or club Mont Haus joins on an agent's behalf (Nikki:
the Ridgway Chamber of Commerce for Sierrah Smith) is a marketing tool for
networking, not an ad, but it carries the same money: dues, who pays (Mont
Haus, the agent, or a split), a share among several agents, a receipt, and a
term with a renewal date. So it is a row in `marketing_campaigns` with
`medium = 'membership'` (sql/campaign_membership_v1.sql widens the enum;
`mk_enum_has()` in inc/schema.php guards it, so until it has run the form
offers Digital and Print only) and `platform = 'membership'` (the fixed
word; it is in `$platform_labels` for the Financials tab but never in the
outlet select). The form's Type select (first row now: Digital ad, Print ad,
Membership) swaps the fields through four classes, `.js-digital-only`,
`.js-print-only`, `.js-membership-only` and `.js-ad-only` (digital or
print): a membership hides the outlet, the UTM builder, the creatives and
"Already sent to media", and relabels Name, Budget, Run Start and Run End as
Organization, Dues, Member since and Renews; Target URL becomes the
organization's website. `mk_medium_value()` reduces every posted or copied
medium to one the column accepts, and the add and update handlers set the
platform and blank the UTMs for a membership. On the card: the organization
leads with a green Membership chip, Dues / Member since / Renews, a renewal
chip from 60 days out (amber "Renews in 23 days", red "Renewal was due
…"; `mk_membership_renewal()`), no creatives section, no Mark Sent.
Duplicate is the renewal (same dues and who-pays, dates blank). Share and
Receipt work unchanged. The list filter gains Memberships. The Financials
tab, the Billing modal and the portal's Spend page say "Membership" through
`mk_fin_kind_label()` (inc/financials.php, which now reads `medium` with
the placement); the item's `kind` stays 'Advertising' underneath, so links,
`portal_item_spend()` and the share arithmetic are untouched. The agent
portal shows them on their own page, portal/memberships.php (see Agent
portal), and leaves them off Advertising.

## Advertising: how a placement reaches Financials

`marketing_campaigns.billing_mode` decides how a placement is charged:

- **`one_time`** — the whole `budget` lands in the month of `start_date`.
  The original behaviour, and the default, so no historical figure moved when
  the other two were added.
- **`monthly_flat`** — a **standing buy**. `budget` is the amount, every month,
  from the start month onward, with no end date meaning it keeps going until
  one is set. A per-month row overrides any single month.
- **`monthly`** — a buy that **varies**. One line per month, each carrying the
  amount entered for that month in `marketing_campaign_months`; a month nobody
  entered bills nothing. Never prorated: a month of impressions that starts on
  the 15th still owes the whole month.
- **`per_unit`** — `unit_rate` × the matching days in that month. A Wednesday
  marquee at $125/day is $500 where there are four Wednesdays and $625 where
  there are five. That is not a rounding artefact; it is what the outlet
  invoices.
- **`annual`** (alter_campaign_billing_v4_annual.sql, 2026-10-14, Nikki:
  "Annually" for membership dues) — `budget` is the amount, once a year: in
  the month of `start_date` and in that month every year after, up to and
  including `end_date` (Renews); no end date keeps renewing through the
  current year. `mk_campaign_years()` lists the anniversaries, compared by
  DAY (10/14/2026 to 10/13/2027 is one year; the first version compared
  months and said two; Financials passes `started_only`, the card does not); `mk_camp_resolve()` treats it
  like `monthly_flat`, so a `marketing_campaign_months` row can still
  override one year, though the card shows no month grid for it. The item
  carries `recurring` so the Financials tab labels it ("yearly", by mode).
  agent.php offers the option once `mk_enum_has()` sees the value; a posted
  'annual' before that is stored as one_time. Shares say "a year".
- **Per week** (2026-12-08, Nikki: "I need the weekly option like we have
  in the new advertising section", for the company's ad insertions) is NOT a
  mode in the database: the Billing list's "Per week" is `per_unit` with
  `unit_label` week and no weekday, the shape the Advertising page writes for
  a position sold per week. `mk_is_weekly()` (inc/financials.php) recognises
  it; `mk_week_post()` turns the form's `per_week`, `week_rate` and
  `week_count` into that shape (the per-day boxes are in the same form and
  post too, so the weekly ones have their own names). The weeks are TYPED:
  the form's Weeks box writes `units` on the row of the start date's month
  (`mk_week_units_save()`; an empty box changes nothing), every other month
  in the Month-by-month grid, and a month with no weeks bills nothing and is
  flagged. On every account's ad form, not only the company's. No SQL.

### The rule that governs all of this

**No figure is ever repeated forward unless somebody said to repeat it.**

That single rule produces the two monthly modes, and they are two modes rather
than one mode with a heuristic because guessing which one a placement is would
be guessing about money:

- **`monthly`** — the buy varies. Every month is entered, and a month nobody
  has entered bills **nothing** and says so. Agents budget a month at a time;
  an amount that quietly copies itself into October is a figure nobody agreed
  to, and it would go out on an invoice. So the blank is deliberately loud: an
  amber row in the grid, a "N months not set" chip on the placement, and an
  "amount not set — nothing billed" line in Financials linking back to the grid.
  `budget` here is **only the grid's placeholder** — `mk_camp_resolve()` must
  never fall back to it, and the test suite's **THE FALLBACK GUARD** section
  exists solely to fail if somebody reintroduces that.
- **`monthly_flat`** — the buy is standing. "$1,000 a month, no end date" is a
  decision already made, once, when the placement was set up. Repeating it is
  honouring an instruction, not inventing one, so `budget` genuinely bills
  every month. Making Nikki retype 1000 each month would be busywork that gets
  forgotten — producing exactly the unbilled month `monthly` protects against.

The one way `monthly_flat` can silently bill nothing is a standing buy with no
standing amount. That resolves to not-set and is flagged like any other blank.

`per_unit` is different again, and principled: the quantity is *derivable*. The
calendar supplies the day count and a stored row only overrides a month the
outlet ran short. Nothing is being guessed there either.

### Blank, zero, and no line at all

Three distinct outcomes that must stay distinct:

| State | Bills | Shows as |
|---|---|---|
| no row, or `amount` NULL | nothing | **not set** — amber, needs a decision |
| `amount` = 0.00 | nothing | **no charge** — decided, grey |
| per-day month the run never touches | nothing | *no line at all* |

Typing `0` is how you record a month that is deliberately not charged. That is
why `0.00` and NULL cannot be collapsed, and why a row carrying only a note
still counts as not set — `mk_camp_resolve()` returns `set`, `zeroed` and
`edited` separately for exactly this.

### Month expansion

`mk_campaign_months()` expands the run for all three recurring modes:

- whole calendar months, from the month of `start_date` to the month of
  `end_date`. A run of Aug 15 – Sep 2 is two months, not one and a bit.
- **no `end_date` means open-ended**: it runs through the *current* month and
  grows by one each month.
- capped at 60 months, so a mistyped year gives a wrong number rather than
  thousands of rows.

**`$started_only` — Financials always passes `true`; the grid passes `false`.**

A month that has not begun has not been delivered and cannot be owed. Showing
September in August makes that month's totals wrong and the running totals
above them worse. So Financials shows nothing beyond the current month, *even
when an end date commits the run further out*, and a placement booked to start
next March produces no line at all until March.

The grid passes `false` on purpose, so a committed run stays visible there and
a future month can be entered ahead of time. It simply will not reach
Financials until it arrives. Note the two calls therefore return different
lists for the same placement — that is the design, not a bug to reconcile.

`mk_weekday_days()` counts occurrences for `per_unit`, clipped to the run — a
placement starting on the 20th did not run on the 6th. Note this clipping is
the *opposite* of `monthly`, and deliberately so: a per-day buy is priced by
the day, a monthly buy is not.

### Entering the figures

`mk_month_grid()` renders the only place per-month figures are entered: a
column of months with an amount (or days × rate) box on each, one Save.
Financials is **read-only** for advertising — it links back here. One surface,
so there is nothing to keep in step, and no way to change a month without
seeing the rest of its run.

An earlier build had a one-month-at-a-time popover in Financials. It was wrong
for the way the work happens: Nikki sits down with an invoice and types a
column of numbers.

Two constraints on that grid:

- It is a **sibling** of the campaign edit form, never a child. Nested `<form>`
  elements are invalid HTML, the browser drops the inner one, and the grid
  would post nothing at all.
- The monthly amount input takes the placement's budget as a **placeholder,
  never a value**. A pre-filled figure is one nobody typed, and it would save
  on the next submit as though somebody had.

Run totals are the **sum of the entered months** — not an amount times a month
count, which is no longer even expressible.

### Advertising tab layout

**One ad, one piece of art (2026-11-29).** Nikki: "remove the overarching
Placement idea and just have the Ads ... The creative is the actual art and
there is only one per ad slot." The tab says "ad", never "placement" or
"creative", and lists Active, then Planned, then Ended under headings
(`.camp-group`; the medium filter keeps their counts). The tables did not
change: an ad is a `marketing_campaigns` row and its art its one
`marketing_campaign_assets` row, so the portal, click counts, Duplicate and
Share read them as before. On the card the art is a thumbnail at the head and
one Art row; there is one Target URL row, which is the art's own link when it
has one (the Digital Ads tool's tagged link) and the ad's otherwise. The Add
and Edit forms carry the art (`mk_art_fields()`, saved by `mk_save_ad_art()`);
`target_on_art` tells the save the link box held the art's. One piece is the
normal case. The exception is a Run of Site buy, one ad in several sizes
(Nikki, 2026-11-29: "The Vail Run of Site ads are the exception"): "Add
another size" on the Art row adds a piece, and ad_place.php's "all sizes"
does too. An ad with several (`$_many`) lists each as a row (Art 1, Art 2)
with its own link, counts and Edit, and no box or second tier. The art is
never a thumbnail on the card: View on its row (`mk_art_view_btn()`) opens
the uploaded file in the `#art-modal` dialog. The rules below were written for the old layout and still
hold where they apply. Rollback: tag `before-ads-overhaul-2026-11-29`.

Three rules that came from the page getting unusable rather than from taste:

- **No URL is ever printed as text, and none goes in a `title` attribute.**
  Six creatives each carrying a 150-character tracking URL twice over buried
  the buttons that actually do the work, and the hover tooltip covered the rest
  of the card. Open and Copy do everything the text did. A creative is one row:
  name, size, Open/Copy for the file, Open/Copy for its landing page, Edit,
  remove.
- **The Target URL field is paste-first.** Most placements reuse a URL from an
  email or a previous campaign. The UTM builder is collapsed behind "Build with
  UTMs" and writes into the field **only** when "Use this" is clicked. It used
  to write on every keystroke, which is fine against a hidden input and
  destructive against a visible one somebody has just pasted into.
- **Duplicate carries the ad, not the flight.** The same buy re-run in a new
  month is the common case (`RoS August` → `RoS September`, half the spend), so
  Duplicate copies the platform, name + " (Copy)", budget, billing mode, target
  URL, UTMs, who-pays and **every creative with its own file and landing URL** —
  and deliberately drops `start_date`, `end_date`, `status` and `sent`. A copy
  that inherited last month's dates and a Sent flag reads as a live placement
  the moment it appears, and a forgotten one bills twice. Month rows
  (`marketing_campaign_months`) are not copied either — they belong to the
  flight. `mk_campaign_months()` returns `[]` for a null start, so a dateless
  copy is invisible in Financials until the new dates are typed. The redirect
  carries `?edit_camp=N#camp-N`; `edit_camp` opens that one edit form
  server-side, so the dates and the spend are the first thing on screen.

- There must be exactly **one** `name="target_url"` in the add form. When the
  builder's hidden input was left in alongside the new visible one, PHP would
  take the last of the two and the pasted value would vanish with no error.

### If you change any of this

Run the test first — it fails loudly rather than silently:

```bash
php tests/test_campaign_billing.php     # 99 assertions
```

It pulls `mk_campaign_months()`, `mk_weekday_days()` and `mk_camp_resolve()`
out of `agent.php` by regex rather than copying them, so it cannot pass against
a stale copy. The cases are the real situations, pinned to a real calendar:
August 2026 has four Wednesdays and five Saturdays.

For anything touching the rendered panel, rebuild the render harness as well —
a stub `class mysqli` under `php -n` returning crafted campaign and month rows,
then read the Financials table and the grid's input values out of the HTML.
Check the October case specifically: `value=""` with the budget only as
`placeholder`. Reasoning about the arithmetic is not the same as seeing it.

## Advertising by month (2026-12-02)

Nikki buys newspaper web ads by MONTH, then PAPER, then POSITION, and wanted
the portal to read the same way: "who has each position, what creative runs,
what it costs and how it performs", for the company and the agents alike. Her
five decisions (all yes, 2026-12-02): the month is the unit for newspaper web
ads (print ads and memberships keep the one-off form on the agent's tab); the
portal replaces the Google Sheet the paper reads; each client's cost reaches
Billing by itself with the safeguards it had; start clean with December 2026
(August to November stay as history); first positions Vail Daily Marquee, Run
of Site, Parallax and Aspen Daily News Impact, Leaderboard, Sticky Anchor.

- **Admin Home > Advertising** (`advertising.php`, admin; the card is drawn
  once `sql/ad_months_v1.sql` has run). `?m=YYYY-MM` is a month: each paper,
  each position, who has it, the art, cost, who pays, clicks and leads.
  `?view=buys` lists the positions (`marketing_ad_buys`: paper, name, sold per
  day with its weekdays, per week or per month, rate, impressions, art
  sizes). All helpers are `mkad_*` in `inc/ad_months.php`. On screen it is
  always "per day", "per week", "per month" (Nikki, 2026-12-02: not "a
  day" or "by the month"), and the button that opens a form says Edit
  ("Edit art" for the art).
- **Report** (`ad_report.php?y=2026`, the Report button on the month page;
  2026-12-08, Nikki: "a quick report by date, separated by outlet and with
  space between months ... Simple and clean"): each outlet, each month, one
  row per ad with Start, End, Placement (a month ad's position, else the
  ad's name), Billed to (the agent, Mont Haus, or both amounts of a split),
  Amount and a check when it was Paid directly by agent, and one total per
  month, "June 2026 Billed to Mont Haus" (2026-12-09: the month less what
  agents paid the outlet directly, so what the outlet invoices us; a
  paid-directly row still shows its amount and its check). Every account's ads, made on either page; memberships are left
  out. The figures are `mk_camp_resolve()`, `mk_fin_split()` and
  `mk_fin_direct()`; unlike Financials it lists a month that has not begun.
  A tab per outlet (2026-12-09; client-side, like the month page's paper
  tabs), a per-day position named with its day ("Marquee Sat"), and a button
  on Billing as well as on the month page.
  It reads only. She will say what else it should show.
- **The placement is named wherever an ad's cost is read** (2026-12-09,
  Nikki: "This is important since that explains the price"):
  `mk_ad_placement()` (inc/financials.php; the position's name, with the day
  for one charged per day of the week) is on every Advertising line of
  `mh_agent_financials()` as `placement`, and shown on the account's Costs /
  Financials tab, in Billing's breakdown pop-up, on the report and on the
  agent portal's Spend page (portal/spend.php, beside the ad's title; her
  yes 2026-12-09).
- **A month ad is an ordinary `marketing_campaigns` row** with `buy_id` and
  `ym` set and its dates inside that month. So `mh_agent_financials()`,
  Billing, the agent's Advertising tab and the agent portal read it with no
  change, and the one money function was not touched. Only
  `mkad_slot_save()` writes one, in one of three shapes: per day =
  `per_unit` + `unit_rate` + `unit_weekday` + `unit_label` day (a typed day
  count goes in the month row's `units`; blank = the calendar's count); per
  week (2026-12-02, `sql/ad_months_v2_week.sql`; Aspen Daily News Impact,
  $500) = `per_unit` + `unit_rate` + `unit_label` week, no weekday, with the
  number of weeks TYPED in the month row's `units` (no calendar counts
  weeks, and Copy does not carry them: the copy shows "Weeks not set" and
  bills nothing until she types them); per month = `monthly` with the
  dollars in its `marketing_campaign_months` row (`budget` mirrors it for
  the portal's "$750/mo"). No amount = not set = bills nothing, amber on
  the page. A mid-month start is the amount she types.
  The Edit form also holds the **Ad name** (what the agent's Advertising tab
  and portal call the ad; cleared = the position's own name, and a per-day
  ad's automatic name still follows its day) and the Note. "Art name" is the
  name of one piece of art.
  The company's account is forced to Mont Haus pays; anyone else needs a
  choice (Agent, Mont Haus, Split with both amounts).
- **One ad shared among agents** (2026-12-07; Nikki: "Whether the agent
  pays or Mont Haus pays, I need to be able to split the cost between two
  (or more) agents", and the Share on the agent's tab is not offered on a
  month ad). **Share** on any month ad: who, their amount (opens at half)
  and who pays. They get a row of their own in the same position and month
  (`mkad_share_with()`), this ad's amount comes down by theirs, and it can
  be pressed again for a third agent. Each row is an ordinary month ad, so
  Billing, Financials, the agent's tab ("Shared ad: ...") and the portal
  ("The amount is your share") read each part with no change, and each
  row's own Edit changes only that agent's amount and who pays.
  - The rows carry one `split_group`: the id of the ad that **holds the
    art** (`mkad_lead_id()`). The others hold none and show that ad's
    (`mkad_slots()` gives every row `lead_id`, `sharing` and the lead's
    `creatives`; agent.php, portal/advertising.php and portal/asset.php
    read the art through `split_group` too). One set of files and links;
    the art buttons are on the lead only, and an art action posted for
    another row acts on the lead.
  - The paper sees it once: ad_sheet.php and Send's list go through
    `mkad_fold_shared()` (the lead, at the whole ad's dollars). Clicks are
    counted on the lead only.
  - The Ad name is one name: saving it on any row sets it on all.
  - Remove takes one agent off and changes nobody else's amount (the page
    says so). Removing the ad that holds the art moves the art to the next
    agent's row (`mkad_share_release()`); one agent left = an ordinary ad.
  - Copy to next month keeps them shared (the copies point at the copy of
    the lead).
  - Different from the old Share (agent.php `share_campaign`), whose copies
    each have art of their own; `mkad_lead_id()` is 0 for a row with no
    `buy_id`.
- **A position bought more than once** (2026-12-02, "x 2" for the footer's
  two rotations; `sql/ad_months_v3_qty.sql`): the "How many" box on Buys
  writes `marketing_ad_buys.qty` (`mkad_qty()`, 1 without the column), and
  the position reads "$750 per month x 2". The rate and impressions stay
  those of ONE. It moves no money: it only changes what a new ad's Amount
  opens with (`mkad_left()`: one of the position, or what is left of them
  all when that is less).
- **A position may change how it is sold; its ads keep their cost until each
  is edited.** Every ad is shown by how IT is charged (`mkad_ad_terms()`:
  day, week or month, read from the row). Its Edit form asks in the
  position's terms today (`mkad_form_terms()`), except an ad in a past month
  charged another way, which keeps its own: history is edited as it was
  billed. An ad per month whose amount is a whole number of weeks at the
  position's rate opens as that many weeks, to check and save. A position
  cannot change its paper once it has ads. "Still buying" unticked keeps its
  history and leaves it out of Copy.
- **Art** is a `marketing_ad_creatives` row on the month ad (name, link, run
  from/to) with its files in `marketing_campaign_assets.creative_id`.
  "Replace art" ends what is running the day before and starts the new art
  on the chosen day; **both stay, each with its own clicks**, counted inside
  its own days. In a month that has not begun, art that would start on or
  after the new art's day is a copy that never ran and is removed instead.
  Art added by another page (ad_place.php) has no creative row yet: it is
  shown as one nameless piece and adopted on its first edit
  (`mkad_adopt_loose_art()`). **On an ad that has ONE piece of art, a file
  with no creative row is another size of that art** (2026-12-10: a mobile
  800x250 added from the account's page drew as a second, linkless piece
  with a second "Edit art" button, and as "1920x400 / No link" on the
  paper's page): `mkad_fold_loose()` shows it there with the art's link, and
  `mkad_join_loose_art()` stores it (creative id, and the art's link when it
  has none) before the page changes that ad's art. With several pieces of
  art nothing says which one it belongs to, so it stays apart.
  `mkad_size_text()` prints a typed size ("800x250") as typed even when it
  is not one of the position's.
- **Clicks belong to the link's UTM tags, never to the art file**
  (2026-12-04: "why are the clicks tied to the art file? We don't want
  that. They should be tied to the target url with UTMs so I can see the
  content tag and determine clicks"). A click counts for a link when its
  four tags are the link's, letter case aside (`mk_ad_stats()`,
  `mk_ad_stats_sets()` in inc/ad_clicks.php, which keeps the feed's rows
  with their tags). So removing, replacing or re-adding a file changes no
  count, and the link the paper runs is counted whether or not it has an id
  on it. **`mkad_art_link()` adds no `mh_ad`** (monthaus.com links only,
  typed tags kept, missing UTM tags filled, a pasted `mh_ad` taken off,
  `#section` kept last); links saved before that day still carry one and are
  left as the paper has them until the Link is changed, and a link with an
  id also counts what came in with that id. A file with no link of its own
  uses its art's link (`mkad_file_link()`). The month page prints each
  art's link as its tags, content in dark ("vdn / web / marquee /
  **longlat**"), with the clicks counted for those tags in the art's days
  and Copy link; art whose files carry different tags has a row for each.
  **Two ads with the same link each show its clicks** (the tags are what
  tells links apart: a different content tag is how she separates them);
  the month's total counts a click once. A link whose tags are not the ones
  the paper runs shows 0: the cure is the Link, not the count.
- **A tab per paper on the month page** (2026-12-04: "It's visually
  confusing to scroll down through all the VD to see the ADN ads"). Each
  paper's part of the page is a `section.av-pane` (`id="paper-{key}"`);
  the tabs are the papers' names in the heading type and the paper's own
  heading is hidden under them. A script shows one paper: the one holding
  the row the address points at (`#slot-N`, `#buy-N` after a save), else the
  one last looked at (sessionStorage `mhAdPaper`), else the first. With one
  paper, or without the script, there are no tabs and every paper is shown.
  The month's totals above the tabs stay for all papers. Buys has no tabs.
- **Other links with clicks** (2026-12-04, "Yes, add it"): under each
  paper's positions, the tagged links that got clicks in the month and that
  no ad on the page uses, most clicks first (`mk_ad_other_links()`): an old
  ad's link the paper still runs, or tags typed one way here and another at
  the paper. Only links whose source is the paper's (`mk_ad_source()` and
  the sources its ads' links carry: "vdn", "vaildaily"), so an Instagram
  bio link is not listed with the newspapers. Nothing is shown when there
  are none. The cache's rows keep the tags as the visitor's link had them
  (`tags`) for this.
- **The link builder** (2026-12-03, "the UTM target URL builder ... as we
  have on the old version"): "Build with UTMs" beside every Link box opens
  agent.php's Target URL Builder under it (Destination: Homepage, Agent
  Listing, Any URL; the four UTM boxes; the address; Use this; Copy). One
  `<template>` and one script at the foot of `advertising.php`; its boxes
  have no `name`, so nothing of it is posted and only "Use this" writes the
  Link box. It opens from the link in the box (its tags fill the boxes); for
  tags the link lacks, from the tags the art's files all carry
  (`mkad_common_tags()`: a tag that differs by file, the size, is left out);
  else the paper, `web`, the position and the art name. The listings are the
  chosen account's (`mkad_account_listings()` / `mkad_listings_map()`, found
  as agent.php finds them); the company's account has none, so Agent Listing
  cannot be picked. Saving: typed tags are kept and missing ones filled.
- **Copy link** on each piece of art in a month's row (2026-12-03) is beside
  the link's tags and clicks and copies that link (one row per set of tags:
  `mkad_creative_links()`; the art's own link when it has no files). Each
  file's own link stays on the paper's page.
- **Copy to next month** (`mkad_copy_month()`): new rows with
  `copied_from_id`, the same who, dollars and who pays, the art still running
  at month end with files of its own and the SAME links (the paper changes
  nothing). Typed day counts and notes are not carried. An ad already copied
  is skipped, so the button can be pressed again after adding one.
- **"Move here"** (`mkad_move_plan()` pure, `mkad_move_in()`): an ad made the
  old way that runs in the month is listed above it with a Position to pick.
  If it starts in the month the row is used in place; otherwise the old row
  ends the day before and a new row carries the month with copies of its art.
  **Its cost for that month and every earlier month does not change**
  (asserted in the test for December's seven ads). It is done by the page,
  never by SQL, because art files are copied.
- **The paper's page** (`ad_sheet.php?k=<key>`, PUBLIC, no sign-in, noindex,
  no-store): one key per paper in `marketing_ad_sheets`, made the first time
  "Sheet for the paper" is pressed. Each position is a table (2026-12-03:
  "more of a table style ... a little more clear for them"), and since
  2026-12-04 ("too many pill buttons") its columns are Size, Download, View,
  Target URL (Copy only; the long address is not printed, hovering shows
  it). **Nothing on it is squeezed** (2026-12-04: "no reason to try to
  compress this paper view ... as simple and clear as possible"): a
  position is a box with a slate band for its name; **each ad is a block of
  its own**: a tinted panel with the Ad name (`mkad_paper_names()`) and
  Active / Ended / Starts, under it what was bought in dark text
  ("Wednesdays", never the dates; the share; **never a number of weeks**:
  Nikki, 2026-12-04, the reps only fetch files and an ad may run into the
  next month), under that when it
  last changed, one to a line; then **its own table with its own headers**,
  set in from the name it belongs to, **one row per file**: a size's
  original, then its 2x ("970x250", "970x250 @ 2x": `mkad_size_text()`).
  Color is used to tell positions and ads apart ("use some color to
  delineate items"). **Never who an ad is for** ("they don't need to
  know"): not on the page, not in the email. Under 760px the rows stack.
  Icons are inline SVG: the page loads no icon font.
  **Never a cost, who pays or a click count.** `&file=` serves a file only when it
  belongs to a month ad at that paper. A wrong key is a 404.
- **An ad has one name: the Ad name** (`marketing_campaigns.name`; the box
  on Add and on Edit; also what the agent's Advertising tab, the portal and
  Billing call it). 2026-12-04: "Ad name only" on the paper's page and "I
  only need to see the Ad name on my admin side". The paper's page, a send
  and the month page print it (`mkad_paper_names()`); typed on Add it is the
  new ad's name, left empty the ad is named for its position
  (`mkad_slot_name()`). **Art has no name of its own any more**: there is no
  Art name box, new art is stored with none, old ones stay in
  `marketing_ad_creatives.name` unread, and a link's content tag is made
  from the Ad name. Several arts of one ad are told apart by their days.
  (Until that day only the art's name was drawn, so a changed Ad name showed
  nowhere: "The Ad Name isn't updating when I change and hit save".)
- **Every file added carries a size** (2026-12-04: "Make dimensions
  required when I add an ad"). The art form has a file box per size of the
  position and, for anything else, Size + File rows (`more_size[]`,
  `more[]`, "+ Size" adds a row; `mkad_posted_sized()`, sizes tidied by
  `mkad_size_clean()`: "970 x 250" is 970x250). `mkad_unsized()` refuses a
  file with no size before anything is stored, on Add, Add art, Replace art
  and Edit art. Files added before that day may have none; the paper's page
  then falls back as `mkad_size_text()` says.
- **The art form's files are a grid** (2026-12-04: "If I have uploaded a
  file, it shouldn't say No file chosen ... a grid ... with the required
  sizes, what file if any I have uploaded, a button to replace or upload").
  `mkad_art_grid()` gives the rows: each size of the position (and its 2x
  when the position wants one or the art has one), then the art's other
  files by the size typed for them, or "No size". A row shows the file's
  name, linked, with Replace and a Remove tick, or "No file yet" with
  Upload; the last row is Size + Upload with "+ Size". No bare file box is
  ever drawn (the inputs are hidden inside the buttons; the chosen file's
  name is printed beside them by script). The same grid is on Add, Add art,
  Replace art and Edit art. **Replace swaps the file on the same row**
  (`swap[<file id>]`, `mkad_posted_swaps()`, `mkad_swap_files()`): the
  `marketing_campaign_assets` id does not change, so the link, its `mh_ad`
  and the clicks counted stay, and the paper needs no new address. A swap
  for a file that is not this art's is ignored; one that is also ticked
  Remove is removed. The old file is deleted only after the save commits.
  New art from a day on is still "Replace art".
  **A file's size can be typed over** (2026-12-04: "why can't I just edit
  the size here rather than adding new art with a size and removing what's
  here?"): a file that is not one of the position's sizes has its size in a
  box (`size[<file id>]`, `mkad_resize_files()`, tidied by
  `mkad_size_clean()`); saving changes the label only, never the file or
  its link. An emptied box changes nothing. A file sitting on one of the
  position's sizes shows that size as text.
- **Send to {paper}** (2026-12-03, a button beside each paper on the month
  page): emails the paper "Mont Haus digital ads updated" with the paper, the
  month, the time of sending in Mountain time and a "View the ads" button to
  its page for that month (`mkad_sheet_email()`, `mkad_sheet_send()`; the
  post is `ad_action=send`). Who it goes to is typed in the To box
  (`mkad_emails()`, up to eight, every one a To); `MKAD_SHEET_CC`
  (marketing@monthaus.com) is always copied; From and Reply-To are the
  signed-in admin, so a reply reaches them. `mkad_sheet_message()` builds the
  PHPMailer message itself (UTF-8, several To), not inc/mailer.php's
  `send_email()`, which takes one To and sets no character set.
  `sql/ad_months_v4_send.sql` (run 2026-12-03; `marketing_ad_sheets.send_to`,
  `sent_at` UTC) remembers the addresses and shows "Sent {when}"; the code
  still guards for it (`mkad_sheet_remembers()`). A paper with no ads in the
  month is refused; a paper with no key gets one on its first send. The email
  carries no cost, payer or click count, as the page. `MH_AD_MAIL_DIR` in the
  environment (tests only) writes the message to that folder and sends nothing.
- **This update** (2026-12-03: "I somehow need to indicate to the paper's
  recipient which placement has been updated"): the Send form lists the
  paper's art for the month with a tick each and a Note box.
  `mkad_update_items()` makes the list from the rows the paper's page draws
  (key `c{art id}`, or `s{ad id}` for an ad whose art is to come or has no
  name); `mkad_changed_since()` ticks by itself what changed after the last
  send (the art's `updated_at` or its newest file; everything when nothing
  was ever sent). **The ticks are hers to change: what the paper is told is
  what was ticked, never what the page worked out.** Ticked art and the note
  go in the email under "This update" and, since `sql/ad_months_v5_update.sql`
  (run 2026-12-03: `sent_ym`, `sent_keys`, `sent_note`; `mkad_sheet_keeps_update()`),
  on the paper's page for that month until the next send: a "This update"
  box at the top (each item jumps to its position, `#pos-{buy id}`) and an
  Updated tag on each ticked ad. One time (`$now`) is printed in the email
  and stored, so both say the same minute. Posted keys that are not this
  paper's this month are dropped.
- **Original and 2x** (2026-12-03: the Vail Daily "requires two sizes
  (desktop and mobile) for the Marquee, 2x and original of all"). A position
  says so with the "Original and 2x" tick on Buys
  (`marketing_ad_buys.want_2x`); its art form then has two file boxes per
  size, `art[size]` and `art2[size]` ("970x250", "970x250 2x"), and a file
  from the second is marked `marketing_campaign_assets.is_2x`. **Which file
  is the 2x is the box she chose, never a "_2x" in a file name.**
  `mkad_file_rows()` pairs an art's files by size (label); the paper's page
  draws the original's row, then the 2x's, each with its own Download and
  View; a size with only one of the two has the one row (no "2x to come":
  the Parallax never has a 2x). The Size column (`mkad_size_text()`) is the
  file's label when that is one of the position's sizes; else the
  position's size when it has only one and the art only one original; else
  the label as typed; else the file's name. Never a size read out of a file
  name. **A 2x file carries its original's link** (`mkad_pair_links()`,
  run after every add and every Edit art save): one Target URL per size.
  Copy to next month
  carries `is_2x` (`mkad_copy_creative()`). `sql/ad_months_v6_2x.sql`
  (run 2026-12-03; `mkad_has_2x()` still guards for it) set the tick for
  the Vail Daily's positions. Files added before it, or through Other files,
  are plain files however they are named.
- **Times on the paper's page are Mountain time** (`mkad_when_mt()`): the
  database and PHP are UTC, and until 2026-12-03 "Updated ..." printed UTC.
- **A share** (percent and impressions) is shown only for a position bought
  as a number of impressions, as dollars over the position's rate
  (`mkad_share()`). Shares are typed in dollars.
- **The agent's Advertising tab** (`agent.php`) shows a month ad like any ad,
  under Active, Planned or Ended by its month, with "{Month} on Advertising"
  and "Edit on Advertising" in place of Edit, Duplicate, Share and the status
  box (its money has one shape; the month page keeps it). Mark Sent, Receipt
  and Delete stay. **A month ad's art has ONE home, the Advertising page**
  (Nikki, 2026-12-10: "Where should I upload a new size/new art? Should we
  just have one place for everything?"): on this tab its files are listed
  with Open, Copy, View and Download, and "Edit art on Advertising" stands
  where Add another size, a file's Edit and its Remove are for other ads.
  Ads that are not on the month page (print, older ads) keep those.
- **Not built:** the Digital Ads tool's "Add to placement" does not know about
  months; print and other ads are not on the month page; the agent portal
  lists one row per month (no grouping); no report across months.

Before changing any of it: `php tests/test_ad_months.php` (199 assertions,
loads the real functions) and `php tests/test_campaign_billing.php`. To try
the pages without touching live data (how it was tested, uploads included):
on the server, a private MariaDB under /tmp (`mariadbd --no-defaults
--datadir=… --socket=… --skip-networking --skip-grant-tables`) loaded from a
`mysqldump` (collations swapped to utf8mb4_unicode_ci), a real copy of the
code beside it with a stub `inc/db.php` that connects to that socket and a
stub `inc/site_sync.php`, the new SQL run there, and `php -S 127.0.0.1:PORT`
with an auto-prepend file that starts the session as an admin. Compare
`mh_agent_financials()` for every account before and after. Delete the whole
folder and stop both processes afterwards: it holds a copy of the live data.

## The agent roster (agents.php, rebuilt 2026-09-21)

A table by default, cards as an option (per-browser, localStorage, wrapped in
try/catch). Every row is shaped once in PHP (`$rows`) and both views render
from it with the same data-* attributes the script filters and sorts on.
"Needs attention" chips filter by `data-attn` (onboard, web_pending,
web_incomplete, balance); the Pipeline chip links out. Default order is
first name A-Z (Nikki, 2026-10-02; last name until then), tie on last name.
The search box is also a typeahead (2026-10-02): matching agents of ANY
status drop down under it (prefix matches first, 8 max), Down/Up/Enter opens
the profile, Escape closes; typing alone still filters the list. The
Onboarding tab was removed the same day (the checklist is on the Profile
editor; the Tasks column stays), so the tabs are Active / Inactive /
Archived / All. Onboard / Offboard /
Restore are `inc/agent_lifecycle.php` (mk_onboard, mk_offboard), which report
back what they did as a flash list. Archived intakes come from their own query
(the UNION arms join is_active = 1 only). The rules below about the UNION, the
early close, balances and initials() all still hold. The card notes that
follow describe the old card layout; the optional card view keeps its spirit.

### Teams (2026-09-22)
- `marketing_intakes.entity_type` 'agent' | 'team'; members in `team_members`.
- Any query that means "a person" (email/name matching, feed, listing credit,
  slugs) must append `mk_team_sql($conn[, $alias])` from inc/agent_roster.php.
  It returns '' until the migration has run.
- Team MLS IDs live as `is_alias = 1` identities on the credited members only (not
  every member: WB's is on Jonathan and Scott, not Sara), never on the team.
- Split a mixed team/person row with cron/split_team.php (see docs/AGENT_ROSTER_PLAN.md).
- **Teams are added and changed on `teams.php`** (2026-11-29, Nikki: "Add Team
  button, Select Brokers, functions like Weber Boxer Group"; the Teams button
  on the roster, any admin): team name, short name (`initials`, the portal's
  "WB Marketing" headings) and the brokers ticked, at least two, active agents
  only. The order ticked is `team_members.sort_order`. It writes only the
  team's `marketing_intakes` row and `team_members`, so a team made there
  behaves as Weber Boxer Group does everywhere those are read (Approvals'
  "Email to" ticks, the team section on each member's portal, billing, QR).
  It does not remove a team or give it an MLS id (an alias identity on each
  credited member, agent.php).
- **A team's listings page on the site** is the form's "Listings page" box
  (monthaus.com/{key}-listings; Add Team fills it from the name as it is
  typed, blank = no page). `inc/team_pages.php` keeps it in
  CREATIVES_DIR/roster/team_pages.json ({ team id: key }; never in `slug`,
  which means an agent's profile address) and `api/roster.php` sends
  `teams` ({ key, name, label, members: agent slugs in the team's order }).
  The site draws the page after its next agent sync and publishes all its
  teams back in api/boards.php, which is what `mk_site_teams()` reads (QR
  dropdowns, the Video tool's presenters): so a new team reaches those
  about an hour later, and it is still tied to its team account by MEMBERS.
  A key may not be anyone's web address or another team's (`tp_problem()`).
  A team with no key saved shows the page the site already has for the same
  members (Weber Boxer Group's), and saving keeps it.

### Roster statuses (2026-09-22)
- Active = with MH in the MLS; Inactive = `departure_detected_at` set (the sync
  never changes web_status, FUB or Hot Sheets for a departure; Nikki offboards
  by hand); Archived = offboarded. 'roster' / 'pending' are legacy, read as Active.
- Nikki can also mark someone Inactive by hand (status 'inactive': in the MLS
  under MH but not an active broker, e.g. the TC) by clicking the Active badge
  on the roster; clicking Inactive makes them Active again. The sync never
  writes status, so it sticks. Only MLS departures get the red dot and chip.
- "Onboarding" is only the marketing checklist (marketing_tasks category
  'onboarding'), never a status.
- **Hot Sheet subscriptions are automatic since 2026-12-09** (Nikki: Sierrah
  and Emma had never been subscribed and nobody knew). The hourly roster sync
  calls `mk_hs_auto_subscribe()` (inc/agent_lifecycle.php): an active agent
  with NO hs_subscribers row is subscribed twice a week in the areas of
  their Service areas ticks (`mk_hs_default_areas()`), to their monthaus.com
  address (it forwards; an Alt Email option was considered and dropped the
  same day). A row that exists is a decision and is never touched, so
  subscribers.php PAUSES an active agent's row where it used to delete it.
  An agent with no areas yet waits for them. The agent changes it on My
  Profile. The checklist item MK_HS_TASK ('Hot Sheets: Subscribe') still
  works by hand (mk_hs_subscribe; un-ticking calls mk_hs_pause) and is kept
  in step.
- Roster change emails: inc/roster_alerts.php, ROSTER_ALERT_EMAILS. Since
  2026-10-04 the email also has a "New board identities" table: an MLS ID
  attached to an EXISTING agent (matched by email or name, found under
  another brokerage, or promoted when the board moves them to Mont Haus),
  so a board going live or a feed gap closing shows up in Nikki's inbox.

### Bulk profiles
- cron/import_profiles.php: import/headshots, import/bios, import/profiles.csv →
  marketing_intakes; photos are written to agent-photos/ and referenced as
  SITE_URL . '/agent-photos/...', which is what api/roster.php counts as hosted.
- Fills blanks only unless --overwrite. --from-mls fills contact fields from mls_*.

### The agent page (2026-09-25)
- Overview is gone: Profile is the default tab and holds Contact, Social,
  Website, Headshots (with the crop), Bio, Board identities, Subscriptions,
  Tasks and the MLS mirror. ?tab=overview redirects to it.
- Hot Sheets: the card links to subscribers.php (frequency, pause, remove);
  only the first Subscribe happens on the agent page.
- subscribers.php is the marketing version of the hub's hot-sheets page.
  Unsubscribed is the person's own choice and is never undone there.
- agent-photos/ must belong to www-data or every photo save fails
  (mk_photo_perm_hint() says so in the error).

### The portal's type: Public Sans, not Jost (2026-10-22)
Nikki found Jost hard to read on the portal, so every sans-serif the portal
shows is Public Sans (`--mh-sans` in mh-theme.css, `--sans` in portal.css and
admin_tool_shell.php, `--mr-sans` in market.css, the Elevation planner and
its print/PDF, which embeds `assets/fonts/mh/PublicSans-VariableFont_wght.ttf`,
and the Google Fonts links in inc/_nav.php and inc/portal.php). The admin
pages were Public Sans already (the Able Pro theme). send.monthaus.com
follows the same rule. What keeps Jost, on purpose: the public website, and
the collateral the portal renders for the public with the website's brand
type (Instagram posts and stories in social_render.php, the listing flyer in
flyer_render.php, the Market Snapshot cards in market_card_render.php, and
send's outbound email templates). Change those only if Nikki asks.

### One place for agents (2026-09-23)
- **No per-agent Office (2026-10-05, Nikki).** The Office select on the agent
  page, the roster's office filter and the feed's `offices` (now always [])
  are gone: with agents on several boards it only confused. Service area is
  the one concept: on the site it decides the regional pages and which office
  address a profile shows (first region named; boards when blank). The
  `marketing_intakes.office` column and the roster sync's default-office
  write remain, unused.
- **Changing an agent's Web address is safe (2026-11-14, Nikki: "can I
  change their agent url without messing anything up?").** The moment the
  profile's Web address form changes a slug (agent.php, `update_web`), the
  address it had is written down by `fs_note_change()` in
  `inc/former_slugs.php` (a JSON store, CREATIVES_DIR/roster/former_slugs.json:
  intake id => old slugs; no table). The roster feed sends each agent's list
  as `former_keys` (an address anybody holds today left out), and the site
  301s every former address to the current one and uses it to recognise an
  agent it knows by nothing else (one with no MLS id yet). An address in use
  is nobody's former address: claiming one, or going back to an old one,
  drops it from every list. Only that form changes an existing slug; any new
  code that does must call `fs_note_change()`. The profile lists the old
  addresses under the field. Printed QR codes were never affected
  (qr.monthaus.com looks the current address up) and MH Send relinks by
  itself.
- agent.php has a Profile tab: website status/slug/sort/service area/FUB,
  headshot upload (inc/photos.php writes agent-photos/<slug>-<id>.jpg and
  <slug>-<id>-square.jpg since 2026-11-04, Nikki: every photo carries a
  unique identifier, the intake id; a nameless row is agent-<id>; before,
  <slug>.jpg, and a blank Web address became the key `agent`, so Sierrah
  Smith's and then Noah Sathre's photos shared agent.jpg and the site wrote
  his over hers. mk_slug_base() now returns '' for a blank. The files
  uploaded before carry the old names until cron/photos_add_ids.php --apply
  renames them, Nikki's yes; the site names its own copies with ITS agent
  id, so the numbers differ between servers. The <slug>-cutout.png files
  of the Social Media Plan are keyed by slug alone, unchanged), the URLs
  api/roster.php counts as hosted), the bio (moved from
  Assets), board identities (add/remove) and the Hot Sheet switch, which is the
  same thing as the MK_HS_TASK checklist item and keeps it in step.
- Colour: GD cannot read ICC profiles, so an Adobe RGB or Display P3 photo
  comes out oversaturated (red skin). mk_photo_srgb() converts it when Imagick
  is installed (assets/icc/sRGB.icc is the target profile) and otherwise saves
  it as-is and returns a note, shown on the agent page beside Saved.
- Two crop tools (mkCropTool in agent.php): the profile photo at 4:5, saved
  1200x1500, which is the shape of the website's broker cards, and the square
  at 600x600. The square is cut BEFORE the profile photo is rewritten, since
  both boxes were framed against the photo as it stands.
- The face crop is Cropper.js (CDN, same version as the site admin): pick a
  file or press "Crop from the profile photo", frame it, and the BOX is sent
  (crop_x/y/w/h + crop_src), with mk_crop_photo() doing the cut server-side.
  Do not go back to exporting the canvas: a photo hosted elsewhere taints it,
  toDataURL throws, and the save looks fine but writes nothing (2026-09-23).
  The data-URL path is still accepted as a fallback.
- agent.php also accepts ?slug=, so the site can link here without our row ids.
- site.monthaus.com/admin/agent.php is READ-ONLY: its save/status posts flash a
  notice and change nothing, the form is inside a disabled fieldset, and it
  links to marketing. Editing there used to be silently overwritten by the feed.
- PUBLIC_SITE_URL (inc/config.php) is where "view public profile" points.

### Current Listings on the agent page (2026-10-01)
- Read from `hs_listing_state` (Mont Haus listings in the site's Anyprop feed,
  refreshed by `cron/sync_hot_sheet_listings.php`), matched on the agent's
  `agent_mls_ids` (market + MLS id, alias/team ids included) as list or co-list
  agent; a team's page uses its members' identities. Statuses Coming Soon /
  Active / Under Contract / Pending, `in_feed = 1`; rentals labelled For Rent.
- Replaced the Spark-era sources: the `listings` / `listing_brokers` snapshot
  (frozen 2026-08-21, nothing refreshes it) and a live Spark v1 call that
  failed with HTTP 400 on every view and showed nothing. Those tables are no
  longer read by any page. A board not yet in the feed (Vail) shows nothing.
- The ad URL builder's listing choices are the listings' pages on the new site
  (feed URLs follow the site's address, so they become monthaus.com at
  go-live); its old Lofty `listing-detail/` links are gone.

### Pocket listings (2026-10-14)
- Off-MLS listings cannot come from `hs_listing_state` (the feed never has
  them), so they are entered by hand on the agent page, under Current
  Listings: `pocket_listings` (sql/pocket_listings_v1.sql; `$has_pocket` =
  `mk_table_exists()` guards everything): address, city, price, beds, baths,
  sq ft, for-rent, status (Available / Under Contract / Sold / Withdrawn),
  admin-only notes, and an optional photo stored like a creative
  (`mk_store_creative('photo')`, images only, a PDF is refused) and served by
  `creative.php?pocket=` here and `portal/asset.php?pocket=` on the portal
  (owning account only). Handlers add_pocket / update_pocket / pocket_status /
  delete_pocket in agent.php; the card carries a green "Pocket" chip and a
  status select; edit forms sit under the grid. Admins only until
  2026-12-21; **since then an agent adds and changes their own** on the
  portal's My Listings (`portal/listings.php`, action `pocket_save`: the
  same fields without the notes, which that page neither shows nor writes;
  a new one is saved for the person or, with "For", one of their teams; a
  row may be changed when its `intake_id` is one of the context's ids;
  Sold or Withdrawn takes it off the portal and leaves it here).
  The portal's My Profile shows Available and Under Contract ones after the
  MLS listings (`portal_pocket_listings()`, badge "Pocket listing", "Not on
  the MLS or the website.", never the notes). Nothing public reads the
  table: not the roster feed, not Hot Sheets, and not the Templates tools
  (Nikki said no in October; on 2026-12-21 she asked for pocket listings in
  the templates: built and tested the same day, then HELD at her word ("I
  need to think about it more"). It waits on branch `pocket-templates`
  (commit 0fa03a8, taken back out of `main` so `main` matches the server;
  to land it, revert that revert on `main`, then deploy its 23 files
  together with her OK). When the property later lists on an MLS its feed card
  appears on its own; mark the pocket row Sold or Withdrawn by hand (no
  address auto-hide: the two can legitimately overlap for a day).

### Website order and title line breaks (2026-09-29)
- `website_order.php` (admin only, "Website Order" button on the roster) sets
  the public broker grid's order by dragging. It shows approved, active,
  non-team agents four across, in the site's order (`sort_order`, then name).
  The drag is hand-written HTML5, no library, on purpose (a CDN outage once
  cost the agent page its crop tool); arrow buttons do the same for touch.
  Save writes `sort_order` 1..n in one transaction, ignoring ids not currently
  on the site, then offers "Sync to Website" (`mk_site_sync()`). It pushes
  nothing itself. The per-agent `sort_order` box on `agent.php` still exists.
  It is an `mk_team_sql()` caller, so it belongs in the leadership/staff audit.
- The title on `agent.php` is a 2-row textarea: a newline means "break the
  broker card here". Saving normalises `\r\n`, trims around each break and
  collapses blank lines; the profile shows it with `nl2br`. `api/roster.php`
  passes the newline through, and the site's `agent_title_html()`
  (`webroot/_roster.php`) applies the same normalisation and `nl2br`, so the
  public cards break in the same place.

## The agent roster card

`agents.php` cards carry: avatar, name (the link to the profile), MLS badges,
then one bottom row — open-tasks badge and balance marker on the left, Archive
floated right.

**Removed over successive passes:** the Profile button and the intake pencil
(the name is the link, and `intake.php` is the superseded form), then the status
chip. Whatever is added back, keep the bottom row to a single line.

**The status chip is redundant, not missing.** `$avatar_bg` already encodes
status by colour — black active, orange pending, grey archived, pale grey
no-intake — so the chip said ACTIVE on nearly every card and repeated what was
already on screen. If a status ever stops being distinguishable by avatar
colour, that mapping is the thing to fix, not the chip to reinstate.

Cards without an intake keep their own `.card-actions-row` with Create Intake
and the roster-record pencil: those are real actions, not decoration.

**The name comes from `COALESCE(mi.agent_name, r.name)`.** The marketing record
wins where there is one. `office_roster.name` is overwritten from Spark at 03:00
nightly, so a name corrected there silently reverts — and `agent.php` has always
shown the intake's name, so the roster and the profile disagreeing about the
same person was the visible symptom.

**Both arms of that UNION must select the same columns in the same order.**
Adding one to either without the other is a fatal query error that takes the
landing page down.

### Colour split on the badges

Open tasks are **blue**; a balance due is **orange**. Tasks are work in
progress, money is the thing to chase. Sharing one colour would have made the
badge that matters indistinguishable from the one that usually doesn't.

The balance badge is a **marker, not a figure**: a small `$` circle, no amount.
The roster is for scanning, and the number belongs on Billing where it can
actually be acted on. The amount stays in the `title`, so hovering answers "how
much" without a click.

It appears only when something is owed, links to `billing.php`, and uses the
same definition of outstanding as that page — every unpaid month's broker
total, via `mh_agent_financials()`. One function, so the badge and the Billing
page cannot quote different numbers.

That does mean a `mh_agent_financials()` pass per agent on the landing page.
There is no cheaper aggregate: a month's charge depends on billing mode, the
calendar and per-month overrides, so it cannot be reduced to a `SUM` over a
column. If the roster ever feels slow, that is where to look first.

### Avatar initials

Derived as first-letter-of-first-word plus first-letter-of-last-word, unless
`marketing_intakes.initials` is set. Deriving is right for a person and wrong
for anything else — "Weber Boxer Group" gives WG — so the override exists to be
typed into the Initials box on the Overview tab. Blank means keep deriving.

`initials()` is defined identically in `agents.php` and `agent.php`. They must
stay in step: the roster card and the profile show the same avatar for the same
person, so a divergence is immediately visible and reads as a data bug.

## agent.php closes its connection early too

`agent.php` calls `$conn->close()` (line ~1090) after loading everything and
before rendering. Any database call in the template (`mk_column_exists()`
included) is a fatal that cuts the page off at that point, taking every
script below it (crop tools, Quill, the stepper). It happened on 2026-10-02:
the Leadership card checked a column while rendering and every agent page was
truncated for about 4 minutes. Compute flags like `$has_leadership` above the
close.

## agents.php closes its connection early

`agents.php` calls `$conn->close()` right after loading the roster, well before
the page renders. **Anything added below that line which touches the database is
a fatal**, and the message is a good one:

```
PHP Fatal error: Uncaught Error: mysqli object is already closed
```

The balance-badge block was written below it and every page load 500'd. Both
the balance queries and `mh_agent_financials()` now sit above the close, with a
comment there saying so.

If a new feature needs data on this page, gather it before the close rather
than moving the close down — the close is early on purpose, so the connection
is not held open through rendering.

### The render harness must fail the same way the server does

That bug shipped because the stub `mysqli::close()` in the test harness was
`return true;` and nothing more, so the harness rendered the broken file
perfectly. Real mysqli throws on **any** use after close.

The stub now sets a flag in `close()` and every `query()`/`prepare()` checks it.
Verified both directions: the old ordering throws in the harness, the fixed one
renders. When adding to that stub, put the method on the right class — `mh_stmt`
also has a `close()`, and the first edit landed there instead of on `mysqli`.

**The general rule:** a stub that is more forgiving than the real thing is worse
than no stub, because it converts a crash into a pass. Make stubs strict.

## Deploying a page before its migration

`inc/schema.php` provides `mk_column_exists()`, and both `agents.php` and
`agent.php` use it to guard the `initials` column. This is not defensive
programming for its own sake — both failure modes are **silent**:

- `agent.php` builds one UPDATE from every posted field and does
  `if ($s) { ...execute... }`. An unknown column makes `prepare()` fail, so the
  write is skipped entirely and the page still redirects saying "saved". Every
  edit on that form quietly stops working.
- `agents.php` names the column in its roster query. A failed query leaves
  `$agents` empty, so the page renders perfectly with no agents on it.

Neither shows an error to anyone. Guarding costs one `information_schema`
lookup, cached per request.

The guard is scaffolding for the deploy window, not a permanent abstraction —
once a migration has been applied everywhere, the guard around it can be
removed.

## Corporate Marketing: the company's own account (2026-11-30)

Nikki: "Do I have a spot in my Admin Marketing Portal to manage Corporate ads
and collateral? ... especially for creating UTM target URLs for Corporate
digital ads and managing creative." Until then every ad, order and tagged
link belonged to an agent or a team.

- **One `marketing_intakes` row of type `corporate`**
  (`sql/corporate_account_v1.sql`: the enum value and the row, "Mont Haus
  Corporate"). `mk_account_type()` and `mk_corporate_account_id()` are in
  `inc/agent_roster.php`. Admin Home's **Corporate Marketing** card
  (`corporate.php`, drawn once the row exists) opens it on `agent.php`.
- **`agent.php` with `$is_corp`:** the tabs are Ads, Collateral, Costs (the
  Financials panel), Assets and Notes. No Profile, Tasks or Approvals, no
  checklist seeded, no View portal, no listings or pocket listings, no ad
  shared with an agent, no "Agent Listing" in the Target URL Builder. The
  same Ads and Collateral forms otherwise, so a change to either reaches the
  company's account too.
- **Mont Haus always pays.** `mk_who_pays_fields()` posts `mont_haus` in a
  hidden field instead of the choice, and the POST handler forces it (on the
  ad, the order and each month, and drops split amounts, paid directly and
  shares), so nothing on this account can be billed to anybody.
- **It is not an agent anywhere else.** `mk_agents_only_sql()` already keeps
  it out of the roster feed, MLS matching, Hot Sheets, the Pipeline and the
  crons. The places that name staff to leave them out name it too: the
  roster (`agents.php`), Billing, the invoice split picker, Portal Users, the
  share-an-ad pickers, the agent portal (refused). The QR Codes account list
  leaves it out. A new list of accounts must decide the same way.
- **The Target URL Builder takes any address (2026-12-01).** Nikki: "Remove
  this limiter. I should be able to put any URL I want." Its second
  destination is "Any URL": a full `http(s)://` address is used as typed,
  on any site; anything else is a page on monthaus.com. Tags set in the
  builder replace the same tags already in the address, the rest of its
  query stays and a `#section` stays last. (Every ad form, not only the
  company's.) The site can only count clicks that land on monthaus.com.
- **No Art file link or Art label on an ad's form (2026-12-01)**, "unnecessary
  fields": the art is the uploaded file. `mk_art_fields()` carries what an
  older ad has in hidden fields so a save does not wipe it. "Add another
  size" keeps one text box, Size, which tells the sizes of one ad apart.
- **Its ad cards (2026-12-08):** a month ad's card names its position beside
  the paper ("Vail Daily · Run of Site"; `_position`, from
  `marketing_ad_buys.name`, on every account's month ads), and on the
  company's account the list of art files is shut until opened
  (`details.ad-fold`: "Art 14 files"). Nikki: "show me the insertion name ...
  and collapse or hide the art/sizes list by default".
- Not built: the company's account in the Digital + Print tool's "Add to
  placement" (its picker lists agents), in a split invoice, or as a QR code's
  owner; a report across agents and the company.

## Linked collateral orders are one shipment (2026-11-16)

Nikki: "If two pieces of collateral are linked ... I shouldn't have to update
the shipping status on both." `inc/collateral_shipping.php`:

- **Linked** = the "Billed with" group on one agent (the order holding the
  cost and the orders pointing at it). Saving any order of a group copies its
  `status`, `tracking_number`, `tracking_url` and `delivered_at`
  (`MK_SHIP_FIELDS`) to the others (`mk_coll_share_shipping()`, called by
  agent.php's `update_collateral_order`). An order that is being linked **in
  that save** takes the group's four fields instead, so a blank new order
  cannot reset a shipment that is already on its way. Unlinked, an order is on
  its own again. The values are stored on every order, so the Collateral tab,
  the portal and the accounting email need to know nothing about groups.
- The edit form says "Same shipment as ..." when the order is in a group, and
  a save that changed another order says so in the flash.
- **Carrier** on the order form (FedEx, UPS, USPS, or "Link as entered"): a
  picked carrier makes `tracking_url` from the number on save
  (`mk_tracking_link()`), replacing what is in the field. The carrier is
  chosen, never worked out from what the number looks like (no guessing), and
  it is not stored: the form shows a carrier when the stored link is exactly
  the one that carrier makes for the stored number, else "Link as entered",
  which leaves a pasted link alone. A number with no link still opens a web
  search, on the admin card and on the portal.
- An invoice split across agents (`order_split.php`) is separate: its orders
  carry `vendor_invoice_id`, never `billed_with_order_id`, and it fans out its
  own shipping fields.
- `tests/test_collateral_shipping.php` covers the link, the carrier shown and
  the grouping; the database half was checked with two throwaway orders.
- Open question (asked 2026-11-16): laying the Collateral tab out by order
  with the items inside it, instead of by item type.

## File fields that already have a file (agent.php, 2026-11-16)

Nikki: "My eye immediately sees 'No file chosen' and I forget to look to the
right where it says current." `mk_file_field()` in `agent.php` draws every
replaceable upload (an order's proof and receipt, an advertising creative's
image): with a file on record the field shows **Uploaded**, the file's name
as a link and a **Replace** button, and the file picker is hidden until
Replace is pressed (it opens the picker; "Keep the current file" clears and
hides it again). With no file it is the plain picker. A new upload field on
that page that can hold an existing file goes through the same function, so
an uploaded file never sits beside an input that reads "No file chosen".

## Billing — the collections page

`billing.php` has three tabs, and only the first is a collections view.

| Tab | Question | Scope |
|---|---|---|
| **Due from agent** | What needs doing next | Active agents; settled months older than last month drop off |
| **Monthly breakdown** | What did each month cost, and who absorbed it | Every month, every agent, former included |
| **Agent totals** | Where does each relationship stand overall | All time, every agent, former included |

### Every tab comes from one pass, and the scopes must not be crossed

`mh_agent_financials()` already returns `broker`, `mh`, `unassigned` and the item
list per agent-month. Billing used to read `broker` and discard the rest, so all
three tabs and the breakdown modal came from data the page was already computing:
no new query, no migration.

The trap is scope. Tab 1 filters twice — settled months older than last month are
hidden, and only active agents are listed. Both are right for a to-do list and
wrong for a total:

- Build the all-time figures from tab 1's filtered set and **"covered by Mont Haus
  to date" shrinks every time a month is marked paid**.
- Carry the `is_active = 1` filter into them and **every offboarded agent's spend
  silently vanishes** from the company's own numbers.

So tabs 2 and 3 are computed from `$fin['months']` *before* the tab-1 filters run,
the intake query no longer filters on `is_active`, and each tab decides for itself.
Former agents appear on tabs 2 and 3 with a **Former** tag. The render harness
marks every month paid and asserts the Mont Haus totals do not move.

### Three columns, never two

Agent / Mont Haus / **Undecided**. A line whose Who Pays is unset belongs to
neither party — `mk_fin_split()` deliberately keeps it visible rather than letting
it skew a total. Folding it into either column overstates that column by exactly
that amount and hides work that still needs doing. The column is always rendered,
even at zero.

Mont Haus's share has **no paid state**, and none should be invented for it. It is
absorbed, not invoiced — spend, not a receivable. Only the broker figure has
`billed_at` / `paid_at` in `marketing_billing_months`.

### Paid directly by agent (2026-11-16)

Nikki: "If an agent is paying for their own collateral and uses their own
credit card, I need to mark 'already paid' ... so MH doesn't bill them again."
A tick under Who Pays on a **collateral order** (`paid_direct`,
`sql/collateral_paid_direct_v1.sql`), offered while the agent has a share
(Who Pays is Broker or Split) and stored as 0 otherwise.

- `mh_agent_financials()` reports that share as **`direct`, not `broker`**
  (item, month and grand totals all carry `direct`). `broker` stays "what
  Mont Haus bills": Due from agent, Outstanding, the roster's balance marker
  and the invoiced snapshot read `broker` alone, so a reader that has never
  heard of `direct` can only bill less, never twice. Keep it that way: do
  not fold `direct` into `broker`.
- A reader that shows what the agent **spent** adds it back: the portal's
  "You paid" (Spend, the home card, an order's line: "You paid $X directly")
  and the agent's Financials tab ("Paid Directly by Agent", and the line's
  Broker cell reads "$X paid directly").
- Billing: a "Paid directly" chip on the month's row, the amount in the
  breakdown pop-up's Agent cell but not its total, and a **Paid directly by
  agent** column on the Monthly breakdown and Agent totals tabs that appears
  only once some agent has such an order. Month total = the four columns.
- The Send to Accounting email says the agent paid the vendor and not to
  bill them.
- **Ads and memberships too (2026-12-08;** Nikki: "like Collateral has. This
  way I have a record of an advertising buy, even if they pay with their own
  CC"; `marketing_campaigns.paid_direct`, `sql/campaign_paid_direct_v1.sql`).
  The same tick under Who Pays on the ad's form (`mk_who_pays_fields()`,
  fourth argument) and on a month ad's Edit form (advertising.php, saved by
  `mkad_slot_save()`). `mk_fin_direct()` (inc/financials.php) is the one
  place a share moves from `broker` to `direct`, for the money function and
  for `mkad_slot_cost()`; every month of a ticked ad is treated the same.
  The month page says "Paid directly by agent" and totals it apart from
  Agents. The tick is NOT carried by Duplicate, Share or Copy to next month:
  whether an agent paid a given buy themselves is ticked on that buy.
- Everything is behind `mk_column_exists()`, so the code was deployed before
  the migration and did nothing until it was run.
- `tests/render_billing.php` has the cases (what is owed does not move; an
  invoice for the billable figure does not read as changed);
  `tests/render_portal.php` has the agent's side.

### The tab lives in the URL

`?tab=due|monthly|agents`, validated server-side with a fallback to `due`.
Switching tabs is client-side (all three panels are already rendered) and updates
the URL via `history.replaceState`, so a reload — or the Billed/Paid checkboxes,
which POST and redirect — comes back to the tab you were on. The **Show settled
history** link carries the tab too.

### The amount is the breakdown trigger

Every month row's amount opens a `<dialog>` listing what the month is made of,
with each line's own three-way split. It replaced the "This cycle" chip, which
only ever meant "not old, not billed" — something the absence of the other four
chips already says — while occupying the one part of the row that could carry
something useful. The trigger is on **every** row, not just the ones that used to
show that chip: "what is this made of" is the same question in any state.

The dialog is filled from JSON embedded in the page, not from an endpoint — an
endpoint would re-run `mh_agent_financials()` to return figures the browser is
already holding. Only months that reach tab 1 are included, since that is the only
place the modal opens from.

Style note: `.bl-amt-btn` is `inline-block`, never `width:100%`. Full width puts
the dashed underline across the whole cell, so the rule starts well left of the
number and reads as a stray line rather than an affordance.

### The spreadsheet link

`ADVERTISING_SHEET_URL` in `inc/config.php` points at the SharePoint digital
advertising workbook, linked from the top of the page. Config rather than
hard-coded because SharePoint share URLs carry a token in `?e=` and get
regenerated when a link is re-shared — that should be a config change, not a
code edit.

`billing.php` renders it behind `defined()`, so publishing the page against a
stale `config.php` drops the link rather than fataling. Both directions were
rendered and checked.

### It computes nothing

Every figure comes from `mh_agent_financials()` in `inc/financials.php`, the
same function that renders an agent's Financials tab. That extraction is the
whole reason the page is safe to have: two implementations of "what does this
agent owe" would eventually disagree, and the first sign of it would be a
broker holding an invoice that does not match the screen.

`marketing_billing_months` stores **state only** — `billed_at`, `paid_at`, who
ticked them. It does not store what an agent owes.

### `billed_amount` is the one stored figure, and it is not a duplicate

It is the total frozen at the moment BILLED was ticked: what the invoice
actually says. If the underlying campaigns later change, the two disagreeing is
the useful signal — an invoice is out in the world for the old number. The page
shows both and flags it rather than quietly adopting the new one.

Unticking BILLED clears the snapshot, because a frozen figure attached to a
month nobody has invoiced is worse than none.

Ticking PAID on a month that was never invoiced stamps `billed_at` too. A paid
month that was never billed would be a hole in the record.

### The five states

| State | Condition | Colour |
|---|---|---|
| Paid | `paid_at` set | green — hidden entirely once 2+ months old |
| Invoiced | billed, unpaid, this month or last | yellow |
| Overdue | billed, unpaid, 2+ months old | red |
| Not invoiced | unbilled, 2+ months old | amber |
| This cycle | unbilled, this month or last | grey |

**Red and amber are deliberately different colours.** Red is "they owe us and
it is late" — the broker's move. Amber is "nobody has invoiced this" — ours.
Same urgency, different owner, and the page is only scannable if the two piles
are distinguishable at a glance.

An agent with no visible months is omitted from the page completely.

### bm_age() — plain integers, never DateTime::diff()

The first version used `DateTime::diff()` and got the **sign backwards**: every
past month returned negative, so `$age >= 2` was never true and nothing could
ever turn red or amber. The page looked perfectly normal. It was caught only by
printing the ages for a range of months and comparing them to what they should
be.

`(year * 12 + month)` subtraction has no sign to get wrong. Leave it alone.

## Splitting one invoice across several agents

`order_split.php`. A vendor bills the discount, the rush fee, the shipping and
the sales tax **once**, at the bottom of the invoice, however many agents' signs
are on it. Entering only each agent's line-item total therefore under-states
every one of them, and the order never reconciles to the card statement.

Oakley IND-650292 is the case it was built from: $2,368.40 of merchandise
charged as $3,647.04. Every $1.00 of sticker price actually cost $1.54.

### It changes nothing downstream, and that is the point

`marketing_collateral_orders.cost` is already the one number the rest of the app
reads — `mh_agent_financials()` derives the Financials tab, `billing.php` and the
roster balance badge from it and from nothing else. `order_split.php` writes the
**landed** cost into that field, so every downstream surface is correct with no
edit to any of them.

That is why this is a new page plus one migration rather than a change to the
money. If a future version needs to touch `inc/financials.php`, stop and ask why
— the reason it does not is load-bearing.

### The rule

Every bottom-of-invoice line is allocated pro-rata by each row's share of the
merchandise subtotal. One percentage drives all five adjustments, so there is no
line on which anyone could argue one agent was favoured, and no per-line
judgement to be made differently next time.

`mh_invoice_allocate()` in **`inc/invoice_split.php`** is the whole of it. That
file queries nothing and echoes nothing, so the test suite tests the real
function rather than a copy — unlike `test_campaign_billing.php`, which has to
regex it out of `agent.php`.

Two things in that file worth knowing before changing it:

- **Tax needs no rate, and none is stored.** Merchandise, discount and rush are
  all split by the same share, so whatever combination of them the vendor's
  taxable base is, that base splits by the same share too. Allocating tax by
  share is therefore *exact*, not an approximation. The **THE TAX BASE
  INDEPENDENCE** section of the test proves it against three different candidate
  bases and is what fails if somebody "improves" the tax line into something
  that needs to know which one is right.
- **`grand_total` is the authority, not the sum of the parts.** It is the number
  on the card statement. Rounding five allocations across three rows leaves the
  sum a cent or two out, and that residual is assigned to the largest row so the
  costs always sum to it *exactly*. When the entered charges do not add up,
  `reconciles` comes back false and the page refuses to save — it must never
  absorb a mistyped figure into whoever happens to be biggest.

### The house line

Merchandise belonging to no agent — generic office stock, like the 20 unbranded
Open House signs on IND-650292 — goes on the house line. It is **in** the
allocation pool but is never written to anybody, and only its merchandise figure
is stored, on `marketing_vendor_invoices.house_merch`.

Both halves of that matter:

- Leaving it **out of the pool** would make the agents absorb the freight and tax
  on signs that were never theirs. On IND-650292 that would have charged two
  agents 74% more than they owe.
- **Not storing it** would mean the agent rows no longer add up to
  `merch_subtotal`, so reopening the invoice would either refuse to load its own
  saved data or silently inflate everyone's share.

### Splitting an order that is already entered (2026-12-07)

Nikki: "I need to be able to do this after the fact; after I've already
entered an order for one agent." Every collateral order card (agent.php) has
**Split with Agent(s)**, which opens `order_split.php?from_order={id}` filled
from that order: its vendor, number, date, status and tracking, its cost as
both the merchandise subtotal and the grand total, and one line for its
agent. She picks the other agent(s) and types each amount or presses **Split
equally** (the subtotal less the house line, in equal parts over the lines
with an agent; odd cents to the first lines). The spare lines start with the
order's type, label and who pays.

- On save the order **joins** the new invoice as its own agent's line: it
  keeps its id, notes, proof, receipt and Sent to Accounting stamp, and its
  cost becomes its share. Each agent added gets an order of their own with
  their own copy of the receipt, the proof and the Final Files link
  (`os_split_source()`, `$from_src`, `$joining` in order_split.php). The
  order's receipt becomes the invoice's unless a new one is uploaded.
- The save is refused unless the order's line is still on the form under its
  own agent: without it the order would keep its full cost beside the new
  lines and the money would be counted twice.
- Not offered on an order that is Billed with another, has no cost, or is on
  the company's account. An order already on an invoice shows **Open the
  Split** instead, and `?from_order=` for it redirects to that invoice.
- **Who Pays "Split"** (the agent and Mont Haus share an order) is not a
  choice on a line, but an order that already has it keeps it and its two
  amounts move in step with the new cost. Before this a re-saved invoice
  set such an order to "not decided".
- The order was probably sent to accounting at its full cost: Resend to
  Accounting on either agent's card lists every order on the invoice.
- Advertising has had this since 2026-10-05: Share on a placement.

### `billed_with_order_id` does not combine with this

Two mechanisms, opposite directions, and an order must never carry both:

| Column | What it does |
|---|---|
| `billed_with_order_id` | de-duplicates a combined purchase inside **one** agent's record — the order holding the cost reports it, the linked ones contribute $0 |
| `vendor_invoice_id` | divides one invoice **across** agents — every row carries its own true share |

An order with both set is counted as zero by `mh_agent_financials()` while still
holding an allocated cost, so the money would vanish from Financials with nothing
on screen saying so. `order_split.php` therefore clears `billed_with_order_id` on
every row it writes, and refuses to adopt an order that already has one set.

### What it writes, and what it leaves alone

On an order it owns it writes `type`, `label`, `qty`, `cost`, `merch_amount`,
`vendor`, `vendor_url`, `order_number`, `ordered_at`, `paid_by`, `status`,
`tracking_number`, `tracking_url`, `vendor_invoice_id`.

**Fulfilment is invoice-level, not per line.** `status`, `tracking_number` and
`tracking_url` are entered once in the invoice header and stored on
`marketing_vendor_invoices`. One invoice is one shipment — the vendor makes it
together and sends it in one box — so a status per agent line would be the same
value typed several times and free to disagree with itself. They are then copied
onto **every** collateral order the split writes, so the Collateral tab still
shows tracking per order: entered once, fanned out.

The consequence is deliberate: editing one order's tracking on the Collateral tab
and then re-saving the invoice here overwrites it. If a shipment ever genuinely
arrives in two boxes, that is the assumption to revisit.

Status defaults to **`ordered`**, not `pending`. An invoice being typed here is
one that has been placed; defaulting to `pending` would mark every order on it as
not yet ordered.

It does **not** write `delivered_at`, `file_url` or `notes` on an existing order.
Those are not on this form, so writing them would blank them. `notes` is written
on INSERT only, where there is nothing to lose.

### The lines table sizes with min-width, never width

Nine columns, each with a `min-width` floor, and `table.os-lines` carrying a
`min-width` of **at least the sum of those floors plus 8px-a-side padding**
(currently 1140px).

`width` on a `<th>` is a suggestion the table overrules to make columns fit, and
it takes the space from whichever column holds the *narrowest content* — which is
Qty. A `width:70px` Qty column rendered about 20px wide once two more columns were
added. `min-width` is a floor the table cannot go under, so it overflows into
`.os-table-scroll` instead of crushing a cell.

Leaving the table's own `min-width` stale has the same effect as a bare `width`:
the table compresses to that figure and overrules every column floor together. The
render harness asserts all three — no bare `width=` in the header, nine columns,
and the table floor covering the sum.

Measured, not eyeballed: Qty's input is 116px at every width from 390px to 1440px,
the table scrolls inside its wrapper below 1280px, and the page never scrolls
sideways at any width. Note when using Playwright for this that `newPage()` takes
`viewport`, not `viewportSize` — the wrong key is silently ignored and every
reading comes back at the default 1280px, which looks like a clean result.

Deleting an invoice record **keeps** the collateral orders and their costs — the
orders were really placed, and an agent's history should not disappear because
the invoice record was tidied up. They are unlinked instead.

### Receipts are copied per order, not shared

Each collateral order gets its **own physical copy** of the invoice receipt.
`agent.php`'s `delete_collateral_receipt` physically unlinks the file, so three
orders pointing at one filename would mean clearing the receipt on one agent
silently breaking the link for the other two. A few duplicated PDFs is the better
trade. `receipt.php` also takes `?invoice_id=` for the invoice's own copy.

### Send to Accounting (2026-11-06)

Every collateral order card (agent.php, Collateral tab) has a "Send to
Accounting" button: it emails `ACCOUNTING_EMAIL` (inc/config.php,
accounting@monthaus.com) the order's details, who pays, the other orders on
the same receipt (Billed with on the same agent, or an order_split.php vendor
invoice across agents, each with its cost and the combined figure, because
accounting books per agent and one invoice must not read as new money each
time), the notes, the receipt file as an attachment, and an "Open in Billing"
link to billing.php?tab=agents (accounting has admin logins). Subject:
"Marketing Order Receipt: {agent}". Built and sent by
`inc/accounting_mail.php` through `send_email()` (inc/mailer.php, which took
an optional `$attachments` list that day) from marketing@monthaus.com
(`ACCOUNTING_FROM_EMAIL`, Nikki 2026-11-06); the signed-in admin is CC'd so
they hold the same copy. The browser asks first when the order has
no receipt ("Send anyway?") and again when it was sent before. On success
`accounting_sent_at` / `accounting_sent_by`
(sql/collateral_accounting_v1.sql) are stamped and the card shows "Sent to
Accounting mm/dd/yyyy"; until that SQL has run the button is hidden. The
look is the Aspen header band in the slate scheme
(assets/images/email/header-aspen-slate.jpg, Nikki's file; the B2B tool's
own header-aspen.jpg is still the sepia tone) over one white card in the
portal palette. Collateral only for now; Nikki
may extend it to advertising placements later.

### The JavaScript is a second implementation, and is labelled one

The live preview at the bottom of `order_split.php` is a transliteration of
`mh_invoice_allocate()`, kept because a server round-trip per keystroke cannot
move the figures as you type. It decides nothing: Save recomputes in PHP and the
page redisplays the server's numbers. Change one, change the other in the same
commit. Note `r2()` there — PHP's `round()` is half-away-from-zero and JS's
`Math.round` is half-up, which differ on negatives, and the discount line is
always negative.

### Before changing any of it

```bash
php tests/test_invoice_split.php     # 70 assertions — the arithmetic
php tests/render_order_split.php     # 29 assertions — the rendered page
```

The render harness builds a sandbox in the temp directory with a **strict** stub
mysqli: `close()` sets a flag every `query()`/`prepare()` checks, `bind_param()`
throws when the type string and the argument count disagree, and an unfixtured
SQL statement **throws** rather than returning no rows. A stub more forgiving
than the real thing converts a crash into a pass — see the `mysqli::close()`
story above. It runs the page under `php -n` so that ext/mysqli is absent and the
stub class is the only one defined.

The entry points are the top of the Collateral tab in `agent.php` and the header
of `billing.php`. Deliberately **not** the top nav: the main nav is five fixed
quick links (see "Admin Home and the main nav") and its breakpoint is measured
against them.

## Spark MLS API — v1 vs RESO OData

The agent keys stored in `office_roster.agent_key` / `vail_agent_key` are
**Spark v1 account UUIDs** (26 digits, e.g. `20090111180204477889000000`).

RESO OData's `ListAgentKey` is a *different* value. Filtering OData by a v1
account UUID returns HTTP 200 with zero results — it fails silently rather than
erroring, so it looks like "this agent has no listings."

To find listings for a stored agent key, use v1:

```
https://replication.sparkapi.com/v1/listings?_filter=(ListAgentKey Eq 'KEY' Or CoListAgentKey Eq 'KEY')&_expand=Photos
```

v1 uses capitalised operators (`Eq`, `And`, `Or`) and returns `D.Results[].StandardFields`.
OData uses lowercase (`eq`, `and`) and returns `value[]` with flat fields.

`https://replication.sparkapi.com/v1/accounts/<key>` confirms whether a value is
a valid v1 account id, and returns the agent's name, MlsId and office.

Spark is retired (2026-10-01): `mls_key_debug.php` was deleted, and nothing in
the app calls Spark any more (agent.php's listings and intake.php's member
lookup were the last). The notes above are kept for reading old code.

**Deleted 2026-10-19, before the portal opened to every agent** (the go-live
audit, docs/HANDOFF-portal-go-live.md): `spark_debug.php`,
`cron/sync_mh_brokers.php` and `cron/sync_roster.php`, the `SPARK_ACCESS_TOKEN`
/ `VAIL_SPARK_ACCESS_TOKEN` placeholders (with `VAIL_OFFICE_MLS_ID` and
`ASPEN_OFFICE_ID`, which nothing read either) in deploy/db.sample.php, and the
unused `HUB_URL` in inc/config.php. The live token defines sit in the server's
`inc/db.php` (git-ignored) and go with the same deploy. Why it could not
wait: sync_mh_brokers.php carried both Spark access tokens as trailing
comments on its two `'token' =>` lines, so **the tokens remain in git history**
(every commit up to e8eeac8). Treat them as exposed: the Spark (FBS) account
should be closed with the vendor, which is Nikki's job, not a code change.

The same day the two remaining senders on the hub domain moved off it:
forgot-password.php and the fallback in inc/mailer.php now send as
`noreply@monthaus.com` (was noreply@monthausint.com; hotsheet@ and portal@
already sent through SendGrid from monthaus.com, so the domain is verified).

## Contacts

- **Nikki Boxer** — `nikki.boxer@monthaus.com`. Use this for any alert,
  notification, or default recipient in these tools. Not `nikki@monthaus.com`.
- **Jean-Michel Drai** — managing broker. Broker record email is
  `jm.drai@monthaus.com`; `tc@monthaus.com` is the Paperless Pipeline admin /
  transaction-coordination account and is not an agent.

## Server paths (Lightsail)

This site runs on its own AWS Lightsail instance in `us-west-2`.
Nothing here is SiteGround — do not carry over paths or assumptions from the hub.

Debian, Apache, PHP — the **Lightsail LAMP blueprint**, which is AWS's own
since the Bitnami blueprints were retired. Standard Debian layout; ignore any
tutorial that mentions `/opt/bitnami` or the `bitnami` user.

```
ssh user   admin
web root   /var/www/marketing.monthaus.com   (pages only)
includes   /var/www/marketing.monthaus.com/inc/   (db.php, sso_config.php)
receipts   /var/www/receipts              (RECEIPTS_DIR — outside the web root)
creatives  /var/www/creatives             (CREATIVES_DIR — outside the web root)
cron logs  /var/log/mh-marketing/
services   systemctl (apache2)
```

Nikki deploys over SFTP from Nova; Claude Code deploys with `scp` over `ssh
mh-marketing` the way the parent-folder CLAUDE.md says (md5 drift check
against git HEAD, backup to ~/deploy-backups/<YYYYMMDD>/, `php -l` on the
server). **Since 2026-11-02 (Nikki: "if it is an admin-only task (ie., not
agent-facing) you may deploy without my explicit ok"), an admin-only
deploy (the Social Media Plan tools, admin reports, anything agents never
load) goes up without asking; every agent-facing write (portal pages, the
agents' templates, shared code such as inc/social_render.php, the roster
feed, Apache, cron, SQL) still needs her OK for that deploy.** Full setup — SSH keys, Nova config, Apache, TLS, cron — is in
`DEPLOY_LIGHTSAIL.md`.

The web root is owned `admin:www-data` with setgid directories (2775), so
files uploaded by Nova stay group-readable by Apache. If a fresh upload 403s,
check the group before reaching for chmod.

### AllowOverride must stay All in the vhost

`apache2.conf` sets `AllowOverride None` on `<Directory /var/www/>` and `All`
only on `<Directory "/var/www/html">`. Our docroot is neither, so it inherits
`None` — and `.htaccess` is then **silently ignored**, serving `db.php` and
`sso_config.php` as plain text.

`marketing.monthaus.com.conf` therefore sets `AllowOverride All` on its own
`<Directory>`, and repeats the credential denies as `<FilesMatch>` at config
level so they hold even if that line is ever lost.

After any Apache change, re-run the check before trusting it:

```bash
echo '<?php define("DB_PASS","x");' | sudo tee /var/www/marketing.monthaus.com/inc/db.php
curl -s -o /dev/null -w "%{http_code}\n" https://marketing.monthaus.com/inc/db.php
sudo rm /var/www/marketing.monthaus.com/inc/db.php
```

403 is the only acceptable answer.

### Nothing under assets/ is PHP (2026-10-05)

`assets/` is the admin theme plus our css/js: static files only. The theme
shipped `assets/json/file-upload.php`, a demo upload handler with no sign-in
and no type check, which answered 200 on the live site until it was deleted
(inert only because `assets/json/uploads/` did not exist). `.htaccess`
(`RedirectMatch 404`) and the vhost (`<DirectoryMatch>` + `<FilesMatch>`,
403) now refuse any .php / .phtml / .phar under `assets/`, so a theme update
or a stray upload cannot bring one back. Never put a PHP file there; check
after a theme update with `find assets -iname '*.ph*'`.

### PHP version: Apache and CLI must match

The box carries PHP 5.6 through 8.5. Apache loads **8.4** (`mods-enabled/php8.4.load`)
and the CLI is pinned to 8.4 via `update-alternatives` so cron and web agree.
Install extensions as `php8.4-*`, never the bare `php-*` metapackage — that
targets Debian's default version, which is not necessarily the one running.

`curl` and `openssl` are required by `sso.php`; without them Microsoft
sign-in fails at the token exchange.

### MySQL — managed, not local

A **Lightsail managed MySQL 8.4** instance, `dbmarketing_monthaus`, reached
over the network. Not MySQL on this box.

The instance has 1 GB of RAM; Apache + PHP + MySQL together on that is where
OOM kills start. The LAMP blueprint's bundled MySQL is stopped and disabled
for the same reason — if you find it running again after a rebuild, disable it.

- Public mode is OFF. The database is reachable only from inside the VPC.
- `db.php` connects over TLS against `/etc/ssl/aws/rds-global-bundle.pem`.
  That is a confidentiality measure, not a connectivity one: PHP 8's mysqlnd
  handles 8.4's `caching_sha2_password` over an unencrypted socket perfectly
  well, so a connection with TLS accidentally dropped will look healthy while
  sending credentials in cleartext.
- The app user (`mh_app`) has `SELECT, INSERT, UPDATE, DELETE` and no DDL
  rights. Migrations run as the master user, by hand.
- Collation is `utf8mb4_0900_ai_ci` throughout — the hub was a mix of that and
  `utf8mb4_unicode_ci`, which is why `sync_roster.php` (deleted 2026-10-19)
  carried explicit `COLLATE` casts in its JOINs. Normalised here so the problem cannot recur.

### ONLY_FULL_GROUP_BY must stay off

`inc/db.php` sets `sql_mode` per connection, dropping `ONLY_FULL_GROUP_BY`:

```sql
SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,
                        ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'
```

Not cosmetic. The roster queries in `agents.php` (line ~59) and `roster.php`
(line ~83) select non-aggregated columns alongside a `GROUP BY`. SiteGround
had the flag off, so they ran there for months; stock MySQL 8 turns it on and
**both pages 500 on the first request.** Verified by importing the schema into
a clean MySQL 8 and loading each page.

Per-connection rather than in a parameter group on purpose — the app carries
its own requirement, and a restored snapshot cannot silently undo it.

The real fix is rewriting those two queries with `ANY_VALUE()` or a correct
`GROUP BY`. Until someone does, the line stays.

### Cron

admin's crontab, times UTC (read from the server and trimmed 2026-09-30;
the previous version is in `/home/admin/deploy-backups/20260930/crontab.before`). root and
www-data have no crontab; `/etc/cron.d/` holds only the Debian defaults
(certbot, e2scrub, php session cleanup). Logs in `/var/log/mh-marketing/`.

```
40 * * * *  cron/sync_hot_sheet_listings.php  >> hot_sheet_sync.log      hourly (agent pages' listings)
0 14,15 * * * cron/send_hot_sheet.php --preview --at=8 >> hot_sheet_preview.log  8:00 Mountain: the preview, to Nikki only
0 15,16 * * * cron/send_hot_sheet.php --at=9           >> hot_sheet_send.log     9:00 Mountain: the real send (2026-11-30, Nikki's yes; was 0 13, 6 or 7am)
20 * * * *  cron/sync_anyprop_roster.php      >> anyprop_roster.log      hourly
10 15 5-25 * * cron/refresh_market_data.php     >> market_refresh.log     daily 5th-25th: the Market Report's month (added 2026-11-05, Nikki's yes)
*/15 * * * * cron/parse_pipeline_events.php   >> pipeline_parse.log      every 15 min
5,35 * * * * cron/check_health.php            >> check_health.log        alerts
```
- `cron/check_health.php` (2026-10-01) emails nikki.boxer@monthaus.com when the
  roster sync or listing sync has not completed in 2.5 h or logged a ✗, the
  parser has not run in 45 min or reported errors, a webhook event sits
  unparsed > 30 min, the board registry needs attention (see "Boards come
  from the site's registry"), or disk > 85 %. A quota error carries Nikki's note (call
  Anyprop if it is a live board). Repeats at most every 12 h, "back to normal"
  when cleared; state `/var/log/mh-marketing/check_health.state.json`.
  `--dry-run` prints instead of sending. The site has the same
  (`check_feeds.php`).
- logrotate installed 2026-10-01: `/etc/logrotate.d/mh-marketing` (weekly, 8
  kept, copytruncate) plus Debian's apache2 rule, which had never run.

(Each line is really `/usr/bin/php /var/www/marketing.monthaus.com/cron/...`
with the log under `/var/log/mh-marketing/`; shortened here.)

- **Spark retired 2026-10-01** (Nikki: the roster must be shown to work on
  Anyprop alone). `sync_mh_brokers.php` and `sync_roster.php` no longer run
  (backup `deploy-backups/20261001/crontab.before-spark-retire`), so
  `office_roster` and `mh_brokers` are frozen as of the 2026-09-30 03:00 run
  and `marketing_intakes.roster_id` is no longer re-linked. Anything that
  still reads those tables (agents.php's UNION arm, roster.php) sees that
  snapshot. The scripts were deleted 2026-10-19 (see "Spark MLS API" above);
  the tables stay until nothing reads them.
- Removed 2026-09-30 at Nikki's request: `activate_roster.php` (nightly
  03:45; to be rescheduled when the roster is tidied up) and a leftover
  every-minute `/bin/date` test job. Its `cron_test.log` (1.6 MB) is still
  in `/var/log/mh-marketing/` and can be deleted.
- `send_hot_sheet.php` was paused 2026-10-01 until Vail was in the Anyprop
  feed, and resumed the same day once Vail went live (OSN vbor → vail) and
  its 8 Mont Haus listings reached `hs_listing_state` at 20:40 UTC. Those 8
  were logged as `new_listing` because that was the first time this system
  saw them, not because they were newly listed. It still mails only
  `HOT_SHEET_ALLOWED_RECIPIENTS` (Nikki) until go-live. The listings sync and the
  pipeline parser keep running: they only record, so no history is lost.
- The review alert's "Off-Market" means `suggested_entry_type =
  pocket_listing`, which the parser sets for EVERY listing-side deal; whether
  it is really off-market is what the MLS match on the review page shows.
- `sync_hot_sheet_listings.php` went from daily (12:40) to hourly on
  2026-10-01 because it now also feeds the agent page's Current Listings; it
  sends nothing (backup `crontab.before-listings-hourly`).
- `sync_anyprop_roster.php` and `parse_pipeline_events.php` were added
  2026-09-30 (backup: `crontab.before-anyprop-pipeline` in the same folder).
  Both take a flock and skip a run while the previous one holds it. The
  roster sync's first live run was 2026-10-01 00:27 UTC: 18 Aspen refreshed,
  Noah and Megan Walz attached on elevate, nothing created or departed.
- The rest of `cron/` is one-off tools (`import_*`, `merge_agents`,
  `split_team`, `activate_roster`); see `docs/AGENT_ROSTER_PLAN.md`.
## Stepping between agents (2026-09-29)

`agent.php` carries a chevron either side of a switcher in the breadcrumb row:
previous agent, a dropdown of everyone, "7 of 26", next agent. Alt with an
arrow key does the same (Alt, not a bare arrow, so it cannot fight a text box,
the bio editor or the crop tool).

The set and the order are the roster's Active tab: `is_active = 1`, not
archived, teams excluded, by last name. Somebody archived is not in it, so the
strip is simply absent on their page rather than wrong.

The tab travels with you, and that is the part to be careful with. The tab
buttons switch panels in the page and rewrite the address bar with
`history.replaceState`, so the `tab=` the server baked into those links is
stale the moment Nikki clicks a tab. The JS therefore reads the tab from
`location.search` at click time and builds the URL then. The server-rendered
href stays correct for the first click and for anyone without JS.

## Deploying files (and how a half-deploy hides itself)

File ownership and modes, settled 2026-09-28. `admin` is in the `www-data`
group; directories are `2775`, files `0664`, and `inc/db.php` /
`inc/sso_config.php` are `0660`. Both Apache and Nikki can therefore write
every file, which is what lets her save straight from Nova over SFTP. Do NOT
tell her to `chown www-data:www-data` a file any more: that leaves it
read-only to her and Nova hangs on the failed save rather than reporting it.
The site's `config.php` is owned by `admin`, so it needs group `www-data` and
`0640`; `0660` alone locked Apache out of it and the sync endpoint 500'd.

**The failure mode to know about.** A PHP fatal in the middle of a page, with
`display_errors` off, truncates the response and says nothing: no error on
screen, nothing in the browser console, no closing tags. On 2026-09-28
`agent.php` was uploaded but `inc/photos.php` was not, so `mk_ini_bytes()` was
undefined, output stopped mid-`<script>`, and every line after it (both
`mkCropTool()` calls, the Quill setup) never reached the browser. The crop
buttons rendered and did nothing. It reads exactly like a JavaScript problem
and is not one. When a page's JS "stops working" for no visible reason, check
where the HTML actually ends before touching the JavaScript, and check
`/var/log/apache2/error.log` (this box is Debian 12 with journald, there is
no `/var/log/syslog`).

**Uploading is per file and easy to get partly wrong.** `deploy/manifest.md5`
lists every `.php` under the root, `inc/`, `api/`, `cron/` and `portal/`,
plus `assets/css/{market,mh-theme,portal,social}.css` and
`assets/js/{market-report,mh-qr,template-save}.js`. It deliberately omits `inc/db.php`,
`inc/sso_config.php`, `agent-photos/` and `assets/vendor/`, whose server copies
are meant to differ. Regenerate it from the working folder, then on the server:

```
cd /var/www/marketing.monthaus.com && md5sum -c ~/manifest.md5 2>&1 | grep -v ': OK$'
```

Silence means the server matches. `FAILED` means the copies differ, which is
not the same as the server being behind — compare sizes and dates before
overwriting, since a file may have been edited up there.

**No CDNs on the agent page.** Cropper and Quill are served from
`assets/vendor/` (downloaded on the server with curl). The CDN tags remain as a
fallback that only fires when a local copy is missing. `mkCropTool()` binds
nothing without `Cropper`, so a missing library used to leave the crop buttons
silently dead; it now disables the button and says so on the page.

## Migrations are run by hand

Nikki runs all SQL by hand — **TablePlus**, connected over an SSH tunnel
through the instance to the managed database. (There is also a phpMyAdmin on
the box at `/var/www/html/phpmyadmin`, restricted to `Require local`, but it
points at the disabled local MariaDB and is not used.) There is no migration
runner. So:

- Deliver SQL as a `.sql` file in `sql/`.
- Keep statements copy-pasteable and in the order they must run.

### Claude can read the live database (2026-09-30)

`ssh mh-marketing "mysql -e '...'"` connects as `claude_ro`: SELECT and SHOW
VIEW on `dbmarketing_monthaus` only, TLS required, password only in the
server's `/home/admin/.my.cnf` (0600). Use it to verify schema and data
instead of asking Nikki to run read queries. It cannot write, so migrations
are still hers, as the master user in TablePlus. Every agent-facing server
write (files, Apache, cron) needs her OK first; admin-only deploys do not
(2026-11-02, see Deploying above).

On 2026-09-30 it confirmed MySQL 8.4.11, `utf8mb4_0900_ai_ci`, and that
agent_roster v1/v2, hot_sheets v1/v2/v3 and qr_codes_v1 had all been applied
(every table and column present) despite their headers saying not yet run.

### The STATUS line is the source of truth

Every migration carries a `STATUS:` line in its header comment, and it is the
one record of what has actually been applied. The protocol:

- **I write `STATUS: not yet run`.** Nikki changes it to `STATUS: run` once she
  has run it in TablePlus. Older files use the longer
  `STATUS: already run (date) — what it did` form; either reads fine.
- **Read it before assuming anything about the schema.** The live database is
  not visible from here, so this file header is the only evidence available.
  `grep -m1 -i -- '-- *STATUS:' sql/*.sql` lists the lot in one go.
- **Never redeliver a migration marked run.** Writing the file again would
  replace her stamp with `not yet run`, and the next session would tell her to
  run a migration that has already been applied — which, on a non-idempotent
  ALTER, is a confusing error rather than a no-op. If a run migration turns out
  to be wrong, write the next-numbered file that corrects it.
- When a delivered file gets revised before being run, say so plainly and give
  the one query that distinguishes the versions. `alter_campaign_billing_v2.sql`
  was rewritten twice in a day; its header carries the `SHOW COLUMNS FROM
  marketing_campaign_months` check that tells the two apart.

Current state, checked 2026-08-24: everything is run except
`vendor_invoices_v2_fulfilment.sql` — `order_split.php` shows a notice naming it
and does nothing until it has been applied. No other page is affected.

### Never edit a CREATE TABLE migration that has already run

`vendor_invoices_v1.sql` was edited to add `status`, `tracking_number` and
`tracking_url` to the `CREATE TABLE`, on the belief it was still unrun. It had
already been applied. Because the file is a `CREATE TABLE IF NOT EXISTS`, running
the edited version **did nothing and reported success** — the table existed, so
the whole statement was skipped. The page then failed on save with
`Unknown column 'status' in 'field list'`.

`v1` has been restored to the table as it was actually created, and the three
columns ship as `vendor_invoices_v2_fulfilment.sql`, an `ALTER`. The rule: once a
`CREATE TABLE` migration has been applied anywhere, every later change is a new
`ALTER` file, however small. "Not yet run" in this document is a claim about the
hub, and it can be stale.

**The guard must cover every migration the page writes to, not just the first.**
`order_split.php` originally checked only v1's objects, which is why a
half-migrated database rendered the form, accepted an invoice and then threw a
driver error. It now checks each migration separately and names the missing file —
and when v1 is present but v2 is not, it says explicitly that re-running v1 will
not help, because that is the obvious next move and it silently does nothing.

The render harness reproduces that half-migrated state. Doing so needed
param-aware fixtures (`__by_params`): `mk_column_exists()` binds the table and
column as parameters, so every call has identical SQL and matching on query text
alone cannot tell one column check from another.

Current state, checked 2026-08-24: `vendor_invoices_v1.sql` is **run**;
`vendor_invoices_v2_fulfilment.sql` is **not yet run**. Verify with
`SHOW COLUMNS FROM marketing_vendor_invoices WHERE Field IN ('status','tracking_number','tracking_url');`
— three rows means v2 has been applied.

`offboard_bonnie_scott.sql` now carries `STATUS: run`; the note here used to say
it was deferred. The file header is the source of truth, so this summary was the
stale one.
- **Batch large INSERTs.** A single 265-row / 32KB statement silently landed
  only 144 rows through the MariaDB client against MySQL 8.4 — no error, just
  a short table. `sql/build_bootstrap.py` now emits batches of 25. Anything
  over ~10KB in one statement deserves the same treatment.
- Call out clearly in chat when a schema change must be applied before a feature will work.

## PHP gotchas hit on this project

- **Never put a cron step like `*/1` inside a `/* */` block comment.** The `*/`
  closes the comment early, everything after it is parsed as code, and the file
  dies with a syntax error. This cost a long debugging session — it looked like
  a broken cron job because a fatal parse error produces no stdout when CLI
  `display_errors` is off, so the log stayed empty. Write cron examples in
  `//` line comments, or spell the step out in words.
- **`php -l <file>` is the fastest way to rule out syntax** when a CLI script
  produces no output at all. An empty log means the script never ran, not that
  it ran and found nothing.
- **Union return types coerce.** A function declared `: bool|string` that returns an
  `int` will have the int silently cast to string. This caused a "Database error: 12"
  bug in `intake.php` where `mkt_save()` returned a new row ID that an
  `is_string()` check then treated as an error message. Declare the full union
  (`bool|string|int`) when returning insert IDs.
- **`bind_param` type strings must match the argument count exactly.** Miscounted type
  strings have bitten this project more than once (e.g. `'ssssdsssssis'` with 11 params).
  Count them.
- Always null-guard `$conn->prepare()` before calling `bind_param` on the result.
- **`password_verify()` on a NULL hash throws a deprecation** in PHP 8.1+.
  SSO-only accounts have `password IS NULL`, so cast and check the column is
  non-empty before verifying. `login.php` already does.

## Layout / CSS

**Headings (Nikki, 2026-12-21), portal and admin alike:** H1 is 28px serif
(`.pt-h1`, `.mk-page-header h1`). H2 and card titles are sans, 18px, weight
500, in the link slate (`.pt-h2`, `.sp-step-h`, `.pt-card-h`; admin `h2` and
`.card-title` in mh-theme.css, and the box headings in the admin pages'
own styles). A new heading takes these, not a serif size of its own.

**Text on slate or any dark fill is white (Nikki, 2026-12-13: "I keep
repeating myself").** A button, badge, pill, number or tab whose fill is
slate or dark (`--slate`, `--slate-deep`, `--btn`, `--ink`, or any dark hex)
takes `#fff` text, or `--ink-text` on the dark bar. Never `--ink`, `--text`,
`--text-2`, `--muted` or another slate on it: `--ink` is a dark color here.
The same rule is in the site's and MH Send's CLAUDE.md. Check every new
filled control against it before deploying; the case that prompted it was
the photo order number on the flyer picker (`.fl-photo i`).

The framework CSS sets `.pc-container { position: relative; top: 74px }`. Overriding
`top` on a page leaves a phantom black gap. Use `top: 0; margin-top: 70px` instead.

### The 169px gap under the header

`<body class="layout-extended">` brings a rule the pages cannot beat:

```css
.layout-extended .pc-container, .layout-extended .pc-sidebar { top: 169px }
```

That 169px is 74px of header plus ~95px reserved for a `.pc-tab-wrapper`
secondary nav bar. **None of our pages have that bar**, so it was 95px of dead
white space on every one of them.

Each page already had `.pc-container { top: 0 }` and it never did anything —
one class against two loses on specificity regardless of source order. The page
looked like it was setting the value; the browser was ignoring it.

The override now lives in **`inc/_nav.php`**, which is a departure from that
partial's "user-menu styles only" rule and deliberate: every page that includes
it had the bug, so a page-by-page fix would leave the next new page to inherit
it. It matches the framework's own selector and lands later in the document.

Two things not to do:

- Don't remove `layout-extended` from `<body>`. It also supplies
  `--pc-header-background` (the dark header) and `.pc-header { left: 0 }`.
- Don't try to fix it with a single-class selector in a page's `<style>`. That
  is exactly what was already there and losing.

Verified by measurement, not by eye: headless Chromium against the real
stylesheet, reading `getComputedStyle`. Computed `top` was 169px before and 0px
after, and the page heading moved from y=263 to y=94. A gap this size is easy to
mistake for padding somewhere — find the winning rule rather than adding
negative margin on top of it.

The same rule then carries `padding-top: 20px` for actual breathing room.
**Keep the two separate.** `margin-top` clears the fixed header and must equal
its height; `padding-top` is the gap you see. Merging them into one number loses
which half is structural.

That padding is also what stops margin collapsing. `agents.php`'s `.wrap` asks
for `margin: 32px auto`, and with nothing between it and `.pc-container` the
32px collapsed straight out through the container and did nothing — which is
why that page sat flush against the nav while others looked fine. Remove the
padding and it goes flush again.

The site header is `inc/_nav.php`, included by every admin page (directly, or
through `inc/admin_tool_shell.php`). Its links are in "Admin Home and the main
nav"; the Hub link was removed at Nikki's request, and `HUB_URL` was removed from
`inc/config.php` on 2026-10-19 (nothing had read it since). It relies on `.mh-header-inner`, `.mh-logo`, `.mh-nav`,
`.mh-nav-link` and `.mh-nav-divider`, which those pages define in their own
inline `<style>` blocks; only the user-menu rules live in the partial. Set
`$nav_extra` before including to add a trailing crumb.

`roster.php` is the exception — it is a bare Tabler page with its own navbar
and does not use `_nav.php`. Including it there would render unstyled, because
the two pages load different CSS frameworks.

### Mobile

The pages were built wide and used on a phone, which is a different problem
from being "responsive": nothing was broken at desktop width, so every fix here
is additive and lives inside a `max-width` media query. **Desktop was verified
pixel-identical before and after** — headless Chromium at 1400px, screenshots of
the roster, Billing and the agent page diffed against the same pages rendered
from the previous revision. Keep it that way: if a change to one of these
surfaces cannot be made inside a media query, it is a change to both.

Breakpoints, and why each one is where it is — measured from where the content
actually runs out of room, not from a device table:

| Where | Breakpoint | What runs out |
|---|---|---|
| `inc/_nav.php` | 825px and up, per person (`$mh_bp`) | the links that person has, the user chip, Sign out, plus a crumb |
| `agent.php` tabs | 860px | seven tabs with icons and badges |
| `agent.php` cards | 700px | Collateral / Advertising card internals |
| `agents.php` toolbar | 620px | search plus four sort buttons |
| `billing.php` rows | 640px | month, amount, chip and two checkboxes |

Four things worth knowing before touching any of it:

- **Media queries carry no extra specificity.** A mobile block placed *above* a
  base rule loses to it. `agent.php`'s mobile block therefore sits at the very
  end of its `<style>`, after every rule it overrides. This was not a
  hypothetical: the block was first written next to the other media queries
  around the listings grid, and `.order-details { display:grid }` silently lost
  to the `display:flex` defined ninety lines further down. The page looked
  almost right, which is the worst way for it to fail.

- **An inline `style` beats a media query outright.** The Advertising tab's
  title row had its flex rules on the element, so no `max-width` block could
  restack it. Those rules moved into `.adv-head` in the stylesheet, unchanged.
  Any row that might need to stack on a phone must not carry inline layout.

- **The mobile controls are never a second copy of the markup.** The nav panel
  contains the same `<a>` elements as the bar; the agent tab menu is cloned
  from the `.tab-btn` elements at runtime and forwards each click to the real
  button; the roster's sort `<select>` and the sort buttons share one state and
  one `applyAll()`. So a tab or a nav link added in one place appears in both,
  and there is still exactly one implementation of "switch tab" and "sort".
  `.sort-row` is `display:contents` at desktop for the same reason — it wraps
  the controls for the mobile rules without changing the desktop flex layout.

- **`bl-tag.current` — "This cycle" — is hidden on mobile, and only that tag.**
  It is what every uninvoiced current month says, so it carries no information
  and was the widest thing in the row. Paid / Invoiced / Overdue / Not invoiced
  all stay: each is something to act on. The whole `.bl-chips` wrapper is
  hidden rather than the tag alone, so the empty grid row and its gap go with
  it — safe because `current` means "not yet invoiced" and `.bl-drift` only
  renders on a month that *has* been invoiced. The two can never co-occur; if
  that ever stops being true, this rule has to become narrower.

Verify by measurement, as with the 169px gap. The harness used here extracts
each page's `<style>` block, renders representative markup at 390px, 320px and
1400px, and asserts computed geometry — that the amount is right-aligned to its
row, that wrapped button rows share one left edge, that nothing exceeds the
viewport width. Reasoning about flex-wrap is not the same as seeing where it
wrapped.

### Phone pass, 2026-10-15 (portal and admin pages)

Every portal page and the Users, Billing and Split-an-Invoice admin pages
were walked at 375px from rendered snapshots (`PORTAL_SNAPSHOTS=<dir> php
tests/render_portal.php`, served locally with python's http.server beside a
copy of `assets/`). The portal was already phone first; two fixes went in:
the Menu button's three bars are a grid (as a flex row they sat side by
side, three dashes), and a `.pt-subnav` row that runs past the edge fades
out on the right under 720px so it reads as scrollable. The Instagram tool's
option rows (`.sp-look`) wrap and each pill keeps one line ("M mark" and
"Upper right" broke mid-word). The Users and Split-an-Invoice tables scroll
inside their wrapper on a phone (min-width), which is the intended
behaviour. Later that day, signed in: the roster (agents.php) and the agent
page (agent.php) were walked live. Roster under 620px: cards are the phone
view (the script forces them; the toggle is hidden), the seven header
buttons are a two-column block with New Agent on top (minmax columns,
plain case, so they shrink), attention chips are full-width rows, the tab
row fades on the right, a card's board list wraps. Agent page under 700px:
the page laid out at 490px on a 375px phone (the layout viewport grows to
fit nowrap content, which is what to look for when a page "zooms out" on
a phone: `innerWidth` above the device width); the header, the Website
status row, form rows and the FUB town labels now wrap, the towns sit in
two columns. All seven tabs measure 375px. Not walked: the live Instagram
and Flyer tools (their form markup was checked against the real
stylesheets instead).

**Running the stub harnesses on the Mac (2026-10-15).** Homebrew's PHP
compiles mysqli in, so the stub `class mysqli` cannot load there. A scratch
copy of `tests/ portal/ inc/` with the stub class renamed (`class mysqli` to
`class mh_mysqli`, `new mysqli(` likewise, every `mysqli $conn` type hint to
`mh_mysqli $conn`, the `php -n -m` check removed, and the two MYSQLI_*
constants guarded with `defined()`) runs all four harnesses locally with the
same results. Only the scratch copy is patched; the repo's harnesses stay as
they are for the servers.

## The one agent roster (Anyprop, feed to monthaus.com)

`docs/AGENT_ROSTER_PLAN.md` is the plan and the runbook. The short version:

- `marketing_intakes` is the agent table for everything, the public website
  included (`sql/agent_roster_v1.sql`). `web_status` (website) is separate from
  `status` (onboarding). `status = 'roster'` is a row the Anyprop sync created
  for an agent marketing has not onboarded: drawn as a no-intake card, and
  "Create Intake" promotes that same row rather than inserting another.
- `agent_mls_ids` holds one row per board identity, `UNIQUE (market,
  mls_agent_id, intake_id)`: a team ID is an `is_alias` row on each member.
  `marketing_agent_mls_ids` (one per board) is superseded but still read by
  `agent.php` until the Website card lands.
- **Listing credits (2026-11-05, Nikki):** `agent_listing_credits`
  (sql/agent_listing_credits.sql; intake_id, market, mls_number, side
  listing | buyer, note) is a sold deal the board credits to someone else
  that the agent still shows on their website page: Whit Ward's two RE/MAX
  team sales (CREN 831368 and 834978) carry James Brunswick's id on every
  side and nothing of Whit's, so no feed rule finds them, and adding
  Brunswick's id to Whit would credit him with every Brunswick deal. Admins
  add one per MLS number on the profile (agent.php > Listing credits, under
  Board identities; `side` is for the website's "Represented Buyer" label,
  since the record names someone else). api/roster.php sends them as
  `listing_credits` once the table exists (absent key = the site keeps its
  copy); the site stores them, its nightly --solds run pulls the listings by
  ListingId, and the agent page shows them. Never for the agent's own
  listings: their MLS IDs find those.
- **Listing photos (2026-11-05, Nikki):** `listing_photos`
  (sql/listing_photos.sql; intake_id, market, mls_number, url, UNIQUE on
  market + mls_number) is one uploaded photo for a listing the board sends
  none for. CREN removes media from closed listings about a year after they
  close (Sierrah Smith's 2025 sales), and the website then shows a grey
  placeholder. Admins upload it on the profile (agent.php > Listing photos,
  under Listing credits); mk_store_photo() files it as
  agent-photos/listing-{market}-{mls}.jpg (the -square copy it also makes is
  deleted). api/roster.php sends a top-level `listing_photos` list once the
  table exists; the site downloads the file and uses it only while the
  board's own photo list is empty. Removing it on the profile deletes the
  file here and, at the next sync, on the site.
- `mls_*` columns are written only by `cron/sync_anyprop_roster.php`; it never
  writes a curated field. The feed falls back to `mls_*` where curated is blank.
- **Boards come from the site's registry (2026-10-02): `inc/boards.php`.**
  The site's `anyprop_boards.php` (`MH_BOARDS`) is the one list; the roster
  sync fetches `api/boards.php` there (Bearer AGENT_SYNC_TOKEN; address =
  boards.php beside SITE_AGENT_SYNC_URL unless SITE_BOARDS_URL is set) at the
  start of every hourly run and caches it in `/var/log/mh-marketing/boards.json`
  (written by the cron as admin, read by Apache). `mk_market_slug()`,
  `mk_board_known()`, `mk_board_label()` / `mk_board_labels()`,
  `mk_market_office()`, `mk_board_towns()` (= `hs_city_market_map()`) and
  `mk_board_names()` (import spellings) all read that cache; there is no
  board map to edit in this repo. `MK_BOARDS_FALLBACK` is the 2026-10-02
  copy, used only until the cache is first written. A member on a board the
  registry does not know is SKIPPED with a ⚠ (never stored under a raw OSN
  again, which is what vbor and summit did), the agent page's identity form
  accepts only registry slugs, and check_health.php emails when the roster
  log carries a ⚠, the cache is > 3 h old, or agent_mls_ids holds a market
  that is not a registry slug.
- **A board is added or changed on the Boards screen (2026-12-03):
  `boards.php`**, super admins, the MLS Boards button on the Agent Roster
  (Nikki: "I'd rather have this be a system I can update from the Marketing
  Admin"). The list still lives on the site (its `data/boards.json`, read by
  its `mh_boards()`); the page shows it and saves ONE board at a time
  through the site's `api/boards_admin.php`, beside api/boards.php with the
  same token (`mk_boards_admin()` in inc/boards.php). Nothing about a board
  is stored here. Per board: short name, full name, status, default office,
  area, order, other spellings, towns, disclaimer, disclaimer on sold pages.
  The site checks a save and its message is shown as it comes. A board
  Anyprop sends that is not set up shows on top with a Set Up form filled
  from Anyprop's profile; its key is its Anyprop name, so nothing is renamed.
  A key and an Anyprop name never change and no board is removed (Pending
  instead). The website has a saved board at once; this portal's cache and
  the board's agents follow at the next roster sync (:20).
- Boards in Anyprop today: agsmls (aspen), ppmls (elevate), tridemls
  (telluride), vbor (vail), summit (altitude), ccbr_idx (recolorado, live
  2026-10-05), cren (live 2026-10-05). REcolorado's member ids are the plain
  numbers (55061958); its Mont Haus office is `MHAUS`. For three hours that
  day Anyprop served the WRONG feed (the IRES data share, OSN `recolorado`),
  whose ids carried an `IRE` prefix: seven such identities were attached and
  are removed by sql/agent_mls_ids_recolorado_ire_cleanup.sql. An `IRE…` id
  is never right. The sync searches every board for a "Mont Haus" office each run and adds
  `ANYPROP_MH_OFFICE_IDS` on top, so a newly live board needs no config.
  CREN (approved and live 2026-10-05): Anyprop has a Mont Haus office there,
  OfficeMlsId 4330, with three members (13985 Jonathan Boxer, 13986 Jackson
  Horn, 13679 Sierrah Smith), all attached and refreshed hourly. CREN's
  Member records carry NO name, email or status, only the id and office, so
  a new CREN agent cannot be matched by email or name: attach the id by hand
  on the profile and the sync keeps it fresh.
  Anyprop's Member/Office `$filter` whitelist is in its docs; `$select` is
  rejected, and MemberLastName is not filterable (use MemberEmail).
  Before the registry, Vail's and Altitude's identities were first stored
  under the raw OSN (vbor, summit) and renamed by
  sql/agent_mls_ids_vbor_cleanup.sql / agent_mls_ids_summit_cleanup.sql (both
  run); that cannot happen any more.
- **Boards the feed will carry** (Nikki, 2026-10-01): Aspen, elevateMLS
  (PPMLS), Telluride, Vail, Altitude, REColorado and CREN (both 2026-10-05): all seven live.
- **New brokers arrive before their MLS identity, on every board, always.**
  Nikki adds a new agent for marketing onboarding as soon as they join, often
  before their license moves to Mont Haus in that MLS (any board, also after
  the full feed is live). Until then the board shows their old brokerage
  (e.g. Sierrah Smith, CREN, Oct 2026). That is expected, not an error: the sync matches them by email or name once a
  board lists them under Mont Haus, and an identity typed in by hand that
  Anyprop has never returned (last_seen_at NULL) is never used to mark them
  departed.
- **Board record still under another brokerage (2026-10-04):** step 4b of the
  roster sync looks every live agent up by email (mh, alt, mls) on all
  boards. A record under a non-Mont Haus office is stored as an identity with
  `member_status = 'Other brokerage'` (Sierrah Smith, Telluride, Mountain
  Rose Realty; Jonathan Boxer, Vail, Christie's): shown on the agent page with
  that pill, NOT sent to the website (api/roster.php skips it) and not counted
  as a board on the roster. Step 4 sets it Active the run after the board
  moves them into a Mont Haus office. The pass only inserts and heartbeats
  its own rows; it never touches an Active or Inactive identity. An agent
  with NO record on a board (Jonathan on elevateMLS) cannot be captured.
- `last_seen_at IS NULL` on an identity means Anyprop has never returned it.
  The sync never deactivates anyone over such a row. Keep that guard.
- `api/roster.php` is public (no `auth.php`), guarded by `ROSTER_FEED_TOKEN`
  (the website) or `SEND_ROSTER_TOKEN` (the B2B email tool, send.monthaus.com,
  2026-10-21; its CLAUDE.md and docs/HANDOFF-feeds-for-send.md say what it
  reads: identities for an agent's listings, name/phone/email/headshot for the
  broker card, and `status` to open or close its accounts)
  in the `Authorization` header only. It publishes only photos this portal
  hosts; a Dropbox link is not an image.
- Shared helpers (slugs, bio cleaning, phone format) live in
  `inc/agent_roster.php`. `mk_clean_bio()` is what reaches the public website.
- "Sync to Website" on the roster (2026-09-28, `inc/site_sync.php`) does not
  push anything. It POSTs to the site's `webroot/api/sync_agents.php` with
  `AGENT_SYNC_TOKEN`, and the SITE pulls `api/roster.php` as it always has,
  so there is one direction of travel and the nightly cron is unchanged. That
  endpoint runs the site's own `sync_agents_from_marketing.php` by including it
  with `MH_SYNC_EMBED` defined, which is why that script's CLI guard checks for
  the constant. The flash shows the tally, anything that went wrong, and the
  full log; a run with no `✓` tally is reported as failed whatever the HTTP
  code said.
  **For MH Send's token alone each agent also carries `alt_email`** (2026-12-07): the Alt Email on the profile, '' when there is none.
  MH Send's recurring emails to the agents go to it instead of the Mont Haus address (Send inc/newsletter_recurring.php). The website's
  token never gets it.

## Hot Sheets (in progress)

**One email per area since 2026-10-07 (Phase 1; Nikki: "no reason why our
CO Springs team would want to get Aspen listings").** The Listings and
Rentals emails are gone. The areas are the website's Communities areas
(the same list FUB routing and the site's Communities menu use), published
by the site's api/boards.php with a `key` each and cached by inc/boards.php
(`mk_area_names()`): roaring-fork-valley, vail-valley, summit-county,
gunnison-valley, southwest-colorado, front-range. Front Range is one area
(Denver + Colorado Springs) because the list is; to split it, edit the
site's `_communities.php` and everything follows. Each area email: area
name, jump menu (MLS Listings | Pocket Listings | Buyer's Rep | Rentals,
only sections with content), Latest Updates (sale changes AND new rentals
since Monday, newest first), MLS Listings, Pocket Listings, Buyer
Representation, Rentals. **An area with nothing in it is not sent at all**
(`hs_area_has_content()`); subscribers.php and the portal say so.
- **Send at 9:00 Mountain, preview at 8:00 (Nikki, 2026-11-30).** The server's
  cron is UTC and cannot follow daylight saving (Debian cron has no CRON_TZ),
  so each line fires at both UTC hours that can be that Mountain hour and
  `--at=H` makes the script do nothing, silently, unless the Mountain clock
  reads H. `--preview` mails `HOT_SHEET_PREVIEW_TO` (config.php) alone every
  area email going out to someone that day, subject "PREVIEW: …", so a wrong
  card can be dismissed on Pipeline Review before agents see it; the real
  send builds its content fresh at 9. A preview is logged in hs_sends as
  `test` with detail "preview …", never `sent`, or it would stop her own 9am
  copy; its unsubscribe link is the placeholder. It has its own log
  (hot_sheet_preview.log) so check_health can tell a preview from a send.
- A listing's area comes stamped from the site's feed (`area_key`, `area`:
  `listing_area()` there, the town's Communities area else the board's),
  stored on `hs_listing_state` by the sync; `hs_listing_area()` falls back to
  the city through the board's towns when a row has no stamp. A pocket
  listing or buyer rep has `hs_manual_listings.area_key`, chosen on
  pipeline_review.php when promoted (pre-selected from the MLS match) and
  changeable under Recently reviewed; one with no area is in no email and
  the preview page lists it.
- A card with no photo (a buyer rep, a pocket listing without one) shows
  the Mont Haus mountains placeholder, `assets/hotsheet/photo_placeholder.jpg`
  (400x260, the hub's old picture; `mh_photo_placeholder_url()`). The
  standalone build had shipped a flat gray square there until 2026-10-28
  (Nikki: "we lost our placeholder image").
- `hs_subscribers.areas` is a JSON list of area keys (NULL/[] = nothing
  sent, flagged on subscribers.php); `frequency` is `daily` or
  `twice_weekly` (Monday + Thursday, Mountain; `weekly` is legacy, Mondays).
  `hs_sends.area_key` dedupes per area per day. All in
  sql/hot_sheets_v4_areas.sql, which also starts every roster subscriber
  off with areas from their profile and links the hub-imported rows to their
  agent. `mk_hs_default_areas()`: FUB service-area towns, else the Service
  area text, else their boards (`area` per board in the registry).
- Where it is set: the Subscriptions card on agent.php (frequency + area
  boxes, action `hs_prefs`), subscribers.php (per row, and the add form),
  and the agent's own portal/hotsheets.php (by their sign-in address, so
  Weber Boxer Group's three logins each have their own; saving creates the
  row, and a self-unsubscribed person may start again there). The
  "Hot Sheets: Subscribe" checklist item follows via `mk_hs_sync_task()`.
- **Paperless statuses (2026-10-07).** The Zap fired only on Pending and
  Closed, so 263 Klitowya Trail fell through unseen; Nikki cleared the
  trigger's status filter and it now fires on every status. The parser
  (cron/parse_pipeline_events.php) therefore: IGNORES a new listing-side
  deal that is on the MLS (Paperless MLS number or an exact address match
  with the site's feed; the IDX feed already shows it; parse_status
  `ignored`), and marks a PROMOTED deal whose new status is not publishable
  (fell through, expired, withdrawn, cancelled) `Fell Through` on
  hs_manual_listings with a status change row, so Latest Updates says FELL
  THROUGH until the window passes and the entry never returns to a section;
  the transaction stays `promoted`, nothing goes back to review. Needs
  sql/hot_sheets_v5_fell_through.sql (the enum value); until it has run the
  deal is queued as before. A buyer-side deal on an MLS listing is still
  queued: that is a buyer rep.
- **Off-market listings (2026-10-20).** Nikki asked whether a listing
  agreement for an off-market property, entered in Paperless, reaches the
  Hot Sheet. The path exists (listing side, no MLS number, no address match
  → queued as a pocket listing → promoted on pipeline_review.php → Pocket
  Listings while Active or Pending), but in the 26 events since 2026-08-15
  no Paperless status outside Pending, Closed and Fell Through had ever
  arrived, and `pl_map_status()` knew "listed" and "active" but not
  Paperless's own "Listing" category ("20-listing"), so such a deal would
  have sat in the queue unpromotable ("wait for a status that can be
  published"). "listing" now maps to Active (negatives still win: "Listing
  Cancelled" is null). Whether Paperless's Transaction Status Changed
  trigger fires when a transaction is CREATED in the Listing category, or
  only when one moves into it, is NOT yet known: Nikki paused the test on
  2026-10-20 (the TC will create a test listing-side transaction another
  day; watch hs_pipeline_events for it). The Zap has only that one trigger
  (Paperless docs).
- Preview: hot_sheet_preview.php lists every area with counts and whether
  it would be sent today; `?area=key` renders that email. Send:
  `send_hot_sheet.php --to=ADDR [--area=key]`. check_health.php now watches
  hot_sheet_send.log too. Phase 2 (custom Hot Sheets with filters across
  all listings) is a separate project; the per-area tagging is what it
  will filter on.

`docs/HOT_SHEETS_PLAN.md` (plan + runbook). Built so far: `hs_listing_state` /
`hs_listing_changes` (`sql/hot_sheets_v1.sql`) filled by
`cron/sync_hot_sheet_listings.php`, which logs EVERY transition (except a
listing first seen whose feed `on_market_date` is older than 7 days: that is
a board going live, carried in silently since 2026-10-04, after Vail +
Elevate announced 16 old listings as new;
sql/hot_sheets_changeover_cleanup.sql removed those rows); never add back
the hub's "skip if an un-notified row of this type exists" rule, it is how
sales went missing. Emails: `cron/send_hot_sheet.php` + `inc/hs_*.php`.
`HOT_SHEET_ALLOWED_RECIPIENTS` (config.php, checked in `hs_send_email()`)
keeps the new system to Nikki until go-live; do not move that check out of
the send function. Latest Updates is a computed Monday window, not a
notified_at flag. Paperless Pipeline: `api/pipeline_webhook.php` (header
token only; Zapier posts to BOTH the hub and here since 2026-09-30, hub step
first) → `cron/parse_pipeline_events.php` → `pipeline_review.php`;
`pl_map_status()` returning null means "never publish", keep it that way.
Promoting asks the site's `api/listings.php?scope=lookup` for the photo, city,
MLS number and listing page (`pl_enrich_address()`); since 2026-10-29 the
site requires only the street number and the first street word, because
CREN stored "10528 Bostwick" for Paperless's "10528 Bostwick Park Road" and
the buyer-rep card went out with no photo or link. Tightened 2026-11-12: the
first word of the street NAME (never a direction, suffix or unit) as a whole
word, and the two names must agree, after "1601 W Beaver Creek Blvd" (a
Paperless typo for 1061) matched on the letter W and a pocket-listing card
got a Fort Collins house's photo, city and zip. A deal whose Paperless
address is mistyped cannot match its MLS listing, so it is queued as a pocket
listing: Dismiss it and fix the address in Paperless. Re-review re-runs the
lookup and overwrites photo and link. Deals waiting for review show as a red
count (`.hdr-badge`, mh-theme.css) on the roster's Hot Sheets button and on
the Hot Sheets page's Pipeline Review button, as well as the roster chip and
the email (Nikki, 2026-10-29: the email alone was missed one week).
Each review card has a Status choice (Active, Pending, Closed, Fell Through;
Sold price for Closed) that opens on Paperless's status and WINS over it when
changed (Nikki, 2026-12-02: Paperless can lag a closing). It is written like
any promote: status, close_price and an hs_manual_listing_changes row. When
Paperless catches up, the deal returns to the queue with its own status
preselected. An entry already on the sheet is changed through Re-review.
pipeline_review.php and pipeline_events.php carry the shared header
(inc/_nav.php) since 2026-11-12; the review page's own rules sit under
`.pl-page` (the payloads page's under `.pe-page`) and its clashing class names were renamed
(.frow, .pl-card, .pbtn) so the framework's .row / .card / .btn leave it alone.
Until go-live the hub's review queue is mirrored here by the import. Hot Sheets moves here from the hub. Listings come
from site.monthaus.com's `api/listings.php` (the site is the only Anyprop
listings consumer); change tracking, subscribers, emails and Paperless Pipeline
live here. The hub's copy keeps running on Spark until the new site is live.

## Client Hot Sheets (portal, 2026-12-10; SUPER ADMIN ONLY)

An agent saves a search of every board's listings and shares its page,
monthaus.com/hot-sheets/{code}. **The website stores, runs and draws it**
(site CLAUDE.md > Pages > hot-sheet.php; site
docs/HANDOFF-client-hot-sheets.md); this portal is only the form and has
no table.

- `portal/client_hotsheets.php`: the agent's sheets (properties now,
  visits, visitors, leads, Copy link, View page, Edit, Pause, Delete) and
  the form (Name, For sale | For rent, Towns from `mk_areas()`, MLS areas
  and Property type from the site's facets, price, beds, baths, square
  feet, status). `portal/client_hotsheets_preview.php` answers the form's
  live count and six listings. `assets/css/client-hotsheets.css`.
- **The sheets are a list** (Nikki, 2026-12-25): one row each (name,
  properties, recipients, visits, status, Edit), opened on a click for
  the numbers, link, recipients and buttons; New Hot Sheet on top jumps to
  the form. The sheet a POST worked on comes back open
  (`$_SESSION['pt_chs_open']`). In the form Location is last, and a price
  gets its commas as it is typed (`.chs-money`).
- **Send automatically** (stage 4, 2026-12-25): a select in each sheet's
  Recipients block (Off, When there are updates, Daily, Weekly + the day),
  saved on change through the site's `schedule` action. The website's
  `send_hot_sheets.php` does the sending at 8:00 Mountain.
- **The admin side: `template_hotsheets.php`** (2026-12-25; a card on
  Admin Home, super admins): the same page in the admin frame for the
  agent chosen in the picker (`?agent=<account id>`). Both pages are
  `inc/client_hotsheets_ctl.php` (the POSTs and the data) and
  `inc/client_hotsheets_body.php` (the sheets and the form); each sets
  `$chs_self` and `$chs_edit` first, the admin page also `$chs_admin`. A
  change to the page is made in those two files. A sheet belongs to the
  agent, so nothing is saved under the admin's own name.
- `inc/client_hotsheets.php`: `chs_call()` talks to the site's
  api/hot_sheets.php (AGENT_SYNC_TOKEN; address derived from
  SITE_AGENT_SYNC_URL, override SITE_HOT_SHEETS_URL); `chs_read_form()`
  turns the form into the site's filter. The site checks every value again.
- **Who sees it: `chs_open()`, today `is_super_admin()`** (Nikki,
  2026-12-10: "Super admin only (me)"). The pages 404 for anyone else and
  `portal_header()` adds the My Tools link under the same test. Nikki has
  no agent account, so she works in View as agent and what she saves
  belongs to that agent (by their web address key; a team has none).
  Opening it to agents is her decision: change `chs_open()` and the test
  in `portal_header()`, and then a preview by an admin who is not a super
  admin must not save (the page already refuses that).
- Not in tests/render_portal.php (no fake of a site API there).
- Recipients, sending and click tracking are not built (site plan, stages
  3 to 5). The Internal Hot Sheets above are a different thing and did not
  change.

**Location is one picker (2026-12-11):** the Communities areas, each shut
until opened; inside, each town with a tick and, under it, "Sub-areas": the
boards' own areas whose listings are mostly in that town (the site's facets
say which town; `chs_tree()` in inc/client_hotsheets.php). An area with the
town's own name is not listed again. A town and one of its sub-areas are
never saved together (the sub-areas win: the form unticks, and
`chs_narrow_towns()` drops the town on save), because any one place may
match and the town would bring everything back.

**The email side (stage 3, 2026-12-11):** each sheet's card has an Email
block, titled Recipients: a "Me" tick (the agent, at the address the
site has for them; an agent may be the only recipient), then the people it
goes to (up to ten with the agent; name, email, last sent, clicks, Remove), an add form with the tick "They asked to receive this from me",
Send now, Preview email (`portal/client_hotsheets_email.php`, the site's
HTML in a tab of its own) and Send me a test (to the signed-in person).
All of it is the site's: `recipient_add`, `recipient_remove`, `send`,
`send_test`, `email_preview` on its api/hot_sheets.php. The site builds the
email, sends it, counts the clicks and talks to Follow Up Boss; nothing is
stored here. The block shows once the site says `email_ready`.

## Anyprop feed lookup (anyprop_debug.php, 2026-10-02)

Admin page ("Anyprop Feed" button on the roster): search Anyprop's Member or
Office resource by name / email / MLS id / office id, per board or all, and
see the summary table plus the raw JSON. Reads only, same credentials as the
roster sync, no cache. Built when Jonathan Boxer's Vail and Telluride
identities were missing: both Anyprop and the old Spark feed showed him at
Christie's on VBOR (last changed 2026-05-06), and Anyprop's Telluride feed
has no Mont Haus office at all (docs/vail-member-check-2026-10-02.md), so
the fix is at the boards, not in the feed. Name search is `contains` on
MemberFullName in several casings because Anyprop cannot filter on last
name and `contains` is case-sensitive.

Lists (Nikki, 2026-11-16, after asking for Aspen's members as a spreadsheet):
Members can also be searched by **company** (`contains` on OfficeName, same
four casings) or as **everyone on the board** (a board is required; offices
too), with a **Status** filter (MemberStatus / OfficeStatus, filtered by
Anyprop). **Member type** cannot be filtered at Anyprop (not in the Member
whitelist: MemberEmail, MemberFullName, MemberMlsId, MemberStateLicense,
MemberStateOrProvince, MemberStatus, ModificationTimestamp, OfficeKey,
OfficeMlsId, OfficeName, OriginatingSystemName, anyprop_MemberPhone), so the
page shows each type in the results with its count and keeps the picked one
after fetching every row. Up to `APD_MAX_ROWS` (5,000), following
@odata.nextLink 500 at a time; Aspen's whole board is 1,710. **Download CSV**
(Board, First Name, Last Name, Company, Email, Status, Member Type, MLS ID,
Office MLS ID; UTF-8 with BOM for Excel) and **Download JSON** re-run the
search and return every row; the page draws the first 200 records of the raw
JSON.

`spark_debug.php` (deleted 2026-10-19 with the rest of Spark) was the same
tool against a board's own Spark (FBS) RESO feed, to compare with Anyprop: tokens from inc/db.php (Aspen, Vail) or one
pasted into the form (POSTed, kept in the PHP session, "Forget token"
drops it; never in a URL or on disk). Spark honours only `eq`: startswith()
and contains() return 200 with an empty list, so member searches are exact
and an office NAME search pages through the whole Office list and matches
in PHP (`*` lists every office).

The table (Nikki, 2026-11-16: "quite useful and could be for the other
admins as well"; the Admin Home card is for every admin): real headers, not
feed names (`apd_catalog()`: field => header, shown by default, group); a
click on a heading sorts (up, down, back to the feed's order; blanks last,
dates by the moment, shown in Mountain time); **Columns** shows or hides any
field the result carries, remembered per browser per Members / Offices
(localStorage `apdCols:Member` / `apdCols:Office`). A field with no entry in
the catalog is still offered, under its feed name spelled out
(`apd_auto_label()`); `APD_SKIP` lists what is never a column (credentials,
nested values). The rows go to the page as one JSON block (`#apdData`) and
the script draws the table, so neither sorting nor the column choice makes a
request. **Download CSV carries the columns showing** (`?cols=`, the same
`apd_cell()` values; without it the default ones, which are the columns she
asked for that morning plus Updated). The request and the raw JSON are in a
`<details>` that is closed until opened, with Download JSON and Copy. To
name a new field, add it to `apd_catalog()`: nothing else lists them.

## Listing Feedback (2026-12-17, super admin only while it is tried)

My Tools > Listing Feedback (`portal/feedback.php`, `inc/feedback.php`,
functions `lfb_*`, `assets/css/feedback.css`). An agent picks one of their
listings (live MLS listings, then pocket listings: `lfb_listing_choices()`)
and an event (Broker Open, Open House, Showing) with its date and hours, and
gets a feedback form on monthaus.com/feedback/{code} with its own QR code.

- **The website stores everything**: the form, what visitors send in, the
  email of each response to the agent, the open house leads (the site's
  api/feedback.php through `lfb_call()`, AGENT_SYNC_TOKEN; site
  docs/HANDOFF-listing-feedback.md). No table here. A change to a form's
  fields is made in both.
- **The QR code is an ordinary `qr_codes` row** owned by the agent's
  account, made on the first save (`lfb_qr_ensure()`): code `fb` + the first
  six characters of the form's code (eight characters, so the triangle
  fits), label "Feedback: {name}", destination the form's page. It is in
  the agent's QR Codes list and counts scans like any other. A deleted
  form's code is paused, never deleted (`lfb_qr_pause()`).
- The page shows each form as its own block: scans, responses, average
  impression, the count of each answer, the QR code with PNG and SVG
  downloads (scanned on the page before saving, as on qr_codes.php), the
  link, every response. **Print QR Code Sign** (`portal/feedback_sign.php`) and **Print Feedback Form** (the same page with `&paper=1`: the questions on paper to fill in by hand, no QR code; Nikki, 2026-12-17: agents get both). The sign is a
  Letter page of two half sheets, printed from the browser.
- **The admin side** (Nikki, 2026-12-17: "under Print Templates ... rather
  than having its own card"): a card in the Print group of Digital + Print
  (`digital_print.php`) opens `template_feedback.php?agent=<id>`, the same
  page in the admin frame for the agent chosen in the picker, never the
  portal in preview. Both pages are `inc/feedback_ctl.php` (the POST and
  the loading) then `inc/feedback_body.php` (the page); each sets
  `$lfb_self`, `$lfb_edit`, `$lfb_sign`. With no agent chosen the admin
  page lists every agent's forms (the site's `?all=1`). feedback.css
  carries the portal pieces the admin frame lacks, under `.lfb-admin`.
- **Existing Forms is a dropdown** (Nikki, 2026-12-17: "these could build
  up quite quickly so we don't want to have the big block for every one"):
  one form's block is shown at a time, the one chosen, or the one just
  saved, opened or closed (`$_SESSION['pt_lfb_open']`), or `?form=<id>`.
  New Form sits under it.
- **Compact controls** (Nikki, 2026-12-17: "pill buttons NEVER need to be
  this big"; big inputs and buttons look "unprofessional and sprawling"):
  the last block of feedback.css sets small pills (13px), 14px fields and
  buttons, and puts New Form in a card. A new form on marketing starts at
  these sizes; fields go back to 16px only under 640px (iOS zoom).
- **Feature photo** (2026-12-17): the form lists the chosen listing's
  photos (`portal/social_photos.php`, the page sets `$lfb_photos`) and
  posts the chosen one's board address as `photo`; the website keeps it
  only when it is one of the listing's own. None chosen = the first photo.
- **Open to every agent since 2026-12-17** (Nikki: "Let us make it live on
  the agent portals now"): My Tools > Listing Feedback on every portal
  (not a team section), and the Digital + Print card for every admin, who
  may make forms for an agent on the admin page. `lfb_open()` is still the
  one gate: closing it again is that function only.

## Listing Kit (live 2026-12-20, OPEN TO EVERY AGENT since 2026-12-21)

One page per listing that gathers the tools for marketing it and, under each,
what the person has already made for that listing (Nikki, 2026-12-20). **The
tools are options, not required and not recommendations**: no ticks, no order,
no "done". My Tools > Listing Kit (`portal/kit.php`), first in the menu and
only for an account with a listing (`portal_kit_in_menu()`); admins from
Digital + Print > Listing Kit (`template_kit.php`, the agent picker, every
tool opening its ADMIN page). Both draw `inc/kit_body.php`; the work is
`inc/listing_kit.php`.

- **Who sees it: `kit_open()` in inc/portal.php**: every agent since
  2026-12-21 (Nikki), in the menu only for an account with a listing. That
  function is the one switch.
- **Nothing new is stored for saved work.** The kit reads what the builders
  already keep: a saved design's form `listing`, a saved video's
  `fields.listing`, a feedback form's market + listing_key on the website.
  A listing's id is the builders' own (`market|listing_key`); the Listing
  Post and the video use the admin list's id, which can be the other board's
  for a property on two boards, so a kit listing carries both (`ids`,
  `plan_id`). A pocket listing (`p:{id}`) has the options that need no MLS
  listing.
- **Saved work is each person's own** (their designs and videos, and designs
  an admin made for their account). A co-lister does not see the other's.
- **Every builder opens on a listing with `?listing=`**: post.php (also
  `set=1` for a carousel), video.php (`new=1&kind=listing`), flyer.php,
  brochure.php, leave_behind.php, feedback.php (`m:{market}:{key}`), and
  the admin pages the same. A new listing tool takes it too and gets a row
  in kit_body.php.
- **QR codes**: the account's codes with where each goes now. Most agents
  keep one Yard Sign and one Open House code on their listings page (Nikki),
  so "Point at this listing" asks first; it posts to portal/qr.php.
- **Digital ad space**: a request to the marketing team naming Aspen Daily
  News and / or Vail Daily (`KIT_AD_PAPERS`), saved in `marketing_requests`
  (kind `ad_space`, found again by its title) and emailed like the QR code
  request. Nothing is sent in a preview. Admins see the requests, not the form.
- **Ads running for the listing** (`kit_ads()`): an ad is FOR a listing when
  a link of the ad or its art opens the listing's page on monthaus.com (the
  Target URL; never the ad's name). Active and about-to-start ads of the
  account and its teams, as portal/advertising.php finds them.
- **Market Report place** (`kit_market_place()`): the report place named
  like the listing's town, else the board's first place.
  `KIT_MARKET_TOWN` sends a town to another town's report: Mountain Village
  always opens Telluride (Nikki, 2026-12-20).
- Not built yet: the Open House and Broker sign-in sheets (stage 2; Sierrah
  Smith's two PDFs are the model), going back to the kit after a save.

## Dynamic QR codes (qr.monthaus.com, 2026-09-28)

Printed QR codes encode `https://qr.monthaus.com/<code>`; where each one opens
is changed in `qr_codes.php` without reprinting. Same instance, same docroot,
same database as this site.

- `qr.php` (docroot) is the redirect. `deploy/qr.monthaus.com.conf` rewrites
  EVERY request on that host to it with `[END]`, so nothing else in the docroot
  is reachable through qr.monthaus.com. On marketing.monthaus.com it just
  sends you to `qr_codes.php`.
- Always **302 + `Cache-Control: no-store`, never 301.** A cached 301 would
  stop a code from ever being repointed for anyone who scanned it once.
- **Never an error page.** Unknown, paused, database down, fatal: all go to
  `QR_FALLBACK_URL`. `inc/db.php` die()s on a failed connect, so qr.php
  registers a shutdown function that turns any unplanned exit into that
  redirect. Keep it.
- Destinations must pass `qr_dest_error()`: any https address since
  2026-11-16 (Nikki: "they should be able to point these anywhere, including
  a personal website"); until then only monthaus.com. A destination is only
  ever set by a signed-in admin or agent and every change is logged, and
  qr.php re-checks the stored URL at scan time. `QR_ALLOWED_DOMAIN` now only
  decides which destinations get the utm tags (ours).
- `dest_type = 'profile'` is resolved at scan time to
  `PUBLIC_SITE_URL/broker.php?s=<slug>`, so those codes move to monthaus.com
  by themselves when PUBLIC_SITE_URL changes at go-live.
- Codes are **immutable, and never deleted once scanned** (they are in
  print). Since 2026-09-30 a code with `scan_count = 0` shows Delete (row,
  its changes and daily counts go; the name becomes free); the DELETE
  re-checks `scan_count = 0`, and the Test link counts as a scan. Pause sends
  scans to the fallback; repoint and resume to reuse. Every change is logged in
  `qr_code_changes`; scans are counted in `qr_codes.scan_count` and per
  Mountain-time day in `qr_scans_daily` (no IP or user agent stored).
- Scans are sent on with `utm_source=qr&utm_medium=print&utm_campaign=<code>`
  unless the destination has its own `utm_source` (`QR_ADD_UTM`).
- QR images are drawn in the browser (qrcode-generator 1.4.4 from cdnjs),
  error correction Q, 4-module quiet zone. SVG for print, 2400px PNG.
- **Centre marks.** `assets/js/mh-qr.js` draws every code (the page no
  longer has its own drawing code). **Triangle only since 2026-10-01**
  (Nikki: the printed signs use it, so the admin page and the agent portal
  show and download the triangle; the Triangle/M/None chooser was removed; a
  code over 34 characters is drawn plain). The mark applies to previews and downloads; nothing is stored with the
  code, because the encoded address is identical either way. With a mark:
  error correction H instead of Q, modules under the mark and a 0.6-module
  white outline are left out, mark at 34% (triangle) / 25% (M) of the code's
  width, outlines copied from Final Logos. Without one the pattern is exactly
  what the page drew before. Versions 7+ (codes over 34 characters) have an
  alignment pattern at the centre, so they are drawn without a mark and the
  download asks first. Every download is decoded on the page with jsQR
  (`MHQR.verify()`) and refused if it does not read back exactly; a marked
  code is never saved when the checker failed to load. `tests/qr_marks.html`
  (serve the project root over http) decodes every mark x code length with
  jsQR and ZXing, sharp and blurred; run it after changing mh-qr.js.
  Squares across (quiet zone excluded) by code length, measured 2026-09-30:
  <=8 chars 29 plain / 33 marked; 9-10: 33 / 33; 11-21: 33 / 37; 22-34:
  37 / 41. So the form recommends codes of 10 characters or fewer, and each
  code shows its count.
- Migration: `sql/qr_codes_v1.sql`. Constants: `QR_*` in `inc/config.php`
  (defaults also in `inc/qr.php`). Never change `QR_BASE_URL` once printed.
- **One code on two portals (2026-10-26, sql/qr_code_shares_v1.sql).** Nikki:
  kc-open is on Kimberlee Coates's open house signs, but Jackson Horn (her
  son, not a team row with her) runs the open houses and needs to repoint it.
  `qr_code_shares` (qr_id, intake_id) puts a code on another agent's portal
  WITHOUT moving it: `qr_codes.intake_id` stays the owner, so the admin page
  still groups it under her and "profile page" still means hers. Both see
  and change the same row (one destination, never two). `qr_scope_sql()` in
  inc/qr.php is the one clause ("owned by one of these ids, or shared with
  one") used by portal/qr.php (list and the owned check), portal/index.php
  (the count), agent.php's QR card ("shared from …") and the admin page's
  `?intake=` filter; `qr_shares_ready()` guards it until the migration has
  run. Set ONLY on the admin page: "Also on the portal of" boxes in a code's
  Change form (agents and teams, never staff, never the owner), logged in
  qr_code_changes as `shared` / `unshared` with the agent's name; a delete
  takes the shares with it. The portal shows "Kimberlee Coates · shared with
  you" on the card and says whose it is on the edit page; it cannot share.
  tests/render_portal.php covers it (Jackson sees and changes kc-open, never
  her other code; Jonathan sees nothing; before the migration the share is
  simply absent).
- `marketing_intakes.coll_oh_qr_code` / `coll_oh_qr_url` (open house signs in
  the old intake form) predate this and are not connected to it.

### Server setup (one time)

1. DNS (AWS DNS zone for monthaus.com): A record `qr` -> the same static IP
   as marketing.monthaus.com (35.161.76.244 on 2026-09-28).
2. Upload with Nova, then on the instance:

```bash
sudo mkdir -p /var/www/letsencrypt
sudo cp /var/www/marketing.monthaus.com/deploy/qr.monthaus.com.conf /etc/apache2/sites-available/qr.monthaus.com.conf
sudo a2ensite qr.monthaus.com
sudo /usr/sbin/apache2ctl configtest && sudo systemctl reload apache2
sudo certbot certonly --webroot -w /var/www/letsencrypt -d qr.monthaus.com
sudo systemctl reload apache2
sudo certbot renew --dry-run
```

The :443 block is inside `<IfFile>` on the certificate, so the file loads
before the cert exists (serving only the ACME challenge on :80) and HTTPS
comes up on the reload after certbot. Webroot, not `--apache`: the Apache
plugin rewrites vhost files, which is how 000-default.conf once hijacked this
site's hostname.

3. Check: `curl -sI https://qr.monthaus.com/anything` must be a 302 to
   https://monthaus.com, and `curl -s -o /dev/null -w "%{http_code}\n"
   https://qr.monthaus.com/inc/db.php` must also be a 302 (never the file).

## Leadership and staff (2026-10-01)

Spec: `docs/HANDOFF-leadership-and-staff.md` (Phases 1 to 3 here; Phase 4 on
the site). Migration `sql/leadership_v1.sql`.
- `entity_type` 'staff' = a person on the Leadership page who is NOT an agent
  (Nikki Boxer, Kellee Anderson). **`mk_agents_only_sql()`** (renamed from
  mk_team_sql, which is now an alias) appends `entity_type = 'agent'` to every
  agent query, so staff (and teams) never reach the roster feed's `agents`,
  MLS matching, Hot Sheets, Pipeline crediting, the agent stepper or Website
  Order. Separately excluded: the roster (`agents.php`, `$no_staff`), Billing,
  the invoice-split picker; QR codes treat staff like teams (no profile page);
  `users.php` never offers staff as a portal account; the portal refuses them.
- `agent.php` for staff: Profile tab only (Contact, Headshots, QR codes,
  Leadership); no onboarding checklist is seeded; `add_identity` is refused.
- `leadership.php` (admin, "Leadership & Staff" on the roster): drag-order the
  Leadership page (leadership_sort 10, 20, ...), add/remove people, add a
  staff member (goes straight to their page for a headshot), staff list.
  Agents show on the site's Leadership only while web_status is approved.
- Feed: `api/roster.php` adds a top-level `leadership` array (key, type,
  agent_key = slug for agents / null for staff, name, title, email, phone
  E.164, portal-hosted headshots, sort). `agents` is unchanged and staff-free.
  No `leadership` key before the migration = "old feed" to the site.

## Agent portal (portal/, 2026-10-01)

**A print order's proof is a small thumbnail (2026-11-16).** Nikki: "the
proof image is way too big ... I want to be able to see the Where it is and
What it costs cards without scrolling down." On `portal/orders.php?id=` the
proof is one row (`.pt-proof`): a 96px square, cropped to fit, that opens
the full file, with Open and Download beside it. Not the full-width
`.pt-gallery` figure, which stays on an advertising placement's creatives.

### MH Send under My Tools (2026-10-25)

`portal_send_item()` (inc/portal.php) puts **MH Send** (send.monthaus.com,
the B2B emails) first under My Tools, in a new window, for a person whose
account (or team) holds an identity on an Aspen or Vail board:
`portal_context()` now returns `markets` (distinct `agent_mls_ids.market`
for the context's ids). Nikki, 2026-10-25: only Aspen and Vail members for
now, everyone later (then drop the board test). `MH_SEND_URL` and
`MH_SEND_BOARDS` in inc/config.php override the defaults if ever needed.
Deployed with MH Send's go-live, not before: until send.monthaus.com's
allow-list opens, the link would land agents on a 403. Live 2026-11-02 as
**B2B Portal** (`MH_SEND_LINK` on the server). Since 2026-11-03 (Nikki: "I
want to make it obvious") the same item is ALSO a top-level **B2B Portal ↗**
in the dark menu right after My Tools (`portal_header()` appends
`portal_send_item()` to the nav array; a top-level item whose path starts
with `http` renders as a new-window link, never "on"), still only for the
same Aspen and Vail members. On a phone it is the last entry of the stacked
menu. The home page's My Tools cards do not carry it.

**One "MH Send" menu for every agent once Client Emails opens (Nikki,
2026-11-14):** "B2Bs are only for Aspen and Vail. The email system is for
all our agents on every board." With `MH_SEND_CLIENT_EMAILS` true in
inc/config.php, `portal_send_item()` returns a GROUP instead of the single
link: a top-level **MH Send** dropdown after My Tools holding **B2Bs**
(Aspen and Vail members only, `MH_SEND_URL`) and **Client Emails** (every
agent, `MH_SEND_EMAILS_URL`, default
https://send.monthaus.com/newsletters.php), both in a new window. It
replaces BOTH B2B Portal links (the one under My Tools and the top-level
one). **On since 2026-11-14** (Nikki: "Let's make the client emails system live"). It went on in the
same breath as `NEWSLETTER_AGENTS_OPEN` in send.monthaus.com's server
config, never before (the link would land agents on a refusal). While it is
off the menu is exactly as before.

**Home and Blog in the MH Send menu, and an MH Send section on the portal home (Nikki, 2026-11-24).** The menu is
**Home** (send.monthaus.com's own home, which shows the same places as cards), **B2Bs** (Aspen and Vail), **Client
Emails**, and **Blog** below it. The portal home (portal/index.php) ends with an **MH Send** section: a card for B2Bs,
Client Emails and Blog, each in a new window, for whoever has the menu. **Blog is shown only when it would open for
that person**, and MH Send owns the answer: `portal_send_blog()` asks its `api/blog_state.php` ({open, keys}; Bearer
`SEND_ROSTER_TOKEN`), keeps it five minutes (`send_blog_state.json` in the system temp folder: /var/log/mh-marketing
is not writable by Apache), and says yes when blogs are open to every agent (a Send admin's switch on MH Send's
blog.php) or the agent's own slug has a blog; never for a team. There is NO switch for it here: do not add one. With
no answer ever from MH Send there is no Blog link. `MH_SEND_HOME_URL` overrides the address.

Plan and status: `docs/AGENT_PORTAL_PLAN.md`. Built so far: Phases 0, 1, 2
(creative uploads, 2026-10-06) and the Advertising / Print orders pages.
- `inc/portal.php` `portal_context()` is the ONLY way a portal page learns
  whose data to show: `users.intake_id` read from the database on every
  request (not the session), refused with a 403 that names the gate (no link,
  inactive, archived, staff, migration missing). Never take an account id from
  the request; an item id from the request (a QR code) is used only after
  checking it belongs to `ctx['ids']` (account + a team's members).
- Admins preview any account with `?preview=<intake id>` (banner shown;
  `portal_url()` keeps it on links). An agent's `?preview=` is ignored.
- `users.php` sets the account: **a login links to a PERSON, never a team
  row (Nikki, 2026-10-08)**; the picker leaves teams out and portal_context()
  refuses a login pointed at one (403 naming the team). A team's marketing
  is shown on each member's own portal as its own section: `ctx['teams']`
  (from `team_members`) and `ctx['scopes']` (the person first, then each
  team) drive home, advertising, orders and spend; each page loops the
  scopes and labels a team's section with its name, "The team paid" in
  place of "You paid", and a detail page carries the team's name. **A team
  is marketing, nothing more (Nikki, 2026-10-14):** on a member's Home the
  team's cards follow their own under a heading of their own, "WB Marketing"
  (2026-10-17; they used to sit inside My Marketing), and every team
  heading carries the team's initials from its roster row (`scope['short']`:
  "WB Marketing Spend", "WB Advertising", "WB Collateral"; the name when the
  row has no initials). Every
  member sees the team's full spend (Nikki). asset.php and receipt.php
  check `intake_id IN (scopes)`; QR lists the person's and their teams'
  codes. Hot Sheets stay personal (by sign-in address). Spend's month view
  is per scope (`?m=&team=`; a team id that is not theirs falls back to
  their own). An admin previewing a team row (roster eye icon) sees the
  team's own section alone. **Admins have both** (Nikki, 2026-10-08): an
  admin whose login is linked to their own account opens `/portal/` for
  their portal (a banner links back to the admin pages) and `_nav.php`
  shows a "My portal" icon beside the Users cog for them. `index.php` and `agents.php` send
  role `agent` to `/portal/`. `roster.php` now calls
  `require_role('admin')` (a blank role used to pass its own check).
- `portal/qr.php`: agents change their codes' destination only (profile page
  or a monthaus.com page via `qr_dest_error()`), logged in `qr_code_changes`.
  Since 2026-11-15 the change is made in the code's card on the list (no
  separate edit page; `?edit=` shows the list). Three choices since
  2026-11-16 (Nikki), on the portal AND on the admin page:
  **Profile page**, **Listings page** (the site's `/{slug}-listings`,
  `qr_listings_url()`), **Other** (any https address).
  - Portal (`portal_qr_menu()`): about the SIGNED-IN person, whoever owns the
    code. On a team, Profile page has a dropdown (My profile, each teammate)
    and Listings page has one (My listings, "{Team} listings"). "On a team" =
    a member of a team with a listings page on the site (`mk_site_teams()`,
    from `teams` in the site's api/boards.php; `qr_site_teams_with()`).
    "Your pages" above the cards links every choice.
  - Admin (`qr_read_dest()`, `qr_dest_state()`, `qr_dest_controls()`, the
    `TEAMS` script data): about the BROKER picked. An agent: no dropdowns. A
    marketing team account: Profile page lists its members
    (`qr_team_members()`), Listings page lists the team's page then the
    members. The address beside each choice is a link.
  - A marketing team account and a site team page are tied by their MEMBERS
    (`qr_site_team_of()`: exactly the same web addresses), never by name.
  - Stored as `url` destinations (`dest_type` is ENUM('profile','url'))
    except an agent's own profile on their own code, which stays `profile`.
    A form opens on the choice whose address the code goes to now, else
    Other with the address in the box.
- `portal/spend.php`: month by month from `mh_agent_financials()` (same
  function as Billing), account only (Weber Boxer Group = the team row).
  "You paid" / "Mont Haus paid" / "Being finalised" (undecided who-pays).
  NEVER invoiced/billed/paid status or `marketing_billing_months`; the test
  asserts those words never appear. `portal/receipt.php` streams a collateral
  receipt by order id after checking the order's intake_id is the account.
- Questions and requests go to `PORTAL_MARKETING_EMAIL` (marketing@monthaus.com,
  Nikki 2026-10-01: the team inbox, not a person, and no phone number). Sent by
  `portal_send_mail()` (SendGrid API, from portal@monthaus.com, Reply-To the
  agent), NOT `hs_send_email()`, whose Hot Sheet allowlist would block it.
- QR Code Request (`portal/qr.php?request=1`): saved FIRST in
  `marketing_requests` (sql/marketing_requests_v1.sql), then emailed; the email
  outcome is stored on the row, and a failed send tells the agent to email
  marketing@ directly. Shown as "Request ›" on home when they have no codes,
  "Review + Edit ›" when they do, plus "Need another QR code?" on the list.
  The destination is the exact URL pasted from the browser, held to
  `qr_dest_error()` (https, monthaus.com) like any QR destination.
- **Creative on the portal (2026-10-06, sql/creatives_v1.sql).** Nikki
  (2026-09-08): creative is UPLOADED, never a Dropbox link. An image or PDF
  on each advertising creative (`marketing_campaign_assets.image_*`) and a
  proof on each collateral order (`marketing_collateral_orders.proof_*`),
  uploaded on agent.php's Add/Edit Creative and order forms, stored in
  `CREATIVES_DIR` (/var/www/creatives, outside the web root, beside
  receipts) by `inc/creatives.php` (`mk_store_creative`: JPG/PNG/GIF/PDF,
  16 MB since 2026-10-09, was 8; a 720px JPEG thumbnail made ONCE at upload
  with GD, never on page view; a PDF's first page via Imagick, else Ghostscript
  directly, since Debian's ImageMagick policy refuses PDF; else a PDF tile).
  `cron/import_dropbox_creatives.php` (2026-10-09) fetched the Dropbox-linked
  creatives and proofs onto the portal through the same store function
  (`mk_store_creative_from_path()`); `--rethumb` makes missing thumbnails;
  folder links cannot be fetched and are uploaded by hand.
  Served by `creative.php` (admin, by id) and `portal/asset.php` (the owning
  account only; a JOIN on `c.intake_id`), each with `?thumb=1` / `?dl=1`.
  Shared or duplicated placements copy the files per copy
  (`mk_own_asset_files`), like receipts; deleting a creative, order or
  placement unlinks its files. **A creative added, changed or removed on
  one copy of a shared placement follows to the other copies**
  (`mk_mirror_asset_add/update/delete`, called by agent.php's three creative
  handlers; siblings matched by label + link + target, NULL-safe; Nikki,
  2026-10-09, after the shared Vail magazine page showed on one portal
  only). `import_dropbox_creatives.php --mirror` repairs copies that missed
  one. Nothing uploaded = no placeholder picture on the portal, the line
  "Contact marketing@monthaus.com to see the creative." instead
  (`portal_no_creative_html()`). The old `file_url` links stay as "Open
  original" on advertising; an order shows none (Nikki, 2026-12-09). `$has_creatives` / `$has_proofs` are computed above agent.php's
  early close; every handler guards with `mk_column_exists()`.
- **Memberships (2026-10-14).** `portal/memberships.php`, under My
  Marketing: one card per membership (a `marketing_campaigns` row with
  `medium = 'membership'`, entered on the admin Advertising tab): the
  organization, its state in plain words (`portal_membership_state()`:
  Active member / Renews soon, 60 days out / Renewal due, the date passed
  and nobody marked it ended / Starts … / Ended / Being set up), "Member
  since … · Renews …" (`portal_membership_term()`), a "Visit {host}" button
  to the organization's website (the placement's target_url), the shared or
  team note, and the spend line from the same `mh_agent_financials()` lines
  by `ref_id`. No `?id=` detail: the card says everything there is. Ended
  memberships sort last. Never dues as a figure, notes, the receipt or
  billing words. `portal/advertising.php` and the home ad count leave these
  rows out (`portal_is_membership()`); Home gets a fourth card per scope
  ("You are a member of Ridgway Chamber of Commerce, renewing soon.",
  ended ones not counted). On Spend the line is the organization's name
  with the kind "Membership". **Only a person who has one sees the word
  (Nikki, 2026-12-19: it confused everyone else).** `portal_context()`
  counts the membership rows of the person's scopes into
  `$ctx['memberships']`; `portal_header()` drops Memberships from the My
  Marketing menu when that is 0, and Home's "No … yet" text never names
  memberships. Nobody is named in the code: adding a membership on an
  agent's Advertising tab is what turns it on for them.
- `portal/advertising.php` and `portal/orders.php`: cards (picture: an ad's
  is the whole ad small in its own shape, `.pt-adpic`, never a cropped
  square, and a click on it opens the file in `portal_lightbox()`; title,
  what an ad costs as it was set up, `portal_campaign_cost_words()`:
  "$750/mo", in line with the dates and never a running total (2026-11-30),
  plain-word state, when, spend from the same `mh_agent_financials()` lines
  by `ref_id`), `?id=` opens one; an id from another account is a 404 with
  nothing in it (the detail is picked from the already-scoped list). Shown:
  outlet, name, print/digital + ad size, dates, creatives, cost. NEVER
  budget, notes, UTMs, vendor, order number, receipts or billing words.
  Nav: Home, Internal Hot Sheets, Advertising, Collateral, Spend, QR
  codes, Brand & templates. **Brand & templates (2026-10-10):**
  `portal/brand.php` links the brand guidelines (`/brand-guidelines/#downloads`,
  the logo ZIP and SVGs to download) and the business card and yard sign
  template galleries, which moved from monthausint.com/assets/marketing to
  `brand-guidelines/business-cards/` and `brand-guidelines/yard-signs/`
  (static HTML + PNGs, no sign-in, like the guidelines). The whole
  `brand-guidelines/` folder is in git since that day (it was published
  from Nova before; local and server matched). Since 2026-10-29 (Nikki)
  the yard sign gallery is broker-only (the team versions are deleted) and
  carries the open house signs too (corporate, team, broker, arrow left or
  right; moved that day from monthausint.com's openhousesigns.html, the
  last gallery left there). portal/yard_signs.php mirrors the public page
  and must change with it. The guidelines page links both galleries under
  its business card figures. **Palette (2026-10-30, Nikki):** the guidelines'
  Color section is the website's Slate scheme (site main.css, light-theme
  :root: ink #1F242C, slate #55637A, deep slate #4A5566, off-white #F6F7F9,
  charcoal blue #2B3038, pale slate #AEBBCC; the logo black stays #231F20).
  Cream, bronze, brass and the presentation golds are retired; the brochure,
  direct mail and corporate presentation samples are commented out until
  new work in the new palette exists (business cards stay). A scheme change
  on the site means editing the swatches here by hand. The admin roster
  toolbar links the public page (Brand Guidelines button). Hot Sheets come first in the nav and the home cards and are
  called "Internal" (Nikki, 2026-10-07) because a Client Hot Sheets
  section (Phase 2) will sit beside them; portal/hotsheets.php is their
  own areas and frequency (see "Hot Sheets" above). **In an admin preview
  every page shows the ACCOUNT's subscription** (`mk_hs_subscription()` by
  intake id), never the admin's own row by sign-in address: until
  2026-10-08 the home card read the admin's row, so Bryan's preview said
  "You get ..." every area (Nikki's own six). The roster list
  (agents.php) has an eye icon per agent that opens their portal as an
  admin preview; the checklist count, Profile meter and Subs marks left
  the list the same day (the agent page has them).
- **Menu and My Profile (Nikki, 2026-10-12).** The nav is main tabs with
  sub-menus (`portal_nav()` in inc/portal.php, one place): Home ·
  Profile · Marketing (Spend, Advertising, Collateral; Memberships only for a person who has one) · Listings · Tools
  (no "My" on the menu since 2026-12-20, Nikki: "to save room", nor on the home page's headings since 2026-12-21; the Profile page's title keeps it; older notes here still say My Tools).
  **Listings and Tools are two menus since 2026-12-21** (Nikki: the one list "is getting SO long").
  Listings: My Listings (`portal/listings.php`, her name for it: the MLS listings, the pocket
  listings and the form to add a pocket listing), Listing Kit (for everyone, with a listing or without, since 2026-12-21; with none `portal/kit.php` says what My Listings says and has its Add a Pocket Listing button), Listing
  Feedback (not a team), Client Hot Sheets (super admin). Tools: Templates, Brand Tools, QR Codes,
  Market Report, Elevation Planner. A new tool about a listing goes in Listings. `portal_context()`
  counts the account's listings once (`listings_n` = [MLS, pocket]) for the home page; the menu
  reads no database (My Profile closes it before the header).
  (Elevation Planner, Market Report since 2026-10-18, Social Templates = portal/social.php, QR Codes, Brand
  Tools). Desktop: dropdowns; phones (< 720px): a Menu button opens a
  stacked list with every group's pages under its name; a page in a group
  also gets a row of sub-tabs under the header. Home mirrors it (a My
  Profile card, then My Marketing and My Tools sections). `portal/profile.php`
  is My Profile: name, email, title, headshot, MLS identities
  (agent_mls_ids), cell phone and current listings (`portal_listings()`,
  the Hot Sheet feed copy matched like the Instagram tool, drawn like the
  admin page's listing cards, last on the page) read-only; the bio (Quill
  from assets/vendor, the admin page's safe tags), social handles (an @
  before the box; a pasted address is parsed to the handle by
  `portal_handle()`, stored bare like agent.php) and the Hot Sheet
  subscription editable; a row of anchors under the header; and a contact
  form (marketing_requests kind `contact`, emailed via portal_send_mail).
  **Brand Tools inside the portal (Nikki, 2026-10-18):** portal/brand.php's
  three cards open portal pages with the portal header and menu:
  `brand_guidelines.php` lifts the PUBLIC page's <main> (brand-guidelines/
  index.html stays the one copy, still served to vendors) through
  inc/brand_embed.php, which makes its asset paths absolute, takes its own
  nav anchors as the jump row, and scopes its stylesheet under `.bg-embed`
  (its `:root` redefines --ink/--muted/--line, the portal's own variable
  names; html/body rules dropped). `business_cards.php` and `yard_signs.php`
  draw the galleries' pictures in portal cards with `portal_lightbox()`.
  portal_header() now draws a page's anchor row under a group's sub-tabs
  too (`.pt-subnav-wrap.jump`).
  **Logo Downloads (Nikki, 2026-12-19):** a fourth Brand Tools card opens
  `portal/logos.php`, a plain table, one row per logo version (full logo,
  M mark, triangle mark, small triangles, each in black and in white; a
  white one sits on the dark fill): clicking the picture downloads a ZIP of
  the EPS and the transparent PNG (built on request with ZipArchive), and
  the Web and Print columns download the PNG or the EPS alone. The files
  are Nikki's own from her Final Logos folder, kept in
  `brand-guidelines/assets/logos/downloads/` under one base name per
  version; the page's `$logos` list is the only thing served (the request
  picks a key and a kind, never a path). A version with no EPS in the
  folder shows PNG alone and its picture downloads the PNG; adding
  `{base}.eps` to the folder turns its EPS link and ZIP on with no code
  change (how the small triangles' EPS files were added on 2026-12-20:
  all sixteen files are there since). Never redraw or convert a
  logo: a new file comes from Nikki. Agent portal only.
  **Since 2026-12-20 (Nikki) Logo Downloads is the first Brand Tools card,
  and the guidelines' Downloads section (the old logo ZIP and SVG list) is
  the same table** ("it's much clearer"): `.bg-logos` in
  brand-guidelines/index.html, section `#downloads`, styled in
  brand-guidelines.css, so it shows on the public page (no sign-in, for
  vendors) and inside the portal alike. It is static: its links are the
  files themselves with the `download` attribute, and its ZIPs are prebuilt
  beside them (`{base}.zip` = that version's PNG and EPS). **A logo file
  added or replaced means: the file, its ZIP rebuilt, and a row in both
  tables (portal/logos.php `$logos` and the guidelines).**
  **The short bio is gone (Nikki, 2026-10-12):** `bio_short` is no longer
  read or written anywhere (the column stays). 2026-10-13 (Nikki): the
  contact form is the FOOTER of every portal page (portal_footer() reads the
  page's $ctx; posts to portal/contact.php, which returns to the page it
  came from); My Profile also edits Service areas (one per line in the box,
  stored joined with "; " as the admin page types them); the anchors row is
  drawn by portal_header()'s fourth argument, in the band above the title;
  phones show with periods (`portal_phone()`); the nav says "Templates" for
  portal/social.php ("More templates coming soon." in italics above its
  title; removed for go-live 2026-10-19, see Nav under Listing Flyer); the admin editor and the portal editor show a space between
  paragraphs (Quill's p + p). Later that day: an admin preview shows the
  footer form with its fields disabled (hidden, it looked unrendered); My
  Profile links "View your page on monthaus.com" (qr_profile_url(), shown
  only when web_status is approved, else "not published yet"); the social
  section is "Social + Digital" and the last field "Personal Website"; a
  preview never falls back to the admin's own email. **Wanted next (Nikki,
  2026-10-13, a SITE session):** friendlier agent URLs, monthaus.com/
  bryan-cournoyer in place of broker.php?s=bryan-cournoyer, with the old
  form redirected; qr_profile_url() here is the one place to follow it. **Every change an agent makes is emailed to
  marketing@ with who, what, before, after and when (Mountain time) and
  left as a note on their agent page** (`portal_change_alert()`,
  marketing_notes). A list field (towns served, Hot Sheet areas) is passed
  as arrays and reads as words: Added, Removed, then "Now (N)" with the
  towns grouped by area (`mk_towns_by_area()`), never the stored JSON keys
  (Nikki, 2026-11-04). The email's "Open their agent page" button goes to
  agent.php?id=; since the same day `require_login()` carries the page
  asked for as `?return_to=` through login.php, the Microsoft button, the
  silent bounce and the password form (`mh_return_to()` in inc/auth.php
  keeps a path on this site or nothing), so a link opened while signed out
  lands on that page and not on the home page. The website picks the
  fields up from the roster feed within the hour. The Hot Sheets form lives on the profile
  (inc/portal_hotsheets.php renders it); portal/hotsheets.php only takes
  the POST and sends a GET to the profile. `portal/elevation.php` is the
  Elevation Planner (its own section below, 2026-10-17).
- Pilot access = ACCESS_ALLOWLIST entry + role `agent` (or admin) +
  `users.intake_id`. Pilot (Nikki, 2026-10-06): Weber Boxer Group
  (Jonathan -> 30, Scott -> 21, Sara -> 23; the team row 8 is their
  section), Bryan Cournoyer -> 5, Jackson Horn -> 6. Admins (Jonathan,
  Jean-Michel) keep role admin and link to their own account.
- Tests: `tests/render_portal.php` (124 assertions: isolation between
  accounts on every page and on asset.php, someone else's code or id refused
  on GET and POST, preview rules, refusals, the creatives query asked for
  the account's campaign ids only). Proven to catch a leak by breaking the
  ownership check.

### Instagram Posts (portal/social.php, 2026-10-11, reworked and opened 2026-10-12)

**Since 2026-10-28 the tool is "Listing Post/Story"** (the Templates card, the
page, the admin page template_social.php) and offers Listing and Open House
only; the Other kind moved to its own tool, General Social (next section).
Everything below still holds for the listing tool. Changes the same day
(Nikki): the logo switch is on every full-photo template, not the story's
alone (`logo` = top | bottom | center | none, `social_logo_places()`; a
post defaults to upper right, a story to lower left; the form keeps the
size's default until the agent picks a place; `story_logo` is still read
as a fallback name), so a listing post can drop the logo; the logo itself
is the full stack or the M mark alone (`logo_kind`, `social_logo_kinds()`,
the mark a touch shorter in each place, later that day); the label badge
sits upper left or upper right (`badge`, `social_badge_places()`; a post
defaults left, a story right; upper right with the logo upper right puts
the badge under the logo); the line style
"Small Caps Gold" reads "Small Caps"; the LIGHT look was rebalanced (the
bottom fade stops at 86 % instead of solid, so the photo and the ghosted
mark show through, and the top fade is stronger, .82 at the edge, so the
logo reads on a dark sky); the ghosted mark is .20 on dark (.16 was all
but lost, .26 too prominent) and .13 on light (was .09). A "Faint triangle"
watermark (the same triangle at half strength, in these tools and on the
Market Snapshot, which shares `social_marks()`) was offered for one evening
and removed on 2026-10-29 (Nikki: no different enough from the plain one);
a posted `mark=faint` falls back to the triangle.

### The builder's form since 2026-11-24 (Nikki; inc/social_body.php, both tools, portal and admin)

- **Photo step = tabs.** Listing Post/Story: MLS Photos (shown first), Upload
  Your Own, Stock Library. General Social: Upload Your Own (shown first:
  that is what people come for), Stock Library. One radio group across the
  panes. The listing tool asks social_photos.php for `?stock=1` (the flyer
  does not), and `social_post_from_request()` takes a `stock:` photo on a
  listing post too.
- **The stock library is folded into its regions everywhere** (here, the
  Market Snapshot's background photos, the plan tools since 2026-11-05):
  every region closed except the one holding the chosen or suggested photo.
- **Badge** is the word on screen for the label pill (field "Badge", "No
  badge", "Your badge text", step 1's "Badge place"); the code still says
  label. **Badge color** (`badge_color`, `social_badge_colors()` in
  social_render.php): Slate (default, the look's own), Charcoal, White, Brick.
- Phones (under 560px): smaller pills so a row stays on one line where it
  can; step numbers are white.
- **Pills are one size everywhere, the admin builders' size** (`.sp-pillopt
  span` in social.css: 12.5px, 4px 11px, a 1.5px line; the Templates
  page's choices, `.tp-opt`, the same). Nikki, 2026-12-03, of the larger
  pills the agents' builders had: "None of the pill buttons should be this
  big". A new builder does not set its own pill size.
- **Saving on an iPhone or iPad** (assets/js/template-save.js, also on the
  Market Snapshot): a page cannot write to Photos and iOS Chrome's download
  lands in Files, so there Download fetches the PNG and shows it with a
  Save to Photos button (the share sheet, opened by that second tap; the
  2026-10-12 Share button asked for the sheet with no fresh tap and
  errored) and "touch and hold" as the fallback. Other browsers download as
  before; any failure sends the form the plain way.
- The Home page's Templates card opens portal/templates.php (it pointed at
  the listing tool, which is how agents "skipped" the Templates page).
- **Templates is two doors, each with its own page and its own Saved
  Designs** (Nikki, 2026-12-20): portal/templates.php is only the heading
  and two cards. **Social Templates** (portal/templates_social.php) has the
  chooser below and ONE Saved Designs list of the saved posts, stories AND
  videos, newest first (a video: Open, Duplicate, Post version, Delete).
  **The chooser's order since 2026-12-20 (hers): What is it about?
  (Listing, Market Report, General / Other) > Video or Static (not asked
  for the market report, which has no video) > Post or Story (not asked
  for a video: a story and a reel are the same video, titled Listing Video
  or General Video).** The older order described below is history;
  portal/video.php with no video open redirects there, so there is no
  Saved videos page on the agents' side. **Print Templates**
  (portal/templates_print.php) has the five print cards and the saved
  flyers, brochures and leave-behinds only. `DESIGN_PRINT_TOOLS`,
  `design_list_for()` and `design_list_url()` (inc/designs.php) decide
  which list a design is on, and portal/design_saved.php returns to it;
  the list itself is inc/templates_saved.php. Builders link back to their
  own page ("‹ Back to Social Templates" / "‹ Back to Print Templates").
  A new print template joins `DESIGN_PRINT_TOOLS` and the print page's
  cards, whose text is one short sentence each (hers: no photo counts, QR
  code or "Download the PDF" on every card). **A saved PRINT design's card
  is its own first page, small** (hers: "an actual scaled down image of
  the item proportionally"): portal/design_page.php draws the saved form
  with the builder's renderer and the card shows it in a frame scaled to
  the card (`.tp-design-pic.page`, upright for a flyer, `wide` for the
  brochure and leave-behind). Nothing is stored. A social design's card is
  still its photo.
- **The agents' social chooser is one set of choices, not cards** (Nikki,
  2026-12-03; now on portal/templates_social.php, `.tp-create` in social.css): Create a
  New Social Post > Post, Story or Reel > (a story: Static or Video) >
  Listing, Market Report or General / Other. The `$tp_go` map there is the
  one list of where each pick goes, and each builder opens already set:
  post.php `?size=post|story`, general.php `?size=`, market_post.php
  `?format=`, video.php `?new=1&kind=listing|mine&for=story|reel`. The
  builders keep every option; the pick only sets the start and the page's
  title (Listing Post, Listing Story, General Post, General Story, Market
  Report Post, Market Report Story, Listing Reel, Listing Video Story,
  General Video Story, General Reel). A reel or a video story is of a
  listing or of the person's own photos or clip (General Reel since
  2026-12-03, her word). There is no market report video. The choices are
  pills the size of every builder's (`.tp-opt`; she, of the first, larger
  ones: "None of the pill buttons should be this big"). The admin's
  Templates page is unchanged. While
  `tpl_flow()` is false an agent gets the cards page and the old titles
  (General Social, Market Snapshot, Video).
- **Every template saves** (Nikki, 2026-12-12: "make all templates
  save-able to come back to later"): the three Listing Flyer templates keep
  their form as a Saved Design too (tool `flyer` in inc/designs.php; the
  saved `layout` says Display Flyer, One-Page or Two-Page Brochure;
  `$fl_save` / `$fl_design` from portal/flyer.php, the portal only). Opening
  one puts back the template, listing, text and the photos in order
  (inc/flyer_body.php, `SAVED`). A builder may give the card's picture
  itself (`window.mhDesignThumb`). A new template gets Save for later.
- **Saved designs** (Nikki, 2026-12-03: "the ability to save a design for
  later and the ability to duplicate"; inc/designs.php): Save for later in
  the three picture builders (post.php, general.php, market_post.php) keeps
  the FORM as posted, one JSON file per design in the person's own folder
  beside their uploads (CREATIVES_DIR/social/users/{user id}/designs/, no
  table), written by portal/design_saved.php. `?open=<id>` puts it back:
  the listing and general builders through `$pk_saved` as a week's piece
  is, the market card through `mhDesignApply()` and a `SAVED` branch at
  the end of its script (a new control with a name is kept by itself; one
  that needs a sync function called is added there). The Templates page
  lists them with Open, Duplicate (a second file, "{name} copy", opened at
  once), Rename and Delete. A design is named from its headline or place;
  saving again writes over the one open. A listing design whose listing is
  no longer the agent's opens the builder empty with a note. Videos keep
  their own list (Saved videos). The admin side has no Save for later:
  its Weekly Plans keep pieces.
- **The General post is the Listing Post's builder with no listing**
  (Nikki, 2026-12-03: "Carousel sets should be available on General
  template as well"). In the new flow portal/general.php includes
  inc/plan_body.php with `$pk_general`: the form's listing is
  `PLAN_GENERAL_ID` and `plan_general_listing()` (inc/plan.php) stands in
  for one, on the agents' side only (`plan_is_general()`). So it has Make
  a set, the closing card (the logo and the headline) and every placement
  the listing builder has; it keeps what General Social had: the text
  lower left to start, the logo on, no badge, four texts, the Mont Haus
  mountains until a photo is picked (a `placeholder` tile from
  plan_photos.php), no open house, no caption. Its endpoints are the
  listing builder's (portal/post_render.php, post_export.php,
  post_photos.php). While `tpl_flow()` is false agents get the old
  General Social (inc/social_body.php), which goes when the flow opens.
  A set's Add photo shows with one photo too.
- **Every agent builder takes the agent's own upload and the stock
  library, folded by area and shut** (the same day). A listing's video
  now lists the listing's photos, then the person's uploads, then the
  stock library (video_photos.php `kind=property`), and its upload box
  shows in every mode. A new agent builder does the same.
- The video editor's columns are `minmax(0,1fr)` (inc/video.php) so a long
  listing name or the per-photo rows cannot push a phone's page sideways.

### General Social (portal/general.php, 2026-10-28)

A post that is not about a listing, split out of the listing tool's "Other
/ General" kind (Nikki, 2026-10-28). Same builder (inc/social_body.php with
`$sp_general = true`), the kind fixed to Other. **The admin side
(template_general.php) needs no agent** (Nikki): the admin acts as
themselves through `social_context()` in inc/social.php, which every social
endpoint (render, export, photos, upload, delete, asset) calls instead of
portal_context(): with `?preview=admin` and an elevated admin it returns a
synthetic account (id 0, no listing ids, so social_listings() is empty),
`social_url()` writes the endpoint URLs for it, uploads are the person's as
always, and the export copy goes to CREATIVES_DIR/social/admin-<user id>/.
Everything else: the stock library and the person's uploads, every line
the agent's, no label by default. Three sizes: Post 4:5 (1080 x 1440),
Square 1:1 (1080 x 1080, type `square_other`; `social_formats()`,
`social_format_height()`, `social_template_format()` know 'square') and
Story 9:16. A **Text** switch (`layout`, `social_layouts()`): Lower left
(the usual words over the bottom fade) or Centered: the words sit in the
middle of the photo, centred, the headline a textarea (Enter = a new line,
120 characters, each line in the headline serif, sized by the longest
line), Text 1 and 2 under it, a soft veil over the whole photo (`veil` in
the palette: rgba(20,24,30,.42) dark, rgba(246,247,249,.50) light) instead
of the bottom fade, and no top fade unless the logo or a label is up there.
The logo: Upper right, Lower left, Center (above the rule and the centred
words, 200 px; offered only with Centered, the form hides it otherwise and
the server falls back to top) or None. The download name ends -square or
-story. `tests/render_social_sample.php` renders the new cases (square,
centred, no logo).

Instagram-ready PNGs (1080 x 1440) of an agent's own listings: template
(Listing General and Open House, keys photo and photo_openhouse: the photo fills the post, the words
sit over a fade at the bottom, two lines; the split family, Featured
Listing and Open House with a text block below the photo, is kept in
social_templates() but `offered => false` since 2026-10-12, Nikki) and
look (dark only since 2026-12-10, Nikki: "remove the light option on all templates": no Look row on any
builder, admin or agent; `social_themes()` and `market_card_themes()` list Dark alone, so a design saved as
light is drawn dark; the renderers keep their light colors unused), listing (a dropdown), photo (the listing's from
the site, or the agent's own upload) framed by drag + zoom, words (a
Headline and Text 1 to 4, each in a style: Small Caps (was Small Caps Gold), Large Serif,
Light, Italic Serif, Plain; a blank line takes no room), a label on the
photo (solid gold pill; ready-made, none, or custom), the Mont Haus logo
top-right on a soft top fade (2026-10-13; no drop shadow, Nikki), so the
words have the full width; a very long headline wraps, balanced. No agent headshot or contact details
(Nikki, 2026-10-12). Three templates offered since 2026-10-15: Listing
General and Open House (posts, 1080 x 1440) and Story (1080 x 1920; the
size follows the template, never a switch; a Story Open House exists with
`offered => false`: one Story, its lines free text, Nikki). A
story keeps a photo-only safe area of 190 px at the top and 170 at the
bottom (`social_template_format()`, `social_format_height()`,
`social_format_insets()` in social_render.php), places its logo by `story_logo`: upper right (the badge then moves to
upper left, like a post, and the date line sits under it at the left),
lower left above the rule (default), or none and a WATERMARK lower right, the agent's pick
(`social_marks()`, posts too since later that day): the ghosted triangle
(default; triangle_mark-dark.svg on light, a tight canvas, because
triangle_mark-black.svg has air around the shape and floated) bleeding off the edge (970 px wide, its
base on the bottom edge, right corner at x = 1300; assets/images/triangle_mark-white.svg on dark, the black mark on light, at
low opacity), the M mark flush to the corner (745 px, never cut off), or
none; and puts the label pill upper right. **Pick Template since later on
2026-10-15 (Nikki):** a Size switch (Post / Story) and a Template dropdown
(Listing / Open House / Other) in place of cards; the JS composes the type
key (photo, photo_openhouse, photo_other, story, story_openhouse,
story_other; `social_template_kind()`). Other = no listing: the agent's
uploads (social_photos.php?listing=__none), the Mont Haus STOCK LIBRARY
(assets/stock/<name>.jpg at 2048 px + thumbs/ at 400, captions in the
tracked assets/stock/stock.json, images server-only and git-ignored,
built 2026-10-15 from Nikki's "Mont Haus/Mtn Photos" folder, 40 photos,
Colorado and abroad; `social_stock()`, a tile's caption is its hover
tooltip; a new photo = a 2048 jpg + a 400 thumb + a caption line; BOTH
pickers group the library by region, 2026-10-19: `social_stock_region()`
in social_render.php reads the place from the start of the file name
(aspen-, vail-, steamboat-, ...) into nine groups in
`social_stock_region_order()`, mountain markets first, then Front Range,
Grand Valley (2026-12-25, the site's tenth area: `grand-valley-`, `grand-junction-`, `palisade-`, `fruita-`, `clifton-`; 117 photos that day),
Southeast Colorado (2026-12-04, the site's ninth area, named Southern Colorado until 2026-12-13: `pueblo-`, `trinidad-`
and its other towns), Colorado, Beyond Colorado; `social_stock_grouped()` returns the library
in that order; a new place prefix goes in the map or lands under Beyond
Colorado; since 2026-11-14 a tenth group, Lifestyle, comes last: people and
things rather than a place, file names starting `lifestyle-`, and an
eleventh after it, Mont Haus Branded: corporate images with the logo
already on them, `branded-`, 2000 px wide; 95 photos that day; send.monthaus.com keeps a copy of the map in its
inc/newsletter_builder.php, change both) plus the Mont Haus
mountains placeholder (assets/images/social-placeholder.jpg, chosen until
an upload is), headline "Alpine Roots. Global Vision." and Text 1 "Mont
Haus International Realty" to start, no label by default. Open House: the date and time line is free text
(`oh_when`, "Today 11am-2pm"), built from the pickers until the agent
types in it; on a story it sits under the badge, 34 px bold in the text
colour (`.whentop`; since 2026-12-23 in the badge's own corner, with a shadow, and
the same look above the headline: see "An open house's date and time is one look"). The page is "Instagram Templates" and the Templates landing
card "Instagram Post/Story"; git tag `templates-v1-20261015` is the
version before this change, kept at Nikki's request; the export window follows
the template. Live preview, Download PNG (no Share button: tried and
removed 2026-10-12). Plan and
mechanics: `docs/HANDOFF-social-posts.md`. The rules that must hold:
- **One render path.** `social_render()` (inc/social_render.php, standalone)
  makes the HTML; the preview iframe shows it and headless Chromium
  (`/usr/bin/chromium`, installed 2026-10-11) screenshots it for the PNG.
  Never draw the post in JavaScript. The framing box on the page applies
  the same zoom/focus CSS as a control only. `tests/render_social_sample.php`
  renders sample data (four looks) without a database.
- Everything posted is checked in `social_post_from_request()`
  (inc/social.php): the listing must be one of the account's
  (`social_listings()`: hs_listing_state by the account's and its teams'
  agent_mls_ids identities or name, live statuses plus the last week's
  closings, below), the photo one the site
  listed for it (session-cached by `social_photos()`) or an upload under
  THIS account's folder (`upload:<hex>`), else its primary; labels from
  `social_labels()` or 28 custom chars (`social_labels()` is the ONE badge
  list: the picture templates and, through `plan_labels()`, the plan tools
  and the Video page all read it, so a badge is added there once; the Video
  page's Badge has "Custom…" with `label_custom` too, 2026-12-04; the Listing
  Flyer's banners are their own list, `flyer_banners()`); line styles from
  `social_line_styles()`; lengths capped.
- **A closing stays in the listing dropdowns for 30 days (a week from 2026-10-24;
  30 since 2026-12-25, Nikki: "show recently closed (last 30 days) in the
  Listing Photos picker across the board for MH Send and for Marketing
  Templates"; MH Send's picker asks the site's feed for the same 30).** A
  "Choose a listing" box above a Listing Photos tab (General Social, Market
  Post, Market Snapshot) says "(Sold)" or "(Leased)" after a closed one.
  Allison Decent's Brett Trl closed in the MLS the morning she wanted its
  Just Sold post, and the dropdown (live statuses only) had already dropped
  it. `social_live_sql($alias)` in inc/social.php is the one definition of
  what the Templates tools offer: in the feed and Active / Active Under
  Contract / Pending / Coming Soon, OR closed (Closed, Sold, Leased) with a
  `closed` row in hs_listing_changes, or a close_date, within
  `SOCIAL_CLOSED_DAYS` (30, the same as the admin tools' PLAN_CLOSED_DAYS; the
  Hot Sheet's own sold window is 14). Used by
  `social_listings()` (Instagram and flyer, portal and admin) and the admin
  picker's counts. The hs_listing_state table MUST be aliased in that SQL:
  hs_listing_changes has market and listing_key too, so an unqualified name
  inside the EXISTS matches every listing. Each listing carries `closed`;
  the dropdowns group them last under "Just Closed" and say "Sold" /
  "Leased" (`social_status_words()`, which flyer_status_words() now calls),
  the Instagram label defaults to Just Sold and the flyer banner to Sold,
  and `price_text` is blank (the list price is no longer the figure; the
  sold price is the agent's to type or not, as with rentals). My Profile's
  and the agent page's Current Listings are unchanged: live only.
- Uploads (**since 2026-12-22 they are the Content Library's photos, kept
  per ACCOUNT under CREATIVES_DIR/library/: see Content Library; the rest of
  this note is how it was**): CREATIVES_DIR/social/users/<users.id>/uploads/<hex>.jpg (2000 px)
  + -thumb.jpg (400), EXIF rotation applied, JPG/PNG/WEBP up to 20 MB
  (`social_store_upload()`). **Keyed by the signed-in PERSON since
  2026-10-18**, not the portal account: keyed by account, an admin
  previewing an agent uploaded into that agent's folder and the agent saw
  the admin's photos as "Yours" (Nikki's two test photos on Jonathan's
  portal; moved to users/2/). Served only to that person by
  portal/social_asset.php; the photo grid shows "Listing photos", or the
  stock library under one heading per region (the `group` each stock photo
  carries in social_photos.php), first and the person's own under "Your photos" last, beside
  the upload box, each own tile with an x that removes it
  (portal/social_delete.php, `social_delete_upload()`, owner only; kept
  exports untouched); the EXPORT reads the file from disk
  (`social_render($p, null, true)` writes file://), because Chromium has no
  portal session.
- Photos come from the site: `api/listings.php?scope=photos` and img.php
  (PUBLIC_SITE_URL). Fonts are self-hosted in assets/fonts/mh (variable
  woff2); the preview loads them by URL, the EXPORT embeds them as data
  URIs (`social_render($p, null, true)`), because a file:// page fetching
  fonts over https hits cross-origin rules and fell back to Liberation on
  the real download path (2026-10-12).
- Export runs as www-data under the system temp dir, one at a time (flock;
  the box has under 1 GB), 60 s cap; a copy of every PNG is kept in
  CREATIVES_DIR/social/<intake id>/. Failures log `social_export:` lines.
- `.sp-form [hidden] { display: none !important }` in social.css: portal.css
  gives the fields a display value that beat the hidden attribute, so the
  Open House date showed on every template (found 2026-10-12).
- **Open to every portal login since 2026-10-12** (Nikki, after her review):
  nav entry "Instagram Posts" in `portal_header()`, a home card on
  portal/index.php, `SOCIAL_BETA_EMAILS` (inc/config.php) empty. Setting the
  constant hides it again (plain 404 from `social_gate()`; remove the nav
  entry and card too). Nikki's own login has no linked account, so she opens
  it as `/portal/social.php?preview=30`. No Instagram posting, ever (Nikki):
  the agent uploads the PNG.

### Listing Flyer (portal/flyer.php, 2026-10-13)

A printed Letter-size PDF of one of the agent's listings, after the
InDesign display template in "Listings Display Flyer" (Nikki's Documents):
headline, address, price, a beds / baths / sq ft box, optional notes, up to
six photos in the order picked (hero, then two across, then three; fewer
photos = fewer rows, the grid stretches), footer with the logo, name,
phone, monthaus.com, email and a QR code. Under the figures box an optional
coloured BANNER (`flyer_banners()`: Just Listed, Price Improvement,
Pending, Under Contract, Long Term Rental, Short Term Rental, Open House,
Sold, each with a preset colour from `flyer_banner_colors()`; or the
agent's own words in one of those colours; `flyer_default_banner()` picks
Pending / Under Contract / Long Term Rental from the listing). The headline
starts as a phrase from the opening of the public remarks
(`social_headline_from_remarks()`: first sentence minus lead-ins, cut at
the last clause break before 52 characters; the site's photos scope
carries `remarks` since 2026-10-13, kept in the session beside the photo
list) and shrinks to stay on one line; the address and price are large
(`$fit()` in flyer_render.php sizes both to the column). **Nav (Nikki,
2026-10-13, regrouped 2026-10-15):** My Tools > Templates is
`portal/templates.php`, a landing in two groups, Instagram Templates
(portal/social.php) and Print Templates (portal/flyer.php: the flyer is
not an Instagram thing, so the tool-to-tool switch is gone); each tool
page links back with `.tp-back`; both pass 'social' as the active key.
**The three "coming soon" lines were removed for go-live (2026-10-19;
Nikki has not decided whether they come back).** They were: `<p
class="pt-soon">More templates coming soon.</p>` directly above the
`.pt-h1` in portal/templates.php and portal/social.php (the `.pt-soon`
style is still in portal.css, flyer.php and market_post.php use it), and
"More coming soon." at the end of the Templates card's `.pt-card-sub` on
portal/index.php. Each comes back in one edit.
- `inc/flyer_render.php` (standalone layout at 612 x 792 pt, Jost) and
  `inc/flyer.php` (rules, QR, PDF export) sit on the Instagram tool's data
  layer: `social_listings()` (now with `url`), `social_photos()`,
  uploads, `social_gate()`, the same endpoints for photos and uploads.
  ONE render path, as for the posts: preview iframe and PDF from the same
  HTML; `flyer_render($p, null, true)` embeds fonts and reads uploads from
  disk.
- PDF: Chromium `--print-to-pdf` (page size from `@page`), same temp dir
  and lock as the Instagram export (`flyer_export_pdf()`); a copy of each
  PDF is kept beside the PNGs in CREATIVES_DIR/social/<intake id>/.
  Photos (Nikki, 2026-11-17, after an agent's flyer printed soft): every
  board photo is asked for at 2048, which the site's img.php now hands over
  as the board's own file, not saved a second time. The boards send small
  files (Vail 1500 px, about 200 dpi on the hero), so the Photos step tells
  agents to add the photographer's originals (`.fl-tip` in flyer_body.php).
  An upload is kept three times by `social_store_upload()`: `<id>-print.jpg`
  (`SOCIAL_UPLOAD_PRINT_PX` = 3300 on the long side, a Letter page at 300
  dpi, quality 95, never enlarged), `<id>.jpg` at 2000 px for the previews
  and the Instagram exports, and the 400 px thumbnail. The flyer's PDF reads
  the print copy (`social_upload_print_file()`, which gives the screen copy
  for an upload from before that day). Anything else that goes on paper
  should read the print copy too.
  The Photos step (same day): the print note is a box ABOVE the "Photos"
  heading (`.fl-tip`), and the two sources are tabs, "MLS photos" and
  "Upload your own" (`.fl-tab`, `showTab()`), each showing how many of its
  photos are on the flyer; the six picks may mix both. A new upload takes
  the place of the first MLS photo still on the flyer (the big one first),
  so uploading the originals swaps the MLS photos out; several files can be
  dropped at once. A listing with no feed photos opens on the upload tab.
- **Two templates in the one tool (Nikki, 2026-11-17):** the Display Flyer
  above, and the BROCHURE, "less for window display and more as a
  one-pager": the same header and footer, three photos (the big one with
  two stacked beside it) and the listing's full description in two columns.
  The form's Template tabs set the hidden `layout` field (`display` |
  `brochure`); `?layout=brochure` opens on the brochure, which is how the
  "One-Page Brochure" card on both Templates pages links to it (Nikki named the card and the tab, 2026-11-18).
  `flyer_photo_max()` is six or three. The brochure has its own
  `description` field (the display flyer keeps `notes`), which starts as the
  listing's remarks: social_photos.php sends `remarks`, kept whole in the
  session (4,000 characters), cut at a sentence end when longer than
  `FLYER_DESC_MAX` (3,000). In flyer_render.php the photos give way to the
  description (`.bphotos` flexes, 170 pt at least) and the type steps down
  from 10.5 to 8.5 pt with its length, so 3,000 characters still fit;
  a change to either number means rendering the longest case again. The
  PDF is named `...-brochure-<date>.pdf`.
- **A third template, the Two-Page Brochure (Nikki, 2026-12-11: "front and
  back"):** `layout` = `twopage` (`flyer_layout()` is the one list of
  layouts), two Letter pages in one PDF, `...-two-page-brochure-<date>.pdf`.
  Front: the header, the big photo with two under it, the footer. Back: the
  address and price on one line, up to four more photos, the description in
  two columns, the footer again (either side stands alone). Seven photos
  (`flyer_photo_max()`): the first three in front, the rest behind. In
  flyer_render.php every page is a `.page` box of 612 x 792 pt (the
  one-page layouts are one box); the preview stacks two with an 18 pt gap
  (`body.screen`) and the form's frame is made two pages tall (`pages()` in
  flyer_body.php). The back's type steps from 11 to 9 pt and its four
  photos give way at 2,400 characters: every photo count was measured at
  1,500 to 3,000 characters with nothing cut off; a change to those numbers
  means measuring again. **Margins: half an inch of white on every page of
  every layout** (Nikki, 2026-12-12: no trimming, room for a spiral
  binding); no photo runs to the edge. A multi-page brochure builder (page
  designs, saved drafts) followed the next day: the next bullet.
- **Multi-Page Brochure (Nikki, 2026-12-12, after her 12 Elkstone
  brochure; portal/brochure.php, inc/brochure.php, inc/brochure_body.php,
  inc/brochure_render.php, assets/css/brochure.css):** a LANDSCAPE Letter
  PDF built from pages, up to 16. Nine fixed page designs
  (`brochure_designs()`: Cover, Introduction, Full-Page Photo, Photo with
  Text, Two Photos, Three Photos, Four Photos, Details, Closing Page), each with its own photo boxes
  and text boxes; the agent adds pages, picks a design for each, moves and
  removes them. A listing starts with a seven-page brochure made from its
  first photos and its description. The form posts the whole thing as one
  JSON text (`doc`), cleaned by `brochure_pages()`; photos are checked as
  the flyer's are. The same half-inch white margin on every page (her
  word: landscape like her example, but framed, no trimming). Branding:
  the white logo on the cover, the logo, the agent and the QR code on the
  closing page, a thin text footer (the firm, the agent) on the pages
  between. The pages are a row of tabs (number and design, then Add a
  page) with ONE page open at a time (her word, 2026-12-12: no long
  scroll); the preview shows that page; a photo box opens a chooser (MLS
  photos / Upload your own). **Every photo has Adjust** (her word,
  2026-12-12: "zoom and drag to move"): the photo in a box of the shape it
  has on the page (measured in the preview by the box's `data-ph`), drag
  to move, a slider to zoom; kept in the doc as the page's `crop` ([x, y,
  zoom] per photo, x and y 0 to 100, zoom 1 to 3) and drawn by the renderer
  as object-position plus a scale about the same point, the one rule the
  Adjust box also uses. **Every photo but the cover's has an optional
  caption** (her word, 2026-12-12): a design's `caps` names the text key
  per photo box, the form draws that box under the photo, the renderer
  draws it small in the photo's lower corner. An eighth design, Three
  Photos (a large one over two). Photo with Text with nothing typed shows
  a pale hint in the preview only; its PDF gives the second photo the row,
  so nothing prints empty. **The Details page writes its own lists from
  the listing** (her word, 2026-12-12: "use the Anthropic API to read the
  Listing details and description"): `portal/brochure_details.php` →
  `inc/brochure_ai.php`, ONE Claude API request (the key, SDK, model and
  listing facts are inc/video_ai.php's) returns up to four headed lists. It
  runs by itself the first time a Details page is opened with its lists
  empty (the page then carries `ai: 1`), and from Write from the listing,
  which asks before replacing typed text. `BROCHURE_AI_DAILY` (30) requests
  a person a day, counted in `social/users/{id}/brochure_ai.json`. Its
  house voice and Fair Housing rules repeat MH Send's inc/ai.php, as
  inc/video_ai.php's do: a change is made in all three. The closing
  page's price sits under the address.
  **Saved as a Saved Design** (inc/designs.php, tool `brochure`; no table):
  Save on the page, then Open, Duplicate, Rename, Delete on the Templates
  page. It has no admin copy: Digital + Print links to the portal page seen
  as the agent. A new page design is added in `brochure_designs()` and the
  renderer's switch; the form draws its boxes from that list by itself.
  Not built: a person's own logo, drawing on a photo (her example's
  outlined aerial is an image the agent uploads).
- **Admins make print pieces as themselves** (Nikki, 2026-12-16): every
  Print card on digital_print.php opens an ADMIN page, never the agent's
  portal in preview: template_flyer.php (the three flyers) and
  template_brochure.php (Multi-Page Brochure; `?kind=leave` the
  Leave-Behind), each the portal's own form in the admin frame for the agent
  in the picker. Save works there as on the portal; a Saved Design records
  the account it was made for (`agent`, design_write()), and
  digital_print.php lists the admin's own saved flyers, brochures and
  leave-behinds under Saved (Open for that agent, Delete). A new print
  template needs its admin page too.
- **A design an admin makes for an agent is the agent's too** (Nikki,
  2026-12-17): it stays ONE file, in the admin's folder, and the agent it
  was made for (`agent`) lists, opens, saves over, renames and deletes it
  there (inc/designs.php: `design_file()` finds it, `design_admin_dirs()` =
  the folders of the users whose role is admin or super_admin). Both see the
  same design; a Duplicate is the agent's own. The uploads it shows are
  hard-linked into the reader's own uploads on first read
  (`design_bring_uploads()`), both ways, since an upload is only served
  from the reader's own folder. A design with no `agent` recorded is
  shared with nobody.
- **An uploaded photo may be 30 MB** (Nikki, 2026-12-16; was 20):
  `SOCIAL_UPLOAD_MAX_MB` in inc/social.php, the one uploader of every
  template, print and social, agents and admins (portal/social_upload.php).
  The server's php.ini stops a file at 25M and a request at 30M, so
  `.htaccess` lifts both for that one file name (`<Files
  "social_upload.php">`, 32M and 36M): raising the limit again means both
  places. A photo over 100 megapixels is refused before it is opened
  (`SOCIAL_UPLOAD_MAX_PX`); GD's memory is outside PHP's memory_limit and a
  60 megapixel file takes about half a GB while it is turned.
- **Listing Leave-Behind (Nikki, 2026-12-14, an agent's request;
  portal/leave_behind.php):** a two-sided LANDSCAPE Letter sheet, the same
  white margin. It is the Multi-Page Brochure's form with two fixed pages
  (`$br_kind = 'leave'` in inc/brochure_body.php: tabs Front and Back, no
  Add a page, no design choice, no moving or removing) and shares its
  preview, export and Details writer. Front = the Cover design. Back = the
  `back` design (`'only' => 'leave'`, so the Multi-Page Brochure does not
  offer it): the heading, the description beside up to four lists, up to
  three photos, then the Closing page's strip (`$bar` in the renderer,
  shared with `closing`). With no photo picked the text has their room;
  with no lists the description runs in two columns. The description starts
  as the listing's whole description; its type steps down from 10 pt to
  8.5 pt by length (`BROCHURE_BACK_ROOM`, measured) and past that it is cut
  off, which the form says under the box (it measures the preview).
  **Shorten the description** (portal/brochure_shorten.php →
  `brochure_ai_shorten()`): one Claude API request, the same daily count as
  the Details writer, with Put it back. The PDF is
  `...-leave-behind-<date>.pdf` (pages are exactly cover + back). Saved as
  its own Saved Design tool, `leave`. The Back page's description is
  the portal's usual editor (Quill, the one on the profile's bio; Nikki,
  2026-12-16: "a classic wysiwyg editor", no controls of our own): bold,
  italic, underline, size, clear formatting. It is stored as text with
  `<b> <i> <u> <small> <big> <huge>` written in it and nothing else
  (`richIn()` / `richOut()` / `mountRich()` in the form, `brochure_rich()`
  in the renderer, which escapes everything and lets only those tags back;
  counts and the shortener use the text without them, and a shortened text
  comes back plain). **A new print template gets a card
  in THREE lists:** portal/templates.php (`$tp_print`),
  inc/templates_cards.php and the admins' digital_print.php (Print).
- QR: `qrencode` (Debian package, installed 2026-10-13 with Nikki's OK) as
  inline SVG, level H, the triangle mark over the centre
  (assets/images/triangle_mark-black.svg). Choices (`flyer_qr_options()`;
  Nikki, 2026-11-18): the listing's page on the site (hs_listing_state.url,
  default), "My profile page" (`qr_profile_url()` of the account's slug),
  each of the account's active dynamic codes (qr_codes → qr_public_url()),
  "Other" (an address typed in the `qr_url` field, https:// added when no
  scheme is typed, then held to the dynamic codes' rule `qr_dest_error()`
  by `flyer_qr_custom_url()`; an address that fails gives no code), or none.
- Everything posted is checked in `flyer_post_from_request()`: the
  account's listing, photos from the site's list for it or the account's
  uploads (six at most), the QR choice from `flyer_qr_options()`, lengths.

### Elevation Planner (portal/elevation.php, 2026-10-17)

The broker business-planning tool, built into the portal from the standalone
pages JB had made as Claude artifacts (`/Users/nikkiduck/Mont Haus
Master/elevation-plan-project`, whose CLAUDE.md holds the formulas and the
expected figures: the example plan gives $902,041 commission, 10 closings,
350 conversations, 7.3 a week; the example lead sources 324 conversations,
$12,096, $37 each). Nikki, 2026-10-17: both tools in ONE page, one saved
plan holds both, agent only (plus admin preview), Jost throughout with
Cormorant on the headings only, a Letter PDF with no headshot or contact
block (a personal tool). The website's static demo at /elevation-plan/ was
retired the same day and 301s here.
- Three tabs: Planner (part one: a take-home goal worked back to
  commission, closings, sales volume and weekly conversations, quarters,
  focus markets, three prompts), Lead Sources (part two: a typical month of
  outreach per source, software, pace against part one's target, which the
  "Use the target from my Planner" button copies across) and Saved Plans.
  Every number and every summary comes from `assets/js/elevation.js`
  (`MHElevation.calc`, `.compute`, `.planTarget`, the plain-text and the
  drawn summaries, `renderDocument`); `assets/js/elevation-page.js` drives
  the page; `assets/css/elevation.css` (scoped `.ev-*`, portal tokens) and
  `assets/css/elevation-print.css` (the sheet). Keep `calc` and `compute`
  as they are: the figures above are the test.
- Saving: `elevation_plans` (sql/elevation_plans_v1.sql), per PERSON
  (`elevation_owner()` = the account id, never a team), two kinds: ONE
  `working` row rewritten 0.9 s after each change (POST
  portal/elevation_save.php action=working; `navigator.sendBeacon` on the
  way out), and `saved` snapshots from "Save this plan" (a `<dialog>` asks
  the name; default "Elevation Plan, Oct 17, 2026"), which Saved Plans
  opens (two-click, it replaces the working plan), prints, renames or
  deletes. `inc/elevation.php` cleans everything posted
  (`elevation_clean_plan()` / `elevation_clean_leads()`: shape, lengths,
  counts, numbers from 0 up) before it is stored, and every read binds the
  owner, so anyone else's id is simply not found. The browser's
  localStorage (`mh-elevation-v1`) mirrors the state: it is what the page
  uses before the migration has run (`elevation_ready()` false: the page
  says so and the endpoint refuses), when a save fails, and on a first
  visit it is moved into the account. An admin preview can look but not
  save (the endpoint answers 403; the page says so).
- Print and PDF: `elevation_render()` in inc/elevation.php is ONE render
  path, a self-contained Letter document (header with the horizontal logo,
  the plan's name, the agent and the date; part one, then part two; the
  figures drawn by `MHElevation.renderDocument()` from the row's two JSON
  states). portal/elevation_print.php shows it in the browser with Print
  and Download PDF; portal/elevation_pdf.php prints it with the flyer's
  Chromium call (`flyer_export_pdf()`, fonts and logo inlined as data URIs
  because Chromium opens a file with no session) and downloads
  `Elevation-Plan-{slug}-{date}.pdf`; `?id=working` or a saved id. No
  forced page break between the parts (it left a near-empty page when the
  prompts ran over); headings keep their first block.
- Tests: `tests/render_portal.php` (the plans fixtures: Jackson's working
  and saved rows, Kim's, and the save, rename, delete, print and PDF
  refusals), run on a server like the other harnesses.

### Market Report and Market Snapshot posts (2026-10-18)

**Public pages on monthaus.com (2026-11-12, Nikki: "every location has a
webpage that lives at monthaus.com/market-reports/{month}/{location}").**
The site draws them; every figure, tile, slug and credit line is built here.
`inc/market_page.php` (pure): `market_page_places()` issues each place's
public slug (a town's Communities key, a county's name with `-county`,
`denver-metro`: never derive them anywhere else), `market_page_month()`
returns a month's page model for every place (sections of tiles per property
type, a summary row, the month by month series, credits).
`api/market_reports.php` serves it (`?index=1`, `?m=YYYY-MM`; Bearer
ROSTER_FEED_TOKEN, the token the site already holds, or SEND_ROSTER_TOKEN,
send.monthaus.com's: since 2026-11-13 the Market Report block in its Client
Emails draws from this same answer, send inc/market.php, so a tile's label
is also what that block's figure picker stores). Rules: under
`MARKET_PAGE_THIN` (5) closed sales the sales tiles lead with year to date;
`MARKET_PUBLIC_SOURCES` says which sources are public (all four: Anyprop
cleared the feed-derived figures, Nikki 2026-11-12), and a figure we compile
from the feed carries the notice the boards require (source MLS and period;
MLS Grid's wording for REcolorado). A change to a tile's wording or to a
place is made here and reaches the site and Send within the hour. **Renaming
a tile's label un-picks that figure in every saved email that chose it**
(the block then shows its defaults), so treat the labels as keys. Each
section also carries `ytd` (2026-11-13, Nikki: year-to-date figures to pick
in that block, wanted on the Instagram snapshot too, not built there): the
year to date as tiles of its own, same labels, tag "Year to date", change
against last year's YTD; empty for a thin section, whose tiles are the year
to date already. The site ignores it; every value equals the "YTD ..." a
month tile prints in its small line. The Instagram Market Snapshot got its
own year-to-date rows the same day (catalog keys ending `_ytd`,
`market_pool_ytd()` in inc/market_data.php; drawn only when picked; labels
lead with "YTD" and stay under about 19 capitals):
docs/HANDOFF-market-report.md > The cards. Rules check and
plan: site docs/HANDOFF-public-market-reports.md.

**PDF flyer for a client (2026-11-08, Nikki: "so agents can download and
share with a client").** `portal/market_flyer.php?market=&pt=SF|TC&m=` prints
one US Letter page for the market tab and property type the report shows:
the county tile blocks (the eight figures of the web section, each against
the same month last year, the year-to-date figure under it), the metro
figures for Denver and Colorado Springs, then, as far as the page has room
(a size budget in `market_flyer_model()`), the Aspen Glenwood town table,
our own feed's town table (biggest towns first, trimmed to what fits), and
the other property type's counties; the footer carries the agent's square
face crop, name, phone and email and the boards' credit lines as one block
of running text. **A flyer always carries an agent (Nikki, 2026-11-09):**
an admin with no agent profile gets Jonathan Boxer's lines
(`MARKET_FLYER_FALLBACK_EMAIL` in portal/market_flyer.php, the active
intake with that email). Her markup the same day: the eyebrow is "Market
Report · October 2026" and the property type(s) sit under the title where
the MLS and region line was; a block about the flyer's own place is headed
by its property type ("Single-family homes", "All residential · 11
counties"), any other block keeps its place as the heading with the type
beside it; no block names its MLS or feed (the footer does); the "Fewer
than ten sales" line is gone. Layout and model:
`inc/market_flyer_render.php` (standalone, like the listing flyer's);
Chromium through `flyer_export_pdf()`. The button sits beside "Snapshot post for this market" with a "Flyer
for" picker: the whole market, or one place in it (the cards' list,
`market_boot()`'s `places`; Nikki, 2026-11-08: "I'm not able to do just
an Aspen flyer?"). A place flyer shows both property types of the place
(the chosen one first; a town whose PDF is not out yet comes from our
feed), then the county it sits in (the county card's `place` names its
towns) and the market's other counties while there is room. market-report.js
keeps market, place, property type and month current. **Live for agents
since 2026-11-09** (Nikki approved the style after her markup and a larger
logo): `MARKET_FLYER_LIVE` in inc/market.php; false hides the button on
portal/market.php (no flyer URL) and makes the endpoint turn agents away,
which is how it ran admin-only on 2026-11-08. `&html=1` shows an admin the HTML in the
browser.

**The month refreshes itself (2026-11-05, Nikki: "we need to make this
automatic each month").** `cron/refresh_market_data.php` runs every morning
from the 5th to the 25th (15:10 UTC): CAR's sortable tables and 12 county
PDFs (pdftotext; poppler-utils installed 2026-11-05), the 8 Aspen Glenwood
town PDFs, REcolorado's post (found through its WordPress search API, read
clause by clause; a figure it does not state stays null) and PPAR's
headline. Nothing is published until every county's sold, new listings,
median and inventory, and their changes, match CAR's tables; the month
then lands in `/var/log/mh-marketing/market_data/<YYYY-MM>/`, which
`inc/market_data.php` reads before `inc/market_data/` (the repo keeps the
hand-made 2026-09 as the seed), and `MARKET_REPORT_EMAILS` (JB and Nikki)
hear what moved and what is still to come. CAR not posted = wait quietly
(one email from the 15th); a late town PDF or post is filled in on a later
day. Proven by rebuilding September from the live sources: identical to the
hand-made files. The by-hand procedure stays in
docs/HANDOFF-market-report.md for the record; `--month`, `--from`,
`--dry-run`, `--out` are there for a hand run.

The Monthly Market Report of the Colorado markets Mont Haus serves (JB
owns it) and the Market Snapshot social cards, built into the portal from
Nikki's Claude artifacts (`/Users/nikkiduck/Mont Haus Master/mont-haus-market-report`,
whose CLAUDE.md holds the sources, the exact credit lines, the hard rules
and the monthly refresh procedure). Plan and mechanics:
`docs/HANDOFF-market-report.md`. Nikki, 2026-10-18: on both the admin and
the agent portals, under Tools for agents, in the portal's look, the cards
a feature of the Instagram template area "dressed up a little".
- **Where:** My Tools > Market Report (`portal/market.php`) and My Tools >
  Templates > Instagram Templates > Market Snapshot (`portal/market_post.php`)
  for agents; `market_report.php` (a button on the Agent Roster header) and
  `market_snapshot.php` for admins whose login has no linked account
  (Nikki). Both sides draw the same bodies (`inc/market_report_body.php`,
  `inc/market_post_body.php`). A home card and a Templates card link them.
- **A place's full report (2026-12-20):** the market's "Report for" box
  (and a row of either town table) opens one county or town's full report
  in the page: what monthaus.com/market-reports/{month}/{place} shows,
  from the same models (`market_page_boot()` in inc/market_page.php, put
  in the page as `pages`; `drawPlace()` in market-report.js), with a link
  to the public page. The same box chooses the place of the PDF flyer and
  of the snapshot post. A change to a tile is made in inc/market_page.php.
  Deployed 2026-12-20 (her OK), admin side and agent portal.
- **The card's type since 2026-10-19 is Nikki's InDesign pass** (her
  market-snapshot-story.pdf, sizes read from the PDF): eyebrow 41, title
  105, month line 50 regular, median label 36, median 162, change 46 in
  the text colour with no arrow, rows 100 / 38 gold small caps / 46,
  hairlines between the rows only, a near-flat 90 % shade over the photo,
  the story starting 150 px lower than the post. The same card exported as
  editable IDML lives in Documents > Weber Boxer Group > Mont Haus > Market
  Snapshot InDesign (a hand-built package; Adobe's PDF-to-INDD tools fail).
- **The data is files, not tables:** `inc/market_data/<YYYY-MM>/` with
  `meta.json`, `boards.json`, `county.json`, `county_trend.json`,
  `towns.json`, `front_range.json` (the artifact's files, `_sep` dropped
  from three names, field names untouched: the JavaScript and the card
  model read them by name; **Routt County is its own boards.json row,
  market `routt`, split from the artifact's `altitude` row and renamed in
  county.json and county_trend.json**: Nikki, 2026-10-18, Summit and
  Steamboat apart as on the site; the tab names follow the site's
  Communities). The newest folder is the report; `?m=YYYY-MM`
  an older one (a Month picker appears with two or more). **A monthly
  refresh is a new folder, deployed and committed; no SQL.** September 2026
  is on file (exported 2026-10-18).
- `inc/market_data.php` (loading, the words for months and numbers,
  `market_card_model()`) and `inc/market_card_render.php`
  (`market_card_render()`, the card as HTML) run without a database;
  `inc/market.php` adds the portal parts: `market_gate()` (any portal
  login, or an admin without an account; the endpoints hold no account
  data), the checked options, the stock backdrop, `market_card_html()`.
- **The report** (`assets/js/market-report.js`, `assets/css/market.css`,
  scoped `.mr-*` with its own tokens so it sits under either header) is
  the artifact's page: tabs per market (the hash, `#aspen`), the overview
  table, the metro panels, county tiles, 24-month charts and the Aspen
  town table. The charts are plain SVG (no d3, no CDN). The month words
  come from the data (`market_boot()`), never hard-coded.
- **The cards:** ONE render path, as for the Instagram posts: the preview
  iframe and the PNG (`portal/market_render.php`, `portal/market_export.php`,
  through `social_export_png()` at 1080 x 1350 or 1080 x 1920) come from
  the same HTML; never draw the card in JavaScript. The look is the
  Instagram templates' (Cormorant on the title and figures, Jost labels,
  gold rule and small caps, dark ink or cream light, the ghosted triangle
  or M mark, the vertical-stack logo upper right or lower left) and an
  optional stock photo under a shade (`social_stock()`, the tiles under a
  heading per region since 2026-10-19, None first; the place's
  suggested photo is preselected when it is on the server), or one of the
  person's OWN photos (Nikki, 2026-10-19: the same uploads as the Instagram
  tool, under "Your photos" with the same drop box and x; the endpoints
  are social_upload.php and social_delete.php unchanged; a backdrop of
  `upload:<id>` is accepted by `market_card_options_from_request()` only
  when the portal context owns the file, so market_render.php and
  market_export.php now pass `$ctx` through, and the export hands Chromium
  the file:// path). **Since 2026-12-01 the Background photo step is the
  Instagram tool's tabs, on both sides** (Nikki: "We need the ability to
  upload our own photo for the market stats background. Only getting Stock
  Library right now. Agent and Admin"): Upload Your Own, shown first (the
  Choose a Photo box, then Your photos), and Stock Library (the folded
  areas), with None as a pill beside the step's name; one radio group
  across all three. The drop box used to sit under the folded library where
  nobody found it, and the admin page had none: market_snapshot.php now
  takes the admin's own social context (`social_context()` with
  `?preview=admin`, as the plan tools do, so the photos are the same ones)
  and calls the render, export, upload and delete endpoints with
  `?preview=admin`, which `market_gate()` answers with that context. An
  admin's downloads are kept in social/admin-{user id}/ like the plan
  tools'. **No year-to-date switch (Nikki, 2026-10-19):** a town
  with under ten sales in the month used to flip the card to YTD figures,
  whose longer labels wrapped and pushed the third row off the card
  (Snowmass Village, September 2026); now every card shows the month's own
  figures however few, and the county card is the steadier number. `$thin`
  is pinned false in `market_card_model()` and `market_feed_pool()`; the
  YTD pools and `market_thin()` remain for the report. The first
  version had three layouts (hero, metro, list of two or three
  counties). **Redrawn the same evening (Nikki): one PLACE per card**,
  every county, every Aspen Glenwood town and Denver Metro (21 cards,
  `market_card_defs()`, a Location dropdown grouped by board; the county
  is the title with the site's Communities towns under it, Routt County
  over Steamboat Springs; the background photo is picked from thumbnails
  with the location under each), the median large
  and three rows under it (closed sales, days on market, homes for sale;
  months of supply stays in the report: Nikki, "keep it simple"), the
  words big enough for a phone; no second-type line and NO
  source block on the card (Nikki: removed entirely; the credit stays in
  the report and in the model's unused `credit`); the photo brighter and
  the watermark fainter. The artifact's other rules hold: a thin place
  (under 10 sales in the month) shows year to date, changes are
  recomputed with one decimal and a trailing .0 dropped, no em dashes.
  Every card was measured inside the post's height budget on 2026-10-18
  (the budget is in market_card_render.php's header; re-measure after a
  size change). **2026-10-19 (Nikki):** the title is the ONE location name
  (the town names beneath it are gone; `place` stays on the defs, undrawn),
  the month-and-type line is 50 px (was 40), all 84 re-measured. Price per
  sq ft is not in CAR's reports, so the 21 CAR cards take it from our own
  feed (the site's market_stats API publishes county rows since 2026-10-19;
  `market_feed_counties()`, `market_feed_place_for_card()`,
  `market_feed_ppsf_stat()` in inc/market_feed.php; the board with the most
  sales in the county this year); the feed towns had it already. 17 more stock photos (57 now; the Mtn Photos
  folder's Glenwood Springs shot is Editorial Use Only and stays out), with
  suggested backdrops for El Paso and Teller and closer ones for several
  places.
- `tests/render_market_sample.php` renders every card, the report and the
  builder from the data files alone into `tests/market-preview/`
  (git-ignored); serve the project folder to look at them. It prints the
  card figures to check against the artifact's CLAUDE.md, section 10
  (they matched on 2026-10-18). Walked at 1200 px and 375 px that day. Not
  covered by `tests/render_portal.php`.
- Kept on purpose: a market page's headline names the county with the
  most single-family sales that month (Garfield for Aspen), as the
  artifact did; its CLAUDE.md flags it for JB to decide.
- **Town figures from our own feed (late 2026-10-18):** the site's
  `api/market_stats.php` (closings from its ap_sales table, every board,
  since 2025-01-01) is fetched per month by `market_feed()` (inc/market.php)
  and cached in `CREATIVES_DIR/market/`; `inc/market_feed.php` (standalone)
  resolves the Communities towns against it, every town, NO minimum (Nikki:
  Ridgway with two sales is still worth seeing), the board with the most
  sales for the town this year. Each market page ends with a "Town by
  town, from the MLS feed" table, and the towns join the snapshot cards'
  Location list (keys `feed-<town>`; the Roaring Fork towns keep their CAR
  cards). **The agent picks the three rows under the median** (evening:
  `market_stat_catalog()`, eight figures; a location offers what its source
  publishes, defaults closed sales, avg days on market, homes for sale or
  price per sq ft until a month-end inventory snapshot exists, the first
  being 2026-11-01), the type is nothing under 30 px and there is NO logo on
  the card (Nikki: the watermark carries the brand). Caveats shown with the
  figures: IDX data runs under a board's own totals; CREN, elevateMLS and
  REcolorado days on market are on-market to closing. Details:
  docs/HANDOFF-market-report.md.

- **2026-10-20 (Jon Boxer's decision, via Nikki): the big number on the
  Market Snapshot is the AVERAGE sale price**, every card type (CAR's
  `average`, the feed's `average`); the median is a pickable row (catalog key
  `median`; the `average` key is gone). Denver Metro leads with the average
  once front_range.json carries `average` + `average_change_pct` (add at the
  refresh), the median until then. Found the same morning: with the
  2026-10-19 type, every post whose title is 12 characters or fewer (Eagle
  County, Routt County, most feed towns: 60 of 208 cards) ran 8 px past the
  bottom padding, and every post was packed edge to edge (Nikki: "crammed
  to the upper text"). **The post has its own scale since 2026-10-20**
  (`$z(post, story)` in market_card_render.php: eyebrow 34, hero 150,
  change 42, rows 92 / 36 / 42, row padding 22, rows margin 36), which
  leaves about 60 px of air above and below the big figure; the story keeps
  Nikki's InDesign sizes of 2026-10-19 unchanged. All 208 measure inside
  the budget.

### Render harnesses: run them on a server
The stub-mysqli harnesses (`tests/render_*.php`) run pages under `php -n`
so the stub is the only `mysqli`. Homebrew's PHP 8.5 on Nikki's Mac compiles
mysqli in, so they fail there with "Cannot redeclare class mysqli". Run them on
the marketing server: copy the repo to /tmp, `php tests/render_users.php`,
delete the copy. `render_users.php` is also intermittently flaky (a different
single assertion fails now and then, before and after 2026-10-01): a race
between rewriting scenario.json and the next request; rerun before chasing it.


### Templates on the admin side (2026-10-21)

Nikki asked for the portal's Templates area on the admin side with an agent
dropdown, so an admin makes an agent's post or flyer without previewing
their portal. `templates.php` (roster button "Templates", next to Market
Report) shows the picker and the three tool cards; `template_social.php`
and `template_flyer.php` take `?agent=<marketing account id>`, set
`$_GET['preview']` to it and call `portal_context()`, exactly what the
roster's eye icon does, so the listing list, photos, render and export act
on that agent through `?preview=` with no new endpoints; `market_snapshot.php`
needs no agent. The picker (`admin_agent_picker()`, `social_agent_choices()`:
every active agent with their live listing count by board id) sits on every
tool page. The page frame is `inc/admin_tool_shell.php` (header, nav, page
title, portal.css tokens for social.css); market_snapshot.php uses it too.
**The tools' forms are shared bodies now:** `inc/social_body.php` and
`inc/flyer_body.php` hold everything from the no-listings check to the end
of the script, included by portal/social.php and portal/flyer.php (the
shells keep the heading, lead and back link) and by the admin pages;
`social_status_words()` and `flyer_status_words()` moved to inc/social.php
and inc/flyer.php. Uploads made from the admin pages are the admin's own
(keyed by users.id), as on a preview. Checked 2026-10-21 by rendering every
page under a simulated admin session on the server (Jonathan's 16 listings
in both dropdowns, 26 agents in the picker).

### Link in Bio (2026-11-12, super admin only)

Nikki: "a linkinbio page for our Instagram account ... the post covers
appear in a grid and I specify where they link to", so a caption can say
"visit our link in bio" for a listing whose agent has no social account.
The page is the WEBSITE's (monthaus.com/linkinbio, site
webroot/linkinbio.php); the list behind it lives here.
- Store: `inc/linkinbio.php`, CREATIVES_DIR/social/linkinbio.json (the
  covers in page order: id, url, title, source plan | manual, week + slot
  for a plan post, v) and one 600 px JPEG per cover in
  CREATIVES_DIR/social/linkinbio/. No table. A cover is a COPY of the
  post: changing or resetting the post leaves it until Remake cover.
- `social_linkinbio.php` (Social Media > Link in Bio): Add this post (from
  a saved Weekly Plans POST piece's "Link in bio ›" button, ?week=&slot=;
  the cover is the post's first picture, made like Download; the
  destination is prefilled by `bio_plan_dest()`: a Property piece's
  listing page, a Broker Feature's agent page, an office's /offices, else
  blank), Add one by hand (any picture + address), and the list (words,
  address, order, Remake cover, Remove). Addresses must be https
  (`bio_clean_url()`). The site shows the first `BIO_MAX` (30).
- Stories are never covers (gone in a day): a saved Story piece on the
  week page shows its sticker link with Copy instead.
- To the site: `api/roster.php` sends `bio_feed()` as the feed's
  `linkinbio` key (present = the site replaces its list), each picture
  served by `api/linkinbio_cover.php` (public on purpose, 16-hex ids
  only). Every change on the page calls `mk_site_sync()`, so it is live
  in about a second; the hourly sync is the backstop.
- **From any post or video, and all three tools together (Nikki,
  2026-11-30: "from any post or reel I make, not just from the Weekly
  plan ... They all need to work together").** A cover's `source` is plan,
  `video` (+ the saved video's id: `bio_find_video()`), `post` (a builder's
  post that is in no week) or manual.
  - **A day holds a video:** a Weekly Plans item may carry `video`, a
    pointer to one of the Video tool's saved videos (`plan_item_video()`,
    `plan_video_set()` / `plan_video_clear()`, `plan_video_places()`), on
    any day but Market Stats; it counts as ready and survives a content
    change. It gets there from the week page's Video button
    (`template_video.php?new=1&week=&slot=`: that page then saves through
    `plan_video_save.php`, which files it) or from the Video tool's Add to
    Weekly Plan (`social_plan.php?video=<id>`, PLACING mode: Put it here on
    a day). Its line has Edit video, Link in bio and Reset.
  - **A builder opened on its own** (Create Post version, or from the
    tool's card) has a day picker and Save to the week
    (`inc/plan_admin_extras.php`, `plan_targets()`, posted as
    `plan_target`), starting on the day its video is filed with.
  - **Link in bio** is a button in every builder (`then=bio` to
    plan_save.php: opened from a week, the post is saved first and the
    cover is the week's; on its own, the form is kept in the session as
    `bio_offer` and added as `post`), in each saved video's menu and
    editor header, and on a filed video's line (`?video=<id>`).
  - **A video's cover is a frame of the finished video** (her yes,
    2026-11-30): when Make video is pressed the page saves the video and
    sends the job's id with that save (`saveVideo(true, job)` in
    inc/video_body.php); on the ADMIN side video_saved.php /
    plan_video_save.php call `video_job_bind()`, which leaves `saved.txt`
    in the job's folder; cron/video_job.php, once the video is done, keeps
    the frame at `video_cover_time()` as `saved/{id}.jpg`
    (`video_cover_grab()`, the whole 1080 x 1920 picture;
    `video_saved_cover()` reads it; it goes when the saved video is
    deleted). The agents' side sends the job too and the server ignores it:
    no cover is kept for them. A video not made since then falls back to
    its cover design drawn as a post (`video_property_form()`); she can
    always choose her own picture; Remake cover takes the frame again.
  - **What the agents share:** inc/plan_body.php and inc/video_list.php
    were not changed; the admin pages add their own bar, links and endpoint
    around them. The cover frame is the one change in the shared video
    files (inc/video_body.php, video_saved.php, inc/video.php,
    inc/video_export.php, cron/video_job.php), made with her OK.

### Suggested Captions (admin tools 2026-11-12, agents the same evening)

Nikki, 2026-11-12: a prefilled "Suggested Caption" for the Instagram listing
posts, in the admin tools first, then "make it live to agents" the same day:
the agents' Listing Post/Story (inc/social_body.php, not General Social) has
a step 5, Suggested Caption, for each of THEIR listings: the same caption
(`caption_for()`, so Nikki's saved one when there is one), editable in the
box, a Copy Caption button, hidden on Story, never sent with the form.
Agents save nothing: saving is the admin pages' alone. social_listings()
selects list_agent_mls_id / colist_agent_mls_id for the tags. One caption
per listing, keyed "market|listing_key": `inc/captions.php` (the shape, from
her 633 W Main St sample, is in its header). `caption_for()` returns what she
saved (CREATIVES_DIR/social/captions.json, one JSON file, no table), else the
hand-written first draft of 2026-11-12 (`inc/caption_drafts.json`, 43 live
Mont Haus listings, with `notes` on what to check), else `caption_build()`
from the feed, the site's description (photos scope) and the Instagram
handles on the profiles; a built caption's headline is the short address
until someone writes the catchy name. Headline: "Featured Listing: <name>"
for a sale, "Now Booking: <name>" for a rental. Tags: our agents on the
listing through agent_mls_ids (a team id tags every member, never an outside
co-list agent); no Instagram on the profile = the name; a Weber Boxer Group
RENTAL tags Jonathan Boxer and not Scott (`CAPTION_TEAM_*`; Sara Perkowski
until she left, 2026-12-20). An archived agent is never tagged. Rentals show no rate.
**Five hashtags, by one rule (Nikki, 2026-11-12: Instagram now limits a
caption to five):** `caption_tags()` makes them from the listing's facts
(town, town + realestate or rental, coloradorealestate or vacationrental,
then for a sale the first two that apply of landforsale, luxuryrealestate
from `CAPTION_LUXURY_FROM`, homeforsale, justlisted while new, skihome in
`CAPTION_SKI_TOWNS`, mountainlife; the list is in its header). `caption_retag()` swaps a
caption's closing hashtag lines for them; `caption_for()` does that on every
read of a draft or a built caption, so the drafts file holds no hashtags and
#justlisted comes and goes with the feed. A SAVED caption is hers as she
left it (the seven saved before the rule, and the week pieces' captions,
were retagged once on 2026-11-12). No #sellersrep, no per-listing tags. The
builder's count line reads "N of 5 hashtags" and turns red past five.
`social_captions.php` (Social Media > Captions) lists every live listing's
caption to edit, save, copy or put back; `caption_save.php` is its endpoint.
The Property tool (inc/plan_body.php) has a Suggested Caption section that
fills from the listing, is never drawn (typing in it starts no preview), and
is what Save to the week keeps as the piece's caption (the week page shows
no caption text, only a Copy caption button per piece). A Story has no
caption: the section is hidden and its box disabled (so nothing is saved
with a story piece) whenever the size is Story.

### Add a logo: its controls (2026-12-22)

Nikki: the tick says "Add a logo" (never "my"), its controls match the
builders' other controls, and on the Market Report post it is one more row of
Look with no rule above it (`.ol-plain`). `ownlogo_controls()` draws them for
every template: Logo (the Content Library's logos as picks on a mid grey, so
a white one shows; Upload another; Remove), Position, the sliders in one soft
panel (`.ol-ranges`, styled in social.css so they are the same on every page,
not only the post builder's), Show in white.

Since 2026-12-23 its rows sit 14px apart (social.css, `.ol-in > .sp-look`), and on the Market Report post
Background photo is its own card, step 4, not the last rows of Look (Nikki: easier to read).

### The photo chooser: four tabs on every template (three 2026-12-16, four 2026-12-23)

Nikki, 2026-12-23: "Anywhere there is a photo chooser whether it is for a
featured photo, a background image, ANYTHING should show: Upload / Listing
Photos / Stock Photos / Content Library", on marketing and MH Send alike.
(2026-12-16 it was three: Listing Photos, Stock Library, Upload Your Own,
"Too much vertical scrolling right now".)

- Every chooser has those four tabs, in that order, with those names, and
  its photos scroll inside their own box. A new template's chooser gets them.
  **Upload** is the upload control alone (her word: "upload control only");
  **Content Library** is the account's library photos (`upload:` ids), which
  is where a photo just uploaded shows. "Stock Photos" is the tab's name
  only, shorter "for spacing and clarity": the Stock Library screens and
  menus keep theirs.
- `assets/js/photo-tabs.js` (`MHPhotoTabs(box, {drop, listing, id, picked,
  empty, start})`, styles `.pt-*` in social.css) sorts the tiles a builder already
  draws into one box by their id (`upload:` = Content Library, `stock:` =
  Stock Photos, a URL = a listing's); on Upload the box is empty and only
  the drop zone shows. Used by the post builder (inc/plan_body.php), Video and
  Digital Ads. The Listing Flyer, Multi-Page Brochure / Leave-Behind
  (`.fl-tabs-4`), Market Report post and the older Instagram tool
  (inc/social_body.php) keep their own panes with the same four names (their
  panes are still keyed own / mls / stock / lib).
- **Left as they are, by her word the same day** ("Leave these all as they
  are"): Listing Feedback's Feature photo (the listing's photos only), the
  Link in Bio cover (a file field), and on MH Send a Listings card's own
  photo and everything in the B2B builder.
- A post with no listing of its own (General, Broker, Location, Branding,
  Market Report) has a "Choose a listing" box on Listing Photos (`photo_from`):
  plan_photos.php `?from=`, the Market Report through portal/social_photos.php
  (agents) or market_snapshot.php `?listing=` (admins). A posted listing photo
  is accepted only when the site listed it for a listing this person was
  offered (`$_SESSION['social_photos']`, re-read from `photo_from`):
  `plan_photo()`, `market_card_options_from_request()`. Video's My Photos
  takes the photos of the listing chosen there for its text.
- The print templates take `stock:` photos (the library's 2048 file) since
  the same day: inc/flyer.php, inc/brochure.php.
- The admin's older General Social (template_general.php,
  inc/social_body.php with `$sp_general`) has Listing Photos since
  2026-12-23: a "Choose a listing" box (`photo_from`; the page answers
  `?listing=` with that listing's tiles), and `social_photo_lent()`
  (inc/social.php) accepts a posted listing photo only for a listing this
  person was offered.
- **Which tab a chooser opens on (Nikki, 2026-12-21).** Social: a Listing
  template on Listing Photos, General / Other on Upload, the Market
  Report on Stock Photos. **Print (flyer, Multi-Page Brochure,
  Leave-Behind): always Upload**, whatever photos are on the page
  (the brochure's chooser then opens on the tab the person last went to in
  that visit: `pickTab`). After that the tab is the person's: it moves only
  when they click one, add a photo (it stays on Upload, which says "Added")
  or choose another listing or kind. A saved social design, and the admin's
  Broker, Location, Branding and Digital Ads, open on the tab of the photo
  in use (an uploaded one: Content Library).
  `MHPhotoTabs` takes it as `start` (a tab or a function; none = the photo
  in use) and never moves because tiles arrived: a builder calls
  `show('upload')` after an upload and `follow()` to go back to the start.
  A new template says which tab it opens on.

### The stock library in a picker: by area, every area shut (2026-11-28)

Nikki: "any time we have the stock photo library in any template or anywhere
on the marketing site, for admin and agents, they are collapsed by default
and organized by area." The areas are `social_stock_grouped()`'s, in
`social_stock_region_order()`. A picker draws one folding header an area
(`.sp-grp`, or `.mp-grp` on the Market Snapshot) and **no area starts open,
not even the one holding a suggested or preselected photo**; an area is open
only because the person opened it or picked a photo in it themselves. Stock
tiles carry `stock: true` (`plan_stock_tiles()`, portal/social_photos.php) so
a picker can tell the library from the listing's photos and the person's
own. Where it is drawn today: inc/social_body.php (Listing Post/Story,
General Social), inc/market_post_body.php (Market Snapshot), inc/video_body.php
(Video, My Photos), inc/plan_body.php (the admin's Property, Broker,
Location and Branding tools and the agents' Listing Post + Set), and
inc/ads_body.php (Digital Ads). A "Suggested for {season}" group on the
Branding tool is a short list of suggestions, not the library, and stays
open. A new picker follows this.

### The Social Media Plan templates (super admin only, 2026-11-02)

Nikki's "Mont Haus Social Media Plan" (a docx; its words are in
`plan_definition()` and docs/HANDOFF-social-plan.md): eight pieces a week,
3 property posts + stories, 1 market stats story, 1 location feature, 1
broker feature, 2 branding stories. Built as a series of admin-only tools
on the Instagram template foundation; nothing of it is on the agent
portal. **Since 2026-11-03 (Nikki: "move the Social Media template section
into its own area ... just for me the super admin") it is its own area:
`social_media.php` (the five cards), reached from a **Social Media** link
in the header (inc/_nav.php, shown to super_admin only; her header
collapses to the menu at 960px instead of 820px for the extra link), and
`plan_gate()` requires super_admin. The roster's Social Plan button and
the Templates page's group are gone; the plan pages' Templates button is
now Social Media, and they mark that link current (`'active' => 'social'`).**

- `social_plan.php`: Weekly Plans (This Week's Plan until 2026-11-03), the
  sample week Monday to Saturday with each day's suggestion and a button
  into its tool with the pick preselected; `?week=YYYY-Www`. **Saved weeks
  (Nikki, 2026-11-03: "go into each day/item, create the post or set,
  change the suggestion, save and return to the weekly plan with the
  updated day/item in place; save this week and plan next week; go back
  into a saved post and have my saved options load; four weeks in
  advance"):** `inc/plan_store.php`, one JSON per ISO week under
  CREATIVES_DIR/social/plans/ (no table: one super admin, eight pieces a
  week; every read and write goes through the store's functions, so a
  table later is a small change). A builder opened from the week page
  carries `?week=&slot=` (`plan_item_context()`); its Save to the week
  button posts the whole form to `plan_save.php` (`plan_form_from_post()`
  keeps every field but the token, the plan fields and the preview-only
  ones; the form must render first), with a Caption textarea saved
  alongside (not drawn) and a one-line summary for the table
  (`plan_item_summary()`). Reopening the slot presets the subject dropdowns
  from the saved form (`plan_preset_from_form()`) and the script restores
  the rest from `SAVED` (`restoreSaved()` in inc/plan_body.php: every
  control, the lines, the set's frames and per-frame logos, the photo, then
  zoom and focus once the tiles have loaded). The week page shows a strip
  of this week and the four ahead (`PLAN_WEEKS_AHEAD`, "n of 8 ready" or
  "Planned ✓"), each saved row with Edit, Download (plan_export.php by
  `plan_week` + `plan_slot`, the listing's photos primed into the session
  first) and Reset, the market slot (the Market Snapshot's own tool) with a
  Done tick, and a footer with Mark this week planned / Reopen and Plan next
  week. **Content per slot (Nikki, 2026-11-09: "change up the weekly
  plan"):** the Content column is a dropdown of the plan's kinds
  (`plan_slot_options()`, the sample week's own marked with an asterisk) plus
  Other with a text box for a piece made outside the tools; the choice is
  stored per week in the JSON's `slots` and `plan_week_slots()` applies it
  everywhere the week is read (the page, plan_save.php, the builders'
  `plan_item_context()`). Changing the kind drops a piece saved under the
  old one (confirm first); the usual kind again removes the record; the nth
  slot of a kind steps that kind's rotation on by n. An Other slot has only
  a Done tick. The property buttons say Post / Story (the story size opens
  with the set ticked; "Story set" until 2026-11-09). **The Market Stats
  row is a list of slides (Nikki, 2026-11-09: "4 story slides, 2 for Aspen
  and 2 for Snowmass Village; next week Basalt and Carbondale"):** one line
  per place and property type with its own Story link
  (market_snapshot.php?market=&ptype=, the tool preselects both) and Done
  tick, x to remove, + Add slide; stored as `slides` in the market item;
  "k of n done" until all are ticked, then Done and the slot counts as
  ready; suggested two places a week from `plan_market_pairs()` anchored
  on 2026-W46 (Aspen + Snowmass Village first). **Branding days are the
  week's own (Nikki, 2026-11-09: "let me choose which days"):** a
  Branding Story bar above the table ticks the days (Monday to Sunday)
  that get a Branding row, Tuesday + Friday by default (`branding_days`
  in the JSON); slot ids are STABLE since then: regular pieces 0, 1, 3, 4,
  5, 7 and a Branding story 100 + the day index (Mon 100 … Sun 106), the
  old 2 and 6 read as 101 and 104 on load. Unticking a day drops its
  saved story (confirm first); "n of N ready" is the week's own count.
- **A piece's day is adjustable (Nikki, 2026-11-12: a post planned for
  Monday went up on Thursday):** the Day column is a dropdown on every
  row (`plan_action=day`, `plan_slot_set_day()`). A regular slot keeps
  its id and the week records `days: { slot: day }` (its usual day = no
  record), so the saved pieces, captions and the Link in Bio cover stay
  with it. A Branding story's id is its day, so moving one moves its
  record to the new id, updates `branding_days` and re-points its bio
  cover; a day that already has a Branding story is greyed out. The
  suggestions count "the nth of a kind" in the plan's own order
  (`$nthOf` in social_plan.php), so moving a piece changes no other
  day's suggestion.
- **A Property day's listing is chosen on the week page (Nikki,
  2026-11-30: "a dropdown of listings ... so I can pick what I want in the
  planner before building"):** the row's listing dropdown (the suggestion
  first, then every listing in `plan_listings()` by group) saves the week's
  own choice as `picks: { slot: listing id }` (`plan_action=pick`,
  `plan_slot_set_pick()`); the row's buttons open with it, the status reads
  Picked, and a pick that has left the feed reads as the suggestion. It
  touches nothing saved and does not count as ready; a content change to
  another kind drops it. The builder's variant for a chosen listing follows
  the listing first (closed = sold, a rental = rental), else the slot. **A
  Video button** beside Post and Story opens
  `template_video.php?new=1&listing=<id>`: a new video on that listing
  (the admin page chooses it in the editor's own dropdown after it loads;
  inc/video_body.php, shared with the agents, is not changed). A video is
  not saved to the week. The row's buttons are small (12px) and what is
  still to make sits in one row.
- **A post and a story per slot (Nikki, 2026-11-09: "one save cannot
  overwrite the other"):** a builder slot's item holds `post` and `story`
  pieces (each form, caption, summary, frames, saved_at), filed by the
  saved form's size (`plan_piece_bucket()`, `plan_piece_save()`); the week
  row lists both with their own Edit (?piece=), PNG/ZIP (plan_piece) and
  Reset; an older top-level form reads as the piece of its size.
- **Property cover and set defaults (Nikki, 2026-11-09):** the Property
  tool opens Centered, badge above the headline, logo None; the set's
  Auto rule puts nothing on the slide after the cover and the M mark lower
  right on every slide from the third (`$eff` in plan_post_from_request()
  and effLogo() in inc/plan_body.php, kept in step); the frame mark is
  96 px (was 118) in plan_render_photo_frame().
  `PLAN_STORE_DIR`, when defined, replaces the folder (the local harness).
  **Each frame of a set is a tab (Nikki, 2026-11-03: "more control over
  each photo in a set ... each of the photo options has its own tab"):**
  the pills under the preview (Cover, 2, 3 …, End) are tabs; on a tab, a
  click on a photo tile puts that photo on the frame (a photo already on
  another frame swaps with it), the framer's drag and zoom are that frame's
  own (`frameFx` by photo id, posted as `frame_zoom[]` / `frame_fx[]` /
  `frame_fy[]` beside `frames[]`; the cover's own as `cover_zoom` /
  `cover_fx` / `cover_fy`, because the form's zoom and focus fields hold
  whichever tab is open), and the Logo on this frame row is its logo. "+
  Add photo" appends the next unused photo as a new frame, "Remove this
  frame" drops the open one (never the cover). plan_post_from_request()
  reads the per-frame framing into plan_render_photo_frame() and the
  cover's own framing when posted. The Save and Download buttons are
  smaller (14px) and wrap with a gap when stacked. The suggestions rotate by ISO week index
  (`plan_week()`, `plan_rotate()`: markets through `market_card_defs()`,
  brokers through the approved roster with a headshot, locations through
  offices then areas, hooks through the plan's six; the season by month,
  Holidays from November 20); the listing picks are live (newest new,
  highest-priced live, latest closing).
- `template_property.php`: a post or story about ANY Mont Haus listing in
  the feed (`plan_listings()`: hs_listing_state live, or closed within 30
  days; `new` = a new_listing change or first_seen within 21 days), labelled
  New Listing / Featured / Just Sold / Rental. On a story, the SET: the
  photos ticked in order become a slideshow (the plan: "not a single
  photo"): cover with the words, photo frames with a two-line caption and
  no logo, an end card (centred logo, address, "Listed by"), up to 6 photos,
  downloaded as a ZIP of PNGs (`plan_export_zip()`, Chromium frame by frame).
- `template_broker.php`: a broker (`plan_agents()`: active + approved
  agents; `market` is the first place in their service-area text, else the
  first ticked town, else the office), a hook or a milestone with
  {name}/{market} swapped in (`plan_hooks()`, `plan_milestones()`), their
  headshot or face crop (`headshot:<id>` / `face:<id>`, read from
  agent-photos for the export via mk_photo_file()), an upload or a stock
  photo of their region.
- `template_location.php`: an office, a Communities area or a town
  (`plan_locations()`), angle Office / Team / Local; the team is the brokers
  based there (`plan_location_team()`: roster office for an office, ticked
  Service areas for an area or town), their faces in a row (six at most).
- `template_branding.php`: a season and a tagline (`plan_seasons()`, DRAFTS
  for Nikki to replace) on a stock photo suggested by the season's words in
  the file name; centred words and logo, as General Social.
- The pictures: `social_render()` for everything full-photo or centred
  (the `*_other` templates), `plan_render_split()` (inc/plan_render.php) for
  the one new layout, the photo on top and the words on the ground below,
  with the optional team row. `social_palette()` and `social_font_css()`
  were extracted from social_render() so both share one look (renders
  byte-identical before and after). Sizes as the Instagram tools; the split
  photo takes 900 / 640 / 1230 px of post / square / story.
- **Line breaks (2026-11-11):** Enter is a new line in the Headline on every
  layout and in Text 1 (a textarea, four rows, `PLAN_TEXT1_MAX`); Text 2 to 4
  are one line. `social_render()` breaks lines only for a post carrying
  `'multiline' => true`, which the plan tools alone set: the agents' tools
  draw exactly as before. Rows become `<br>` in `social_line_html()`.
- **The form, tidied (2026-11-12):** no Post type pills on the Property
  builder (`variant` is a hidden field from the slot, it only picks the
  badge the page opens with; the week table's summary reads the badge
  label). Elements is three groups: the badge (label, position), the logo
  (None is a Logo pill, posted as `logo_kind=none`, which
  `plan_post_from_request()` turns into `logo = none`; a piece saved before
  holds `logo: none` and still reads), the watermark. The Caption is the
  last section, under the photo. Layout `photo` reads "Lower Left", Square
  reads "Square Post". On the Centered layout the Lower left logo sits in
  the picture's lower left corner: `social_render()` does that only for a
  post carrying `'logo_corner' => true`, which the plan tools alone set. A
  set's ZIP carries the caption as `caption.txt` (`plan_export_zip()`).
- One builder body, `inc/plan_body.php` (`$pk` = kind), the endpoints
  `plan_render.php`, `plan_export.php`, `plan_photos.php`, all
  `plan_gate()` (require_role admin + social_context() with
  ?preview=admin, so uploads, the stock library and the export copies work
  exactly as General Social's admin side). Every posted value is checked in
  `plan_post_from_request()`; a photo is only ever an upload of the
  person's, a stock photo, the chosen broker's headshot, or one the site
  listed for the chosen listing.
- Harness: `tests/render_plan_sample.php` (no database). The builder's
  JavaScript was exercised against a stub router locally on 2026-11-02.
- **Nikki's first review, same day:** the framed layout was redrawn (the
  photo had sat at the top, so a headshot's face hid under the badge and
  Instagram's story controls, with a hole under the words): now a band at
  the top carries the badge and the logo (190 + 56 px down on a story), the
  photo window sits under it (430 to 1290 on a story, 240 to 1020 on a post,
  200 to 720 on a square) and fades into the ground at its foot, and the
  words follow at once (`plan_split_geometry()`). The admin builders got
  Nikki-only controls: logo colour Auto / White / Black (white on the light
  look too), logo size, nudge across and down, text shadow and logo shadow
  sliders (`social_logo_options()` and `social_shadow_css()` in
  social_render.php; the agents' forms post none of them, so their renders
  are unchanged except the light look's veil behind centred words, .50 to
  .68, which was unreadable), and the badge may sit "Above headline"
  (`plan_badge_places()`; badge `body`) so it never covers a face. The
  Broker Feature offers Dark only (`plan_themes()`) until the light look is
  redesigned; a headshot starts framed on the face (focus_y 22). The admin
  pages' pills are smaller and the step numbers lighter (`plan_admin_css()`,
  passed as `css` to admin_tool_header(); the agents' tools keep social.css).
- **The Broker Feature from a clean sheet (Nikki, same evening: "scrap
  what you have now"; keep the face, shoulders to the top of the head,
  unobscured, and the Slate scheme):** `inc/plan_agent_render.php`,
  `plan_render_agent()`, four STYLES in place of the layouts (`style`,
  `plan_agent_styles()`: Editorial, Arch, Card, Headline first), each with
  the headshot in its own window on the ground colour, positioned from the
  top (focus_y 0 by default) so nothing covers or cuts the head: a band
  with badge and logo over an inset framed window and left-aligned words
  beside an accent bar; a small-caps eyebrow over an outlined arch with the
  words centred and the logo at the foot; the photo edge to edge with a card
  in the other tone rising over the chest line; the hook first at the top,
  the photo under it and a solid strip at the foot with the firm line and
  the logo. `plan_agent_geometry()` holds every number; `plan_agent_window()`
  gives the builder the window's aspect for the framing box. Both looks are
  offered again (no fades, so the light look holds). The hook keeps its line
  breaks; three lines under it (name, firm and market, title).
  **Cutout (late that night, Nikki: "a cutout/background remove of the
  headshot, something more creative", in colour):** a fifth style, the
  broker cut out of the photo standing in front of Slate geometry (two
  triangles after the mark lower right, a slanted slate band behind the
  shoulders with the name, the hook above the figure, badge and logo in the
  clear band at the top; the figure anchored to the foot, zoom scales it,
  dragging moves it). The cutout is a FILE: `agent-photos/<slug>-cutout.png`
  (transparent PNG, the headshot through Adobe's background removal in a
  Claude session, uploaded with the deploy; nothing on the server makes
  them), reported by `plan_agents()` as `cutout_url`, offered as the
  `cutout:<id>` tile first in the Headshot group, and chosen by the style in
  place of a picked headshot. The form picks Cutout for a broker who has
  one and Editorial otherwise, until a style is chosen. All 26 approved
  brokers' cutouts were made and deployed on 2026-11-02. A new broker (or a
  new headshot) needs a new cutout made the same way. Nikki's notes on the
  first Cutout render, same night: the hook sits lower, each sentence on
  its own line with air between (the renderer splits the hook at sentence
  ends unless the admin broke the lines), the hooks lost "with Mont Haus"
  (the logo carries the brand), the band shows the name over "Broker
  Associate · Aspen" with no company line (the broker form's default lines
  changed to match, every style), and the geometry is the real triangle
  mark ghosted large at the lower right (the Watermark choice picks it).
  Then a BACKDROP (Nikki: "a subtle image in the background with the slate
  overlay"): a Backdrop step on the broker tool, shown for the Cutout
  style, with None, the stock library by region (the broker's region's
  first photo chosen by default until a pick is made) and the person's
  uploads, plus an Overlay slider (`backdrop_veil`, 40 to 96, default 82):
  the photo fills the canvas under a veil of the ground colour, behind the
  ghost and everything else (`backdrop_url` / `backdrop_file`, resolved
  through plan_photo(); an id that is not theirs falls to none).
  **Cutout alone (Nikki, later: "cutout is the only one working right
  now"):** `plan_agent_styles()` is Cutout only, the Style switch is hidden
  while one style is listed (hidden `style` field), and the four other
  styles' code is gone from inc/plan_agent_render.php (git history before
  2026-11-03 has it). The call line (the hook's second and later sentences)
  takes a face of its own: Second line pills Serif | Italic | Sans
  (`hook2`, `plan_hook_styles()`; the builder starts on Italic; Sans is
  caps tracked .5em at about half the serif's size).
  **2026-11-05 (Nikki):** the slate band behind the shoulders is gone ("not
  loving that element"); the name and the service area sit right-aligned
  under the hook inside `.words` (`.who`: name 34px small caps, the area
  46px Cormorant), where the figure never reaches at any size (lower right
  was tried first and the hair covered it at the story size). The default
  second line is the service area alone, no title ("Broker Associate"
  gone). The backdrop photo is half desaturated (`filter:saturate(.5)`):
  the overlay was already #1F242C, the blue Nikki saw was the sky through
  it and the band.
  **Same day, later (Nikki, with the first lower-right render in hand):**
  the name and the service area sit at the LOWER RIGHT after all,
  **Name and area** pills Lower right | Under the hook (`who_place`,
  corner | under; corner is the default and is drawn as its own `.who`
  block above the figure, z-index 4, inside the story's safe zone, with
  the text shadow, so a shoulder never hides it), and their sizes are
  sliders, **Name size** 24 to 80 (`who_name`, default 44) and **Area
  size** 32 to 120 (`who_area`, default 64), px at the story and post
  sizes (a square draws them at 0.84). The Overlay default is 70 (was 82:
  "bring out the background image a little more"). The Size pills on the
  Broker tool read Story first (a feature is a story; the default was
  already Story). And on EVERY plan builder the **Logo size slider starts
  at 130 %** and runs to 200 (`social_logo_options()` clamps at 2.0, was
  1.6; the Reset button goes back to 130): the starting size was too
  small. A saved piece keeps its own value.
  **Same afternoon (Nikki, "not sure all this will work but let's try"):**
  the name and the service area are OFF by default (`who_place` none; the
  pills are Off | Lower right | Under the hook, the hook names the
  broker), the logo sits at the LOWER RIGHT by default at every size
  (`logo` bottom, the pill reads Lower right on this tool; Upper right
  puts it back in the band; syncLayout no longer hides bottom for the
  broker), the badge's shadow is light (0 2px 6px at .10, was 0 4px 18px
  at .22), the hook sits closer under the badge (story gap 44 under the
  band, was 110; post 36, square 24) with the call line 10px under it
  (was 26), and the figure is a tenth larger (story 1300, post 980,
  square 690; was 1180 / 900 / 640). The head now reaches to about 40px
  under a two-line hook at the story size; drag the figure down or zoom
  out when a three-line hook meets it.
  **The right stack (Nikki's mock-up, same afternoon: "still feeling a
  little disconnected ... let's do something like this"):** two
  arrangements, **Arrange** pills Right stack | Left (`arrange`, stack is
  the default). The stack is ONE right-aligned column at the right
  (`.stack`, top 400 / 260 / 190 by size, width 680 / 660 / 560): the
  badge (smaller), the hook at 0.92 of its size, the call line, then the
  logo under the words (`logo` top, the pill reads "With the text";
  Lower right and None still apply); the figure is larger again (1400 /
  1050 / 740) and stands in front of the column's left part, so a long
  hook meets the head: drag or zoom. Left is the page before. The first
  sentence has a face too, **First line** Serif | Italic (`hook1`, Italic
  the default, the mock-up's), and **Second line** now starts on Sans,
  which is mixed case at 0.9 of the hook (the mock-up's "Whit Ward
  does."); the caps-and-tracking Sans of 2026-11-02 is **Sans caps**
  (`sanscaps`). **Badge** tone pills White | Slate | Glass (`badge_tone`;
  White is the default, slate words on white, Nikki: "the badge may have
  to be white with blue text"; Glass is the ground colour at .62 with a
  hairline, the mock-up's); the Badge place row is hidden under the stack
  (the stack places it) and applies to Left.
  **Same afternoon, three more (Nikki):** 1) the photo groups on every
  plan builder FOLD: each group header is a button with an arrow
  (`.sp-grp`, CSS in plan_admin_css(), not in social.css, so the agent
  tools are untouched), the group holding the chosen photo starts open,
  the rest closed, with the count beside the name ("way too much to keep
  scrolling through and I will be adding more"). 2) The Broker tool has
  TWO framers: the backdrop's (`#spBdFramer`, the photo semantics on
  `bd_zoom` / `bd_fx` / `bd_fy`, which the renderer applies to `.bd img`
  exactly as social_render() frames a photo; reset when a tile is picked,
  restored with a saved piece) above the broker's. 3) The broker's framer
  is now WYSIWYG: the box is the whole picture and the figure is drawn in
  it as the renderer draws it (`FIG` in plan_body.php mirrors
  plan_agent_geometry()'s heights and left edges per size and
  arrangement: keep the two in step), so dragging moves the figure the
  way the hand goes. Before, the framer used the photo semantics (drag
  left = show more of the right), which moved the figure the OTHER way
  and dropped it ("scooted her smaller and bottom right"). The figure's
  Zoom runs 0.6 to 2 (the normaliser and the renderer clamp at 0.6 for the
  broker since the evening; until then both clamped at 1, so zooming out
  did nothing).
  **The builder's sections (Nikki, same evening, "for my own sanity"):**
  no step numbers, no hint paragraphs anywhere in the form (every
  `.sp-hint` is gone; the drop zone says only "Drop a photo here, or
  choose one"), five sections in this order on every builder: the subject
  (Listing / Broker / Location / Season; the Broker one holds the
  figure's framer and zoom), Size (size, Arrange or Layout, Look), Text
  (headline, the lines, named Name / Service area on the broker tool, the
  caption, the broker's First line / Second line / Name and area pills and
  sizes, the Text shadow slider), Elements (logo kind, place, colour, the
  size, nudge and shadow sliders with Reset, the watermark, the label, the
  badge tone and place) and Photo / Backdrop (the tiles, the drop zone,
  the photo's framer; the backdrop's framer and Overlay on the broker
  tool). The page header (title, buttons) is moved INTO the form column by
  the script at load (`.mk-page-header.sp-head-in`, its hint hidden), so
  the preview column starts at the top of the page and is sticky at once;
  `.sp-preview` sticks at 82px, under the fixed 70px portal header
  (social.css's 16px put it under the bar).
  **Name and area gone; text sizes (Nikki, same evening: "remove the Name
  and Service area option entirely along with their controls; give me
  control over sizes of the other text"):** `who_place`, `who_name` and
  `who_area` are gone from the renderer, the normaliser, the store preset
  and the builder, the Broker tool has no Text lines at all (`$nlines` 0,
  the renderer takes `lines` as []), and the Text section carries three
  sliders instead: **Hook size** (`hook_size`, 30 to 120 px; the default
  follows the size, 70 story / 62 post / 50 square, until the slider is
  moved, `syncTextSizes()`), **Call line size** (`call_size`, 24 to 100;
  0.9 of the hook until moved, and it follows the hook slider until
  touched itself) and **Badge size** (`badge_size`, 14 to 40, default 22;
  the pill's type in both arrangements). The hook's length-based sizing
  (three sizes per format) and the stack's 0.92 factor are gone: the
  slider is the size. Every call-line face (Serif, Italic, Sans, Sans
  caps) takes `call_size`; Sans caps no longer halves itself, so lower
  the slider for it.
  **Cutouts are made on upload (Nikki, 2026-11-05: "when I upload a new
  headshot for a broker, a cutout version is automatically created and
  assigned to that broker, whether new or existing"):** `inc/cutout.php`.
  The cutout is named after the headshot's own file
  (agent-photos/<headshot name>-cutout.png; headshots are <slug>-<id>.jpg
  since 2026-11-04) and made by Leonardo.Ai's API (`mk_cutout_make()`:
  one sync POST to /api/rest/v2/generationssync, model remove-bg, the
  headshot as base64, size auto, type person, ephemeral, a PNG back as
  base64; USD 0.1047 a picture, pay as you go; the key is
  `LEONARDO_API_KEY` in inc/db.php beside the other keys; without it
  nothing is made and the Broker Feature uses the plain headshot). It was
  written for remove.bg first, the same day; remove.bg's standalone API
  closes on 2026-12-01 and its migration guide points to Leonardo, so the
  call was switched before any key was bought. **Live since 2026-11-05
  evening** (Nikki's key and API credit): two things the guide gets wrong,
  `public` must be sent as a boolean, and a success comes wrapped as
  `{"generateSync": {id, cost, results}}`; errors come as a bare list of
  error objects or an `errors[]` key, as often with HTTP 200 as 4xx. The
  27th broker (Noah Sathre) was made through it; Allison's Leonardo cutout
  matched the Adobe one edge for edge. 10.5 cents a picture.
  agent.php's photo save calls `mk_cutout_refresh()` when the profile
  photo changed (the old cutouts, by the new name and the 2026-11-02 slug
  name, are dropped first so a stale one is never used; a removed photo
  loses its cutout), reports the result as a `cutout=` flash, and the
  Headshots card shows the cutout's state with a Make cutout / Remake
  button (`_action=make_cutout`). cron/import_profiles.php makes one for
  each imported headshot; cron/make_cutouts.php (by hand, not scheduled)
  backfills or retries (`--dry-run`, `--force`, `--id=N`). `plan_agents()`
  finds the cutout by the headshot's name, else the slug one
  (`mk_cutout_find()`). `MK_CUTOUT_ENDPOINT`, when defined, replaces the
  provider's URL (the test stub).
  **The photo pick is the backdrop (Nikki, same night):** the Broker
  tool's photo step is "Backdrop" (None, uploads, stock with the broker's
  region first and suggested; plan_photos.php, a `none` tile), the posted
  `photo` is the backdrop and the figure is ALWAYS the broker's cutout
  (the headshot when none exists); the separate Backdrop step is gone,
  its Overlay slider sits under the framer, and the framer holds the
  figure (`data-figure` on the broker option) for drag and zoom.

- **The set, second pass (Nikki, same day):** offered at every size (a post
  or square set is a carousel), the cover plus up to 9 more photos
  (`PLAN_MAX_FRAMES` 10 since 2026-11-28, was 9), the frames after the cover are the photo ALONE
  (`plan_render_photo_frame()` in inc/plan_render.php: no words, fade or
  watermark) with the logo lower right on every other one (the first after
  the cover, the third ...; none when the cover's logo is None; the logo
  colour, size, nudge and shadow sliders apply), and the closing card is
  optional and off unless ticked. The ZIP is named -story-set, -post-set or
  -square-set. **Per frame (Nikki, same evening):** selecting an internal
  frame's pill under the preview shows "Logo on this frame": Auto (the
  every-other pattern), None, Logo or M mark, posted as `frame_logo[]`
  aligned with `frames[]`; the tile's number badge reads "2 L" / "3 M" for
  what the frame will carry.

### Video (admin 2026-11-26; open to agents 2026-11-28)

Nikki: "Is it possible to include video in our Admin and Agent social
templates so we can build video stories and reels?" Yes; she asked for both
kinds, admin only for now, on a page of its own "so we don't screw up what's
there". A card on social_media.php ("Video"), `plan_gate()`, so super_admin.

**Open to every agent since 2026-11-28** (Nikki: "this is working
fantastically. Let's get it live for the agents"): `portal/video.php`, the
FIRST card under Templates > Instagram Templates, marked New (the card's
fifth item in portal/templates.php, `.tp-new`), and Templates is first under
My Tools. It is the same tool, not a copy:

- **Two doors, one code** ("Whose side" in inc/video.php). The agents' files
  are portal/video.php (the page) and portal/video_*.php, each two lines:
  `define('VIDEO_PORTAL', true)` and the root file. `video_portal()` is the
  only question asked. `video_gate()` is the gate of every Video page and
  endpoint (plan_gate() for the admin, portal_context() + social_gate() for
  an agent). **A new Video endpoint calls video_gate(), takes its listing
  from video_listing(), and gets a two-line file under portal/.**
- **What an agent may reach:** `video_listings()` = their own listings (the
  Templates tools' list, social_listings(): theirs and their teams'), in
  plan_listings()'s shape; `video_agents()` = themselves, their teams'
  accounts and the brokers their listings name; `video_teams()` = the teams
  they are in or their listings name. video_from_request() checks every
  posted listing, photo, clip and presenter against those. A team's logo is
  shown to them and changed only on the admin side (the POST is refused).
- **Their own folder:** `video_root()` is `video/user-{user id}/` on the
  agents' side (clips, jobs, saved videos, the suggestion count), the admin's
  `video/admin-{user id}/` as before. Keyed by the person signed in, as the
  uploads are: an admin previewing a portal works in their own.
- **Addresses:** `video_url()` builds an endpoint's address (under /portal/
  with `?preview=` when previewing); the page's JS adds to a query with
  `withQ()`, never `+ '?…'`. The lists' links come from `$vd_href`.
- **Suggest Texts is capped for agents:** `VIDEO_AI_DAILY` (30) requests a
  person a day, counted in `suggest.json` in their video folder
  (`video_ai_used()`), no table. The admin side is not capped.
- An agent with no listing in the feed starts on My Photos with the Listing
  pill off. With no listing chosen, an agent's closing card starts as their
  own (the admin's starts with nobody).
- The photos come from `video_photos.php` on the agents' side (the admin
  page still asks plan_photos.php).
- One video is made at a time on the server; a second waits its turn (the
  worker's lock) and the page says so.

A video is a 1080 x 1920 MP4 at 30 frames a second (H.264, a sound track
always), for a story or a reel. Two kinds:

- **Listing photos:** up to 10 photos, clicked in play order, each on screen
  2.5 to 5 seconds, cross-fading (0.6 s). Movement: Mix (a wide photo pans,
  the rest zoom slowly), Zoom or Pan; the direction alternates.
- **A video clip:** one uploaded clip (MP4 or MOV, up to 600 MB; kept in the
  Content Library since 2026-12-22, no longer removed after 30 days), a
  start and a length (3 to 60 seconds), filling the frame (sides
  cropped) or whole on a blurred copy of itself, its own sound or none. An
  iPhone's HDR is brought to ordinary color (zscale + tonemap).

Both carry LAYERS that fade in and out: the logo upper right, and the words
lower left (badge, headline, three lines, pre-filled from the listing;
Opening only = gone before the third photo, or after six seconds of a clip;
or the whole video), and end on an optional closing card (logo, address, a
Presented by broker with a SQUARE headshot, monthaus.com). No music: a
licensed track cannot be baked in; it is added in Instagram.

- `template_video.php` + `inc/video_body.php`: the preview at the left, the
  controls at the right. `inc/video.php`: the form check
  (`video_from_request()`), the uploaded clips, the jobs,
  `video_send_file()` (byte ranges: a `<video>` needs them).
- **The cover** (Nikki, 2026-11-26): the first photo is the COVER, and its
  text is the form's "Cover Design" section (headline, Text 1 to 3, badge,
  logo, watermark). The cover text and the watermark are on the cover only
  and leave before the second photo; "Use Cover Text on all slides" keeps
  the text (not the watermark) for the whole video and hides the photos' own
  text boxes. On screen it is "Text", never "Words".
- **Safe zones and centering** (Nikki, 2026-11-26, from Instagram's 2026
  guide: "this is going to be a valuable tool for reels"): nothing that must
  be read sits in the top 250 px (a reel needs 220; 250 covers a story) or
  the bottom 450 (`VIDEO_SAFE_TOP`, `VIDEO_SAFE_BOTTOM`), the closing card
  included. **Everything is centered, with no alignment choice**: the logo
  top center, the cover text and each photo's own text in the middle of
  what is left under the logo (`video_text_mid()`), on a soft band, not a
  full veil. The logo has the picture templates' sliders (size from 130 %,
  nudge across and down, shadow; `video_logo_opts()`), a kind (full, M mark)
  or None. The badge rides with the text or sits in an upper corner.
- **The logo is per photo** (Nikki, 2026-11-26): each photo's row has a
  "Logo?" tick (the form's `logos[]`), on for the cover and off for the
  rest to begin with. `video_logo_runs()` turns the ticks into runs, each a
  layer `logo{first}` on with its first photo and off before the photo after
  its last. A clip, or a video with no `logos` list, carries it throughout.
- **The play order is changed by dragging** (Nikki, 2026-11-27): each
  photo's row has a grip (`.vd-grip`); the row moves among the others as
  the pointer passes them and the rows' order on letting go is `order`.
  Everything set stays with its photo (text, zoom, position, logo, the
  closing card's background); the photo that lands first is the cover. The
  row's thumbnail is NOT the handle: dragging it moves the photo in the
  frame.
- **The Video page opens on the saved videos** (Nikki, 2026-11-27: "a
  separate landing page with the saved videos ... Replicate an existing
  video"): template_video.php with no query is the list
  (inc/video_list.php: Create new video, and a card for each saved one
  with Edit, Replicate, Delete). The editor (inc/video_body.php) is
  `?new=1`, `?open=<id>` (saved over when saved again) or `?copy=<id>`
  (Replicate: everything that video holds, as a NEW video from its first
  save; the one copied is never touched). The saved video is handed to the
  page as `OPEN`; after a save the address becomes `?open=<its id>`. A
  card's picture and length are `thumb` and `secs` in what the page saved.
- **Create Post version opens the Property Post + Set page, filled in from
  the video; ADMIN SIDE ONLY** (Nikki, 2026-11-28: "it just opens the
  template_property.php with the listing, photo choices, and cover design
  pre-filled", so there is one Post page and not two; the page of its own
  made that morning, video_post.php, is gone).
  `template_property.php?video=<saved id>`: `video_property_form()`
  (inc/video.php) turns the saved video into the form a Weekly Plans piece
  holds, and the page restores it by the same path (`$pk_saved`, `SAVED`,
  `restoreSaved()`), with no week: nothing is saved, the video is not
  touched. Carried: the listing, the photos in order as a POST SET, each
  photo's zoom and position, the cover's badge, headline and first two
  texts (Centered), the logo with its size, nudge and shadow, the
  watermark, a photo's logo tick (ticked = the logo, not ticked = None, so
  only the cover carries anything unless more were ticked), and the caption
  saved with the video (none = the listing's Suggested Caption). Not
  carried: the photos' own text, the third text (a Centered cover holds
  two), the motion, the closing card (the badge's color is carried since
  the page took one that evening). Only a LISTING
  video has the menu item (My Photos and a clip have no listing). A set
  holds ten photos since then (`PLAN_MAX_FRAMES`, was nine), a video's
  limit. On the agents' side the same link opens their Listing Post + Set
  (`$vd_post` in inc/video_list.php), once that page is open to them.
- **Listing Post + Set for agents is the admin's Property Post + Set
  through a second door; BUILT, IN PREVIEW** (Nikki, 2026-11-28: agents
  "should have the same capabilities vis-a-vis Post Sets etc."; asked how,
  "Same page as mine"). `portal/post.php` with `portal/post_render.php`,
  `post_export.php` and `post_photos.php`, thin files that define
  `PLAN_PORTAL` and include the root ones, as Video's do. Everything asks
  `plan_portal()` ("Whose side" in inc/plan.php): `plan_gate()` gives the
  agent's portal context, the kind is always property, the listings are
  the agent's own (`plan_listings_for()`, `plan_own_listings()`, which
  Video's list uses too), the caption is to edit and copy (no Save
  Changes, no All captions), and a week's saved piece cannot be asked for.
  **`PLAN_PORTAL_OPEN` in inc/social.php is the switch for this and for
  the whole new Templates flow below (`tpl_flow($ctx)`): TRUE since
  2026-12-03 evening, every agent has it (Nikki looked in View as agent
  first, then "Yes"). False, only an admin previewing an agent's portal
  sees any of it.** It sat
  false for five days after the first build and she could not show Sets at
  a demonstration: **a finished agent feature is not left switched off
  without asking her again, each time the work is touched, and what her
  admin templates can do the agents' can too.** True opens it to every
  agent (an agent-facing deploy, her OK): the old page `portal/social.php`
  redirects to it and an agent's saved videos show Create Post version;
  inc/templates_cards.php (the old cards page, shown to agents meanwhile)
  can then go. The old builder
  (inc/social_body.php) stays for General posts and for the admin's Listing
  Post/Story for a chosen agent (template_social.php). On screen it is
  "Listing Post" or "Listing Story" with the Make a set tick, as on the
  admin side (her words: "a post (or story) with a set option"); never
  "Listing Post + Set".
- **The agents' badge places are Center, Upper right, Lower left** (Nikki,
  2026-12-03: "Badge can be center/upper right/lower left", the logo's own
  three; `plan_portal_badge_places()` in inc/plan.php, values `center`,
  `right`, `bottom`). Center is offered with the Centered text only and is
  the badge above the headline; Lower left is above the headline when the
  text is lower left, and the picture's lower left corner when the text is
  centered (social_render(); above the logo when the logo has that corner).
  The admin tools keep Upper left, Upper right, Above headline; `left` and
  `body` from a design saved earlier still draw, and the page moves them to
  the nearest of the three when it opens one.
- **A person's own logo on every template** (Nikki, 2026-12-07: "upload
  their own logo or mark and have similar controls as to placement, size
  etc as the MH logo. It shouldn't replace the mh logo, but be another
  addition for the opening and closing cards"). `inc/own_logo.php`: the
  logos of the Content Library (since 2026-12-22 as many as they add, the
  one to use picked under the tick as field `own_logo_id`; before that one
  logo per person in social/users/{user id}/logo/)
  (PNG, JPG, WebP, SVG, 2 MB), uploaded and served by
  `portal/own_logo.php`; `ownlogo_controls()` draws the logos to pick from,
  Add another / Remove, the Add a logo tick, Position (six places), Size, Nudge and
  Show in white; fields `own_logo`, `own_logo_place`, `own_logo_size`,
  `own_logo_white`, `own_logo_dx`, `own_logo_dy`
  (`ownlogo_from_request()`). It is ADDED, never in place of the Mont Haus
  logo. Portal only. Drawn on: a post or story (on a set, the opening and
  closing cards only; inc/plan.php `plan_render_frame()`), the Market
  Report post (inc/market.php), a reel's closing card
  (inc/video_render.php), the Listing Flyer's footer (print places: beside
  the Mont Haus logo, or right of the contact info; inc/flyer_render.php)
  and the Market Report flyer's footer (the Add a logo tick on the Market
  Report page, shown once a logo is uploaded; `logo=1` on
  portal/market_flyer.php). The file has no top-level require because the
  video worker loads inc/video_render.php by itself, which requires it:
  keep it that way, or the finished MP4 loses the logo and the headshot.
- **Headshot on the opening card, Presented by on the closing card**
  (Nikki, 2026-12-07: "Headshot and/or logo on the Closing Card of posts
  and stories, just like Reels", "Headshot on the Opening card for Posts,
  Stories, Reels"). `inc/presenters.php`, portal only. Opening: the Add a
  headshot tick with who, position, size and nudge (`face`, `face_who`,
  `face_place`, `face_size`, `face_dx`, `face_dy`;
  `mhp_face_from_request()`), a SQUARE headshot drawn like the own logo;
  on a post or story it is the single picture or a set's opening card, on
  a reel a layer of its own (`face`) for the length of the opening. On a
  post or story, a headshot and an own logo given the SAME place share it
  as one row, headshot then logo with a gap (`ownlogo_row_html()`, Nikki,
  2026-12-07: "the spacing should find a way to accommodate"); never one
  over the other. Closing
  card of a post or story set: Presented by, a second (optional), and Show
  the headshot or team logo (`by`, `by2`, `by_pic`;
  `mhp_end_from_request()`, drawn by `mhp_end_html()` in social_render()),
  which takes the place of the "Listed by" text. Who may be picked is
  `mhp_lists()`: an agent sees themself, their teams, EVERY member of
  those teams (Nikki, 2026-12-07: "The weber boxer group should show all
  members"; the reel's `video_agents()` too) and the brokers their own
  listings name. The reel's closing
  card keeps its own Presented by fields.
- **Text on a set's photos** (2026-12-13, an agent's request; Nikki: "Model
  it on the video creator": Suggest Texts, and "center align as we do in the
  Video template"). On a post or story set, each photo after the cover has
  a "Text on this photo" box on its frame's tab, under the preview (admin
  and agent, Listing and General). It is posted as `frame_text[]` beside
  `frames[]` (three rows, `PLAN_FRAME_TEXT_MAX` characters) and drawn by
  `plan_render_photo_frame()` (`caption`) as a video photo's text is: a
  short rule and the serif text, centered in the clear part of the frame on
  a soft band. The text is kept by photo, so it follows a photo that
  changes places. **Suggest Texts** (a listing's set only, never General)
  calls the Video tool's own endpoint (`video_suggest.php`, inc/video_ai.php):
  the same rules, the same 30 a day for an agent, counted together with
  their videos; only photos with no text are filled. A video opened as a
  post (`video_property_form()`) brings each photo's text with it.
- **Headshot, team logo and Presented by on the admin's Property Post + Set**
  (2026-12-14, Nikki: "on the post and story covers and closing card we need
  the ability to include an agent logo and headshot as with videos"). The
  agents' builder had its Opening Card and Closing Card sections since
  2026-12-07; the admin's (`template_property.php`) has them too
  (`$pk_cards_admin` in inc/plan_body.php): any broker's headshot and a
  team's logo on the post or a set's cover, and Presented by (one or two,
  a broker or a team) on the closing card. `plan_mhp_ctx()` (inc/plan.php)
  hands inc/presenters.php `mhp_all`, which opens the whole roster and
  every team, as the admin's Video page does. The team logo is the one
  uploaded on the Video page (`mhp_team_logo_controls()` /
  `mhp_team_logo_from_request()`, the fields `own_logo…` plus
  `own_logo_team`), shown in white when it was uploaded as dark. A
  listing's own brokers or team are picked to start with (`data-by` /
  `data-by2` on the listing's option, `pickPresenters()`).
- **Photo overlay, Headline size, Text size** (2026-12-25, Nikki, on the
  General template: "control the strength of the background photo overlay
  and the size of all the text"): three sliders, each a percentage with 100
  = the picture as it was. `social_render()` reads `overlay` (0 to 200: the
  look's own shade over the photo times that, through
  `social_shade_scale()`: the veil behind centered text, the fade behind
  lower left text, the fade behind the logo and badge up top) and
  `head_scale` / `text_scale` (50 to 200: the headline, and the texts under
  it; a text made larger wraps and is never cut at the edge). The fields
  are `overlay`, `head_size`, `text_size`, on the admin's General Social
  (inc/social_body.php: Photo overlay under the photo's Zoom, the two sizes
  under the texts) and in the post builder (inc/plan_body.php, beside Text
  shadow: admin and agents, the General and Listing post, a set's cover and
  closing card; hidden on the split layout, not on the Broker Feature). The
  badge and an open house's date keep their own sizes. A piece saved before
  posts none of the three and is drawn as it was.
- **An open house's date and time is one look wherever it sits**
  (2026-12-23, Nikki: larger under an upper right badge, "just too small"
  above the headline, with the badge upper left it "doesn't follow the
  badge", and no control over its shadow): bold capitals in the text color,
  34 px, in `social_render()` (`.whentop` in a corner, `.whenline` above
  the headline, one rule for both). Under a corner badge it is in the
  BADGE'S corner, never the logo's, and starts under the badge where the
  badge is drawn. The Open house rows of the builder (inc/plan_body.php,
  admin and agents) carry Date and time position (`oh_place`: Under the
  badge, the default, or Above the headline; with the badge above the
  headline both are there), Date and time size (`oh_size`, 22 to 60) and
  Date and time shadow (`oh_shadow`, its own, 0 to 100): `when_place`,
  `when_size`, `when_shadow` to the renderer. A piece with no `oh_place`
  (saved before, the agents' older tool) keeps the old place: a story under
  a corner badge, a post above the headline; with no `oh_shadow` the shadow
  is the Text shadow's. Under the badge the pickers' text is the date over
  the time at every size.
- **A logo or headshot never sits on the badge** (Nikki, 2026-12-14: "we
  need them to stack rather than overlay each other"). `social_render()`
  ends with a comment, `<!--mh-corner tl=N tr=N-->`: how far down each
  upper corner is already taken by the badge, an open house's date under
  it and the Mont Haus logo. `plan_render_frame()` (inc/plan.php) starts a
  person's own logo, a team's logo or a headshot placed in that corner
  under them; its own nudge still moves it from there. The badge under an
  upper right Mont Haus logo follows the logo's drawn size (Logo size).
  **Lower left** (2026-12-16, "If I choose headshot and have the text
  lower left they overlap"): the comment also carries `bl=N flow=0|1`.
  With the text lower left (`flow=1`) the picture is put inside the text's
  own block, above the text (`ownlogo_flow_html()` in inc/own_logo.php),
  so it clears a headline of any length; on the centered layout it starts
  above a Lower left Mont Haus logo or badge (`bl`).
- **Name, Phone, contact text and Website on a set's closing card** (Nikki,
  2026-12-16: "add the agent's name and info here, just like the Video
  template"). Under the closing card's Presented by, admin and agent
  (`mhp_end_controls()`): Name and Phone for each of the two (`by_name`,
  `by_phone`, `by2_name`, `by2_phone`), filled from the pick and free to
  type over, More contact text (`by_extra`) and Website (`by_site`,
  monthaus.com to start). The pick gives the picture, the boxes the text
  (`mhp_end_from_request()`); a design saved before the boxes keeps the
  roster's name and phone.
- **Opening Card and Closing Card, a section each** (Nikki, 2026-12-07:
  "The opening/closing card setup is way too confusing right now. Have
  each as an option on its own card. Each should have a tick to include.
  Each should ask for headshot and logo"). On the agents' post and story
  builder (inc/plan_body.php, `$pk_cards`) two sections follow Elements.
  Opening Card (headed "Headshot and Logo" when the post is not a set, as
  the post is then the one picture): the Add a headshot tick and the Add
  my logo tick, each with its own rows under it. Closing Card (a set
  only): the Add a closing card tick, moved here from beside Make a set,
  then its own Add a headshot tick (`by_on`: Presented by and an optional
  second, always with the headshot or team logo; the Show the headshot or
  team logo tick `by_pic` is gone) and its own Add a logo tick with its
  own place, size and nudge (fields `end_logo…`, read by
  `ownlogo_from_request(…, 'end_logo')`). `own_logo…` is the opening card
  alone now. `ownlogo_controls()` leads with the tick, shows the logo with
  Upload / Replace / Remove under it, and takes a field prefix so a form
  can hold two; an upload in one shows in the other (the `mh-ownlogo`
  event). A design saved earlier that day opens with the same result.
  This replaces what the two bullets above say about one logo for both
  cards and about `by_pic`. The reel keeps its own Cover Design and
  closing card sections.
- **Property Post + Set took four things from the agents' old Listing
  Post, on both sides** (2026-11-28): an **Open house** tick with the date
  and time (`openhouse`, `oh_date`, `oh_start`, `oh_end`, `oh_when`; drawn
  by social_render() from the `openhouse` flag on the post, at any size
  and layout: above the headline, or under the badge when a story's badge
  sits in a corner; ticking it sets the badge to Open House), the
  **badge's color** (`badge_color`, slate is the look's own; the row is on
  show with or without a badge since 2026-12-03, Nikki had only seen it on
  reels), the **stock
  library** under the listing's photos and the person's uploads (tiles
  marked `stock`, folded by region; a new set and + Add photo take the
  listing's own first), and **Save to Photos on an iPhone** for one
  picture (`mhTemplateSave(form, { skip })`; a set is a ZIP and downloads
  the ordinary way, which on an iPhone lands in Files).
- **The editor's left column never scrolls inside itself** (Nikki,
  2026-11-28: on a short window it did, and the caption with its buttons
  looked cut off at the bottom of the page). The preview with its two
  buttons is pinned (`.vd-pin` in `.vd-pinbox`, top `--vd-top`: 82px under
  the admin header, 16px on the portal) and sized to fit the window (340
  wide at most, 190 at least); the caption rests at the foot of the column,
  beside Make video. Do not give `.vd-side` a max-height or overflow again.
- **The saved videos' cards have a three dot menu on the admin side**
  (Nikki, 2026-11-28: "a three dot menu instead of pills so more options
  like this can be included"): Edit, Replicate, Create Post version,
  Delete (`$vd_menu` in inc/video_list.php). The agents' cards keep the
  pills until she says the menu goes to them too.
- **My Photos and Video Clip start with no closing card** (Nikki,
  2026-11-28); Listing starts with one. Changing the source sets the tick until someone
  sets it by hand (`endTouched` in inc/video_body.php); a saved video opens
  as it was saved.
- **Caption** (Nikki, 2026-11-27: "a field for Caption ... below the
  preview"): a box under the preview with Copy caption. A listing writes it
  (`video_caption()` in inc/video.php, endpoint video_caption.php): her own
  caption for 89 Bunker Loop is the shape, "Presenting {address}, {town}" /
  "Offered at ${price}" / the listing's description with its paragraphs. A
  closing reads Just Sold: or Just Leased: with no price, a rental shows no
  rate, and there are no hashtags or tags. No model writes it. Another
  listing picked replaces it; Fill from the listing puts the listing's back.
  It is a form field (`caption`), so it is kept with a saved video; it is
  not in the video. The preview column scrolls by itself on a short window.
- **Saved videos** (Nikki, 2026-11-27: "save the video for editing later
  ... all my settings and photos are there"): one JSON file per saved video
  in the person's own folder (`video/admin-{id}/saved/{id}.json`, no
  table; `video_saved_*()` in inc/video.php, endpoint video_saved.php). What
  is saved is the FORM as the page holds it (`snapshot()` in
  inc/video_body.php: the boxes by name, the photos picked in order, what was
  set on each), not a video; `restore()` puts it back and fills nothing in
  from a listing. Saved by Save for later, and by itself each time Make
  video is pressed; an opened one is saved over until the source or the
  listing is changed (then it is a new one). **A new form field with a
  `name` is saved by itself; new per-photo state must be added to
  `snapshot()` and `restore()`.** A listing that has left the feed opens
  with its text and no photos; a photo or clip that is gone is left out and
  said so. 200 a person, the oldest dropped.
- **Stop** (Nikki, 2026-11-27): while a video is being made a Stop button
  sits beside Make video. It posts `stop=<job>` to video_export.php;
  `video_job_stop()` ends the worker and everything it started (the worker
  runs under `setsid`, so the whole session is ended with `pkill -s`; only
  a process whose command line names the worker and that job folder),
  clears the working files and leaves the job `stopped`. The form is never
  touched: Make video starts a new one from what is on the page.
- **The closing card may have a ghosted photo behind it** (Nikki,
  2026-11-27): the form's Background photo (`end_bg`, None or one of the
  photos picked, 1 = the cover; `$v['end_bg']` is its place), drawn in
  gray at `VIDEO_END_GHOST`, placed as that photo is in its own slide. The
  export fetches the photo before the card is captured (`end_bg_file`).
  Photo videos only, not a clip.
- **The closing card:** everything on it is a box on the form (address,
  name, phone, one more contact text, website) filled from the listing and
  the presenters picked, plus a Show the headshot or team logo tick: a
  cleared box is left off, so a card can be bare for Instagram's stickers.
- **Three sources** (Nikki, 2026-11-26, "moving on to non-listing videos"):
  the pills Listing, My Photos, Video Clip (the form's `kind`: listing |
  mine | clip; the first two are both the `photos` kind of video). In
  **Listing** the grid is the listing's photos, then the person's own
  uploads apart under a folding "Your photos" header, shut unless one of
  them is picked, then (where the list carries tiles marked `stock`:
  the admin's plan_photos.php does, for Property Post + Set) the stock
  library, one folding header an area, each shut unless one of its photos
  is picked. A list that gains a kind of tile is checked on every page
  that reads it. **My
  Photos** needs no listing: its card sits ABOVE Cover Design with the
  uploader first (several photos at once, through the social tools'
  portal/social_upload.php into the same uploads folder), then the
  person's uploads and the stock library in folding groups
  (`plan_photos.php?kind=library`), nothing picked to begin with; the
  server takes only an upload of that person's or a stock photo there. The
  **Video Clip** card sits above Cover Design too. In both, the Listing box
  moves into Cover Design as "Fill in the text from a listing (optional)";
  switching to My Photos clears what the listing had filled in and nobody
  changed. In My Photos the rows for each photo (zoom, logo, text) are a
  card of their own, Slides, UNDER Cover Design, though the photos are
  chosen above it. `syncKind()` in inc/video_body.php moves the cards. The
  pills are led by "Made from:" (taken off and put back the same day).
- **Suggest Texts** (Nikki, 2026-11-27: "integrate our Anthropic API into
  this video template, just for the Listing reels"): a button beside "Use
  Cover Text on all slides", Listing source only, two photos or more.
  `video_suggest.php` → `inc/video_ai.php`: ONE Claude API request writes a
  few words for each photo after the cover from the listing's PUBLIC
  remarks, lot, year built and subdivision (the site feed's `scope=detail`,
  by MLS number), this portal's own row, and the photos themselves (each
  sent as the site's 800 px copy, so a text is about its own photo). It
  fills EMPTY boxes only (Nikki, 2026-11-27: a second click after adding a
  photo overwrote them all): a box with anything in it is left alone, and
  clearing one asks for a new text for it. What was offered before and what
  the other boxes hold are sent as `avoid`.
  **The SDK is not vendored here: this file loads MH Send's copy**
  (`../send.monthaus.com/vendor/autoload.php`, same server); the key is
  `ANTHROPIC_API_KEY` in inc/db.php. Model `claude-opus-5-5`, effort medium,
  refusal fallbacks on, as MH Send's inc/ai.php; the house voice and Fair
  Housing rules in `VIDEO_AI_SYSTEM` are that file's, and change in both.
  About 10 to 16 seconds and four or five cents a request. No key or no
  SDK = no button. No usage table (one line per request in the PHP error
  log); agents are capped a day each by a file count (above).
- **The cover and the closing card have times of their own** (Nikki,
  2026-11-26: the cover "may need a second or two longer to read", "and the
  closing slide as well"): Cover Slide length (`cover_hold`, in Cover Design, 5 seconds to
  begin with), Slide length (`hold`, in Photos) and Closing Slide length
  (`end_hold`, 4 seconds to begin with); 2 to 8 seconds,
  `video_card_holds()`. `video_timeline()` reads them through
  `video_cover_seconds()` / `video_end_seconds()`; the page's length readout
  repeats the sum. A clip has no cover time.
- **Each photo** has a row under the grid: its own Zoom (100 to 200 %, the
  form's `zooms[]`, `video_photo_zoom()`: a crop of the middle, there to
  push a board's watermark out of the frame, the Aspen board's above all),
  and from the second photo on its own text (`captions[]`,
  `video_captions()`, a layer `cap{n}` on with its photo and off before the
  next: "custom text on every slide. This will make for proper reels").
  **A zoom is seen as it is dragged** (Nikki, 2026-11-27): the preview
  stops on that photo and takes the zoom at once, with no new preview
  fetched (the preview page's own `vz()` and `vseek()`, written by
  `video_preview_html()`; each photo's `.seg` carries its place and times);
  let go and it plays on from that photo. A change to a photo's text or
  logo starts the new preview on that photo too (`startAt` in the form).
  **Each photo can be moved in the frame** (Nikki, 2026-11-27: "drag and
  move each photo so we can control the starting position of the zoom or
  pan"): drag the preview (the photo showing stops and follows the
  pointer) or a row's thumbnail (the preview stops on that photo's start);
  a double-click centers it. The form posts `focus_x[]` / `focus_y[]` (0 to
  100, 50 = centered) beside `photos[]`; `video_photo_focus()` gives [x, y]
  as 0 to 1: the share of the photo's spare width and height left out on
  the left and at the top, used at every step (the zoom's cut, the fit, the
  point a zoom moves about, the middle of a pan, kept clear of the edge by
  half the pan's distance). **The preview's `vz()` and
  `video_photo_filter()` must work it out the same way**: change one, change
  the other, and compare frames (`tests/render_video_sample.php --focus=`).
- **The shade under the text is one layer** (`shade`) from the first text to
  the last. It was part of each text layer and faded out and in with every
  photo, which flickered and showed worst on a watermark.
- **A pan must be even** (Nikki, 2026-11-27: "there's a stutter on the
  pans"; measured: one frame in six a repeat, the next a double step). Two
  rules in `video_photo_filter()`: a still is given a 1/30 s clock
  (`settb`) BEFORE its frames are numbered (it comes in on 1/25 s, on
  which thirty frames a second cannot be stamped, and `fps` then drops and
  repeats); and the window moves a WHOLE number of pixels of the doubled
  picture each frame, the same every frame (`video_pan_step()`, 4 = 60 px a
  second; the crop cannot sit between pixels). To check a video, measure
  the movement frame to frame, do not judge by eye.
- **Movement:** Mix takes turns, zoom then pan, the cover a zoom
  (`video_motion()`). Nearly every listing photo is wide for a 9:16 frame,
  so the first rule, "pan the wide ones", panned every photo. A pan drifts
  at a pace (`VIDEO_PAN_SPEED`, `video_pan_travel()`), centered on the
  photo, not across a share of it: crossing a wide photo in three seconds
  read as rushed.
- **Presented by: two, and teams** (Nikki, 2026-11-26). The card takes up
  to two presenters (`agent`, `agent2`), each a roster broker or a team
  (`t:{key}`, the site's list, `mk_site_teams()`); two sit side by side
  under one "Presented by". `video_listing_presenters()` fills them from the
  listing: a team it names stands alone, else our brokers it names, in
  order. A team shows its LOGO where a headshot goes, under the Mont Haus
  logo, never in place of it. **Team logos are a stopgap store**:
  `video_team_logo.php` uploads one a team to
  CREATIVES_DIR/video/team-logos/{key}.{ext} + {key}.json ({ext, dark});
  `dark` is ticked by the person uploading (a dark logo is shown in white:
  greyed, inverted, screened onto the card) and never worked out from the
  file. Both teams' logos were put there by hand from MH Send's files that
  day. Nikki is thinking about a Teams screen on marketing: a team's logo
  belongs there, once, for every template; move this store then.
- `inc/video_render.php` (standalone): `video_timeline()` and
  `video_motion()` are the ONE record of the timing and the movement. The
  layers and the closing card are HTML (`video_layer_html()`), screenshotted
  by Chromium on a TRANSPARENT ground (`--default-background-color=00000000`)
  for the export and placed as they are in the preview. **The motion exists
  twice, on purpose:** ffmpeg makes it in the export, CSS animation plays it
  in the preview (`video_preview_html()`, one page that loops); both read
  those two functions, so change the numbers there and nowhere else.
  **The preview must stay light enough for a phone** (2026-12-10): a slide
  or text off screen is `visibility:hidden` in its keyframes, not only
  `opacity:0`, and the page draws itself at its frame's width (`vfit()`
  sets `zoom`; the frame is the stage's size, never 1080 wide and shrunk by
  a transform). Without both a ten-slide video took about 1 GB and closed
  the page on an iPhone; with them about 150 MB. `vz()`, `vspare()` and the
  form still count in 1080 x 1920.
  **Each photo has its own Movement** (Nikki, 2026-12-16; `video_moves()`:
  Auto, Pan left to right, Pan right to left, Zoom far to near, Zoom near
  to far), a select on the photo's row, posted as `moves[]` beside
  `photos[]`, kept in a saved video as `moves` by photo id. Auto leaves the
  video's Movement (Mix / Zoom / Pan) to decide; `video_motion()` takes
  the photo's own as its fourth argument, so the preview and the export
  follow it alike. A pan chosen for a photo that is not wide for the frame
  zooms, as before.
- `inc/video_export.php` (standalone): `video_build()`. **It was built for a box with under
  1 GB and no swap, and that shapes it** (the server is the 4 GB Lightsail
  plan since 2026-11-26, still no swap: an uncapped test encode that day
  used up the memory, systemd-networkd marked ens5 Failed, the DHCP lease
  ran out 51 minutes later and the box was unreachable for under three hours.
  Run any heavy test under `systemd-run --scope -p MemoryMax=...` and check
  `networkctl status ens5` afterwards). One ffmpeg command cross-fading
  five photos buffers the later inputs and was killed by the kernel at
  680 MB on the first try. So: each segment by itself as an all-keyframe
  working file (seg-N.mkv), each cross-fade by itself from the tail of one
  and the head of the next (x-N.mkv), then ffmpeg's concat list reads
  segment-minus-its-ends, cross-fade, segment … into the one quality encode
  with the layers over it. Do not fold it back into one command. Peak about
  390 MB. A zoom is zoompan on the photo at twice the frame's size; a pan is
  a crop slid across the photo at twice the height, then halved (the half
  pixels keep slow movement smooth). Colors go through RGB to BT.709.
- **A background job, never the request:** `video_export.php` POST writes
  CREATIVES_DIR/video/admin-<user id>/jobs/<id>/job.json and starts
  `cron/video_job.php <folder>` detached (not on the crontab); the page asks
  `?job=` every two seconds and then plays `?job=&file=1`. One video at a
  time (a lock, CREATIVES_DIR/video/.lock). The worker raises its own
  oom_score_adj, so if memory runs out it is the video that stops, not
  Apache; a worker that is gone reads as failed (its pid is in status.json).
  Jobs are kept a week. The worker runs from the command line, where /tmp
  is not Apache's private one: Chromium's home is the job folder.
- `video_clip.php`: a clip arrives in 4 MB pieces read from the request body
  (PHP's limits here are 2M a file, 8M a post), each piece checked to begin
  where the file ends, the CSRF token in the X-CSRF-Token header; the last
  piece is checked with ffprobe. The preview plays the uploaded file itself:
  a format the browser cannot play (HEVC in some) previews black and still
  exports.
- ffmpeg 5.1 is Debian's package (`apt-get install --no-install-recommends
  ffmpeg`, 2026-11-26, new packages only).
- Timings on the server: 5 photos + card (18.6 s) in about 90 s; 6 listing
  photos (21.6 s) in 98 s; a 12 s clip from 4K in 40 s.
- Harness: `php tests/render_video_sample.php <outdir> [--photos=N]
  [--motion=] [--all] [--no-end] [--clip=file] [--blur] [--html]` on the
  server; it exits 2 when the frame count is not the timeline's. Headless
  Chromium's virtual time does not advance CSS animations: to look at the
  preview at a moment, pause `document.getAnimations()` and set
  `currentTime`.
- Checked from the command line as www-data with a stand-in session (the
  page, a real job for 221 Wrights Rd, the upload in pieces). **Not yet
  walked in a browser by anyone signed in.**
- Known: Aspen's board photos carry the board's watermark, which a 9:16
  crop cuts into. Not built: a team or
  location video, saved videos on the Weekly Plans, a bigger server for
  several videos at once.

### Digital Ads (PROTOTYPE, super admin only, 2026-11-09)

**Its own area since 2026-11-18** (Nikki: "move this Digital Ads section out
of Social Media and into its own section in Admin ... It doesn't belong in
Social Media"): a Digital Ads card on Admin Home (`index.php`, super admin),
no card on social_media.php, and `template_ad.php` has no Social Media
button and marks no nav link. It still passes `plan_gate()` and borrows the
plan tools' listings, brokers and photo endpoint (inc/plan.php): shared
code, not a place in Social Media. Where the notes below say "a card on
social_media.php", that is how it started.

Nikki's question: could the portal replace InDesign for the newspapers' web
ads (Vail Daily, Aspen Daily News: property ads as 2 to 5 slide animated
GIFs, corporate ads as single JPGs, every file under 1 MB; the current set
is in `Mont Haus Master/Advertising/Nov Current Ads`)? Verdict: yes as a
hybrid, the portal for the recurring property and RoS sets in the standard
sizes, InDesign for one-offs. The prototype, a card on social_media.php
("Digital Ads (prototype)"; `plan_gate()`, so super_admin):

- `template_ad.php` + `inc/ads_body.php`: the slides previewed across the
  top at the ad's proportions (click one to work on it), the controls under
  them: the listing (plan_listings(), the whole feed), the broker (auto from
  the listing's agent words until picked by hand, `ads_agent_for_listing()`),
  a file-name prefix (the outlet: VD, ADN) and seconds per slide; the words
  (headline slide 1, Enter = second line, blank = the short address leads;
  slide 2 = a second headline + the price line, blank = the price leads; slide
  3 = Presented by: headshot, name, phone from `cell_phone` else
  `mls_phone`, monthaus.com); the photos (plan_photos.php?kind=property, a
  click puts the photo on the ACTIVE slide, badges show which slide uses
  which, one framer with drag + zoom per slide, posted BY KIND:
  `photo[headline]`, `zoom[price]` …) and a panel texture (ads_textures(),
  stock photos ghosted grayscale behind the words; the InDesign ads use a
  mountain photo the same way).
- `inc/ads_render.php` (standalone): the marquee first (the other six sizes
  came on 2026-11-11, see below). **Photo width is a choice (Nikki, same day:
  "more of the photo, don't just split in half"):** `ads_shares()` Half /
  More photo (58 %, the default) / Most photo (65 %), `share` on the form;
  the words' column scales its type down as it narrows (`$k`). A fade of
  the photo's edge into the panel was tried and dropped the same evening
  (Nikki: "don't love the blur, hard line is fine"). **Two
  brokers (same day):** `agent2` on the form, `agents` (one or two) in the
  ad; two stack as rows (headshot 70 px, name, phone) under one Presented
  by line, and the logo becomes the small M mark upper right, because the
  full stack has no room beside two names at the wider photo widths.
  Photo left, charcoal panel right
  (`ads_palette()`: the website's footer #2b3038, light slate #aebbcc for
  the capitals, Jost), headline 300 weight fitted by length, address in the
  short form + city in spaced capitals (`ads_address_caps()`), "5 BEDS | 6
  BATHS | 3,074 SF" (`ads_specs_caps()`), the white stacked logo lower right.
  The export reads the logo, the texture, an upload and the headshot from
  disk (file://): the https logo came up as a broken image in the first
  server render.
- `inc/ads_export.php` (standalone): `ads_export_png()` is the Instagram
  export's Chromium command with the ad's window size and a device scale
  factor (same lock); `ads_build_gif()` is Imagick: each frame quantised
  (dither), the hold in 1/100 s, iterations 0 (loops for ever),
  optimizeImageLayers; `ads_export_gif()` tries 256, 192, 128, 96, 64
  colours until the file is under ADS_GIF_MAX (1,000,000 bytes) and reports
  what it landed on; `ads_export_slides_zip()` writes each slide at 2x
  (1940 x 500) as a quality-92 JPG into a ZIP, for Photoshop (Nikki: "so if
  I choose I can port into Photoshop for gif creation").
- `ad_render.php` (one slide as HTML), `ad_export.php` (`export` = gif |
  slides; `probe` = 1 → JSON with the bytes, colours and whether it fits,
  for the Check GIF size button; copies kept under
  CREATIVES_DIR/social/admin-<user id>/). Files are named
  `{prefix}_{short-address-slug}_{size}.gif` / `_slides-2x.zip`.
- Harness: `tests/render_ads_sample.php [outdir] [base] [--gif]`; with --gif
  on the server it makes the PNG frames, the GIF and the ZIP (3 frames 4.5
  s, GIF 5.5 s, ZIP 6 s on 2026-11-09; a 3-slide marquee is about 470 KB at
  256 colours).
- **Seven sizes (2026-11-11, Nikki: "let's see the other sizes before I make
  any more design decisions").** `ads_sizes()` in inc/ads_render.php is the
  whole design per size, arranged as her InDesign set arranges each: three
  layouts, `side` (photo left, panel right: 970x250 Marquee, 728x90, 320x100,
  320x50), `top` (the panel across the top, the photo under it: 300x250) and
  `tri` (a photo either side of the panel: 970x90, 1920x400 Impact); then
  the type sizes, which lines each slide carries (the strips set the
  headline on ONE line; the 320x100 drops the address; the 320x50 carries
  two lines only, so its price slide always leads with the price,
  `price_leads`), where the logo sits, and the Presented by slide for one
  broker and for two (on the 320x50 the headshot(s) take the photo's place,
  `head_photo`; the marquee alone swaps the stack for the M mark with two
  brokers). The headline config key is `hl`, because `h` is the height (the
  clash blanked every size once). Type that has no steps of its own is
  fitted to its column by estimate (`ads_fit()`: characters x size x a
  per-weight width measured on the marquee). The Photo width choice applies
  to the marquee only. The two-sided sizes take a second photo per slide
  (`photo2[kind]`, `zoom2`, `fx2`, `fy2`; blank = the first again; a fresh
  listing puts photos 4 to 6 there). One framing per photo carries to every
  size.
  - **Chromium and short windows:** a headless window under about 100 px
    high comes back blank but for a sliver (728x90, 970x90, 320x100 did;
    320x50 did not), so `ads_export_png()` never opens one smaller than
    600 x 400 and crops the picture back with Imagick.
  - **Fitting 1 MB:** `ads_gif_steps()` tries 256, 192, 128, 96, 64 colours
    with dither, then 128, 64, 32 without (far smaller, banding in skies).
    Only the Impact needs it: 904 KB at 192 colours for 221 Wrights Rd,
    954 KB at 64 without dither for the harness's six stock aerials; every
    other size is under 525 KB at 256.
  - **The page** (inc/ads_body.php): size pills (All sizes + the seven) and
    slide pills above the previews. All sizes shows the chosen slide in
    every size, each at life size or smaller (click one to open that size);
    a single size shows its slides one under another. Left / Right picks
    which photo the tiles and the framer work on. Downloads: all sizes as
    one ZIP of GIFs with sizes.txt (`ads_export_all_zip()`, about 50 s;
    `export` = all), or one size's GIF, 2x JPG slides or weight check.
  - Harness: `tests/render_ads_sample.php [outdir] [base] [--png] [--gif]
    [--all] [--size=]`, every size and slide, the two-broker and
    blank-headline variants.
- **Full Bleed is the property ads' layout (2026-11-18).** Nikki asked for
  new layouts ("think outside the box design wise"); six concepts were shown
  at the marquee and the rectangle (Full Bleed, Lower Third, Paper,
  Diagonal, Mosaic, Monogram: boards in `Mont Haus Master/Advertising/Layout
  concepts 2026-11-18/`, code in commit d2f1be9) and she chose one: "Let's
  go with the Full Bleed. Some adjustments may have to be made for
  readability on the really small ads." The other five were removed.
  `inc/ads_styles.php`: `ads_styles()` = Full Bleed (`bleed`,
  `ADS_STYLE_DEFAULT`) and Classic (her InDesign set's layouts, above);
  `ads_render_frame()` hands a `bleed` slide to `ads_render_style()`. The
  photo is the whole ad; the words sit on a soft scrim in the website's
  serif (Cormorant Garamond) over a thin slate rule and the capitals; the
  white logo in a corner. **All seven sizes**, the whole design per size in
  `ads_bleed_sizes()`. For readability as the ad shrinks: the serif goes
  from weight 500 to 600; the scrim reaches further across (the two mobile
  sizes keep about a quarter of it at the far edge, with a second small
  scrim behind the logo); the lines under the headline drop away as
  Classic's do (strips: one-line headline, address, specs; 320x100: two-line
  headline + specs; 320x50: two lines, the price slide leads with the
  price and "9 BD | 12 BA | 9,768 SF"); the rule goes below the rectangle.
  The serif is set with LINING figures: Cormorant's own numerals are
  old-style and "970 Powder Ln" read as "97o". Serif type is fitted at .45
  em a character (.47 at weight 600; at .41 a headline broke mid-word); two
  typed headline lines never wrap into three. Presented by: headshot +
  label, name, phone, site on the large sizes; the strips put two brokers
  side by side; on the 320x50 the headshot(s) sit flush left at full height.
  Full Bleed uses one photo a slide (no right-hand photo), no Photo width
  choice and no panel texture: the page hides those three controls unless
  Classic is picked, and frames the photo in the whole ad. A Layout pill
  row (Full Bleed, Classic) sits above the sizes. File names carry the
  layout only when it is not the default (`..._classic_970x250.gif`). GIFs
  for 970 Powder Lane, three slides: 22 KB to 437 KB at 256 colors, the
  Impact 935 KB at 128. Harness: `--styles` renders Full Bleed at every
  size (`--classic` adds Classic's marquee and rectangle). Boards of every
  size: `Mont Haus Master/Advertising/Full Bleed all sizes 2026-11-18/`.
- **gifsicle packs a GIF that is over the cap (2026-11-28, Nikki asked for a
  "really good" GIF compressor in the tool).** The online compressors are
  gifsicle's lossy mode behind a form, so it runs on the box instead:
  `/usr/bin/gifsicle` (Debian's 1.93, `apt-get install
  --no-install-recommends gifsicle`), `ADS_GIFSICLE` and `ads_gif_lossy()`
  in inc/ads_export.php. **A file that fits as Imagick made it is left
  alone**; one that does not is tried at 256 colors with `--lossy` 20, 40,
  60, 80 before any colors are given up, then the old color steps at 80
  (`ads_gif_steps()` is now [colors, dither, lossy]; without gifsicle the
  old steps run). The weight check reads "256 colors, compression 40".
  Measured on 970 Powder Lane, three slides: lossy 40 takes about 30 % off
  a 256 color GIF and 80 about 45 %; plain `-O3` gains nothing over
  Imagick's optimizeImageLayers. The Impact: 900 KB at 256 colors,
  compression 40 (Full Bleed; was 935 KB at 128 colors, a mottled scrim),
  974 KB the same way in Classic. Compressing the sizes that already fit
  was left out on purpose; lossy 40 on all of them is the change to make
  if a paper lowers its cap.
- **Compress your own GIF (2026-11-28, Nikki: "an uploader so I can add a
  gif I've created myself on my computer"; that evening: "move this tool to
  the landing page for Digital + Print").** A card beside Digital Ads in
  the Digital group of `digital_print.php`, the tool itself and not a link,
  super admin only (`inc/ads_compress_body.php`, its own `gc-` styles; it
  sat under the builder on template_ad.php for an hour). Upload a GIF, How
  much to take off (`ads_shrink_levels()`: Enough to fit under 1 MB, Light,
  Medium, Strong), then what it weighed and weighs, the GIF itself and
  Download the smaller GIF (`{her file name}_small.gif`). `ad_compress.php`
  (multipart POST, plan_gate(), up to `ADS_UPLOAD_MAX` 20 MB; PHP on the
  box takes 25 MB a file) reads the upload, checks it is a GIF
  (`ads_gif_facts()`), runs `ads_gif_shrink()` and sends the bytes back
  with X-Ad-* headers, or JSON {error}. Fit = left alone when already under
  1 MB, else the lightest of: repacked with nothing lost, lossy 20 to 200,
  then 128 and 64 colors as well; Light / Medium / Strong = lossy 40 / 80 /
  120 whatever it weighs. Changing the choice runs the same file again. A
  copy of each smaller GIF is kept under CREATIVES_DIR/social/admin-<user
  id>/. It only compresses: the upload is not brought into the builder (no
  resize, no slides). A 1.8 MB three-frame Impact comes back at 995 KB
  (compression 80, 2.4 s); a 17.5 MB thirty-frame one stops at 4.1 MB after
  70 s and the page says it needs fewer frames.
  - **Her first try on the live page failed and was never explained:** the
    page said only "The GIF did not come back", Apache logged the POST as a
    200 of 347 bytes (headers and no body, without even PHP's session
    headers) and the error log had nothing; the same endpoint then took a
    1.8 MB and a 17.5 MB GIF correctly over HTTPS. Claude's reading, not
    proven: the upload broke off on the way up. Since then the page reads
    the file into memory before sending (a file the browser cannot read,
    one still in iCloud, is said so), sends it by XMLHttpRequest with the
    percent uploaded, and names what failed (connection dropped, signed
    out, the server's answer and its status); every refusal in
    ad_compress.php goes to the error log with the body's size. **If it
    fails again, the message on the page and `grep ad_compress` in
    marketing_error.log and marketing_access.log are where to look.**
  - Tried over real HTTP uploads two ways: `php -S` on the server's
    loopback with a prepend file standing in for the sign-in and a mirror
    folder of symlinks holding the changed files (an SSH tunnel brings it
    to a browser), and against Apache itself with a session file written
    for the test as www-data and removed straight after.
- **Full Bleed as InDesign files (2026-11-18, Nikki: "export the files/sizes
  you just created ... as an InDesign idml file so I can tweak locally").**
  `tests/export_ads_idml.php <outdir> <links-uri>` (run on the server) writes
  one IDML per size, each with four pages (headline, price, one broker, two
  brokers) of the 970 Powder Lane sample, everything native and editable: the
  photo in a full-page frame, the scrims as rectangles in the swatch MH Scrim
  Ink with Gradient Feathers whose stops are the web version's, live text in
  paragraph styles (Ad Headline, Ad Details, Ad Price, Ad Label, Ad Name, Ad
  Phone, Ad Site), the rule as a 1 px rectangle, her own vector logo
  (MH-stack-logo_white_1.ai) placed, headshots in frames. **No layout is
  redone by hand:** each slide's HTML is opened in headless Chromium with a
  script that reads every element's box, type and first BASELINE
  (`--dump-dom`), and a text frame's first baseline is fixed there
  (FirstBaselineOffset FixedHeight) with each paragraph's leading the
  measured distance from the baseline before it. The package is
  `tests/idml_skeleton/` (the Resources, parent spread and XML of an IDML her
  InDesign exported, the one the Market Snapshot IDML was built on) plus the
  spreads and stories. Learned: `PagesPerDocument` stays 1 (4 added three
  blank pages in front); the parent pages are resized to the ad; spaces are
  collapsed as the browser draws them; the board's JPEGs are 96 ppi, so an
  image's GraphicBounds are pixels x 72 / ppi; a Gradient Feather's Angle is
  0 to the right, 90 up, 180 to the left, GradientStart in spread
  coordinates. **Checked in InDesign 2027 on her Mac** by AppleScript `do
  script` (each IDML opened with no window: 11 links normal, no font
  missing, nothing overset, pages exported as JPGs and compared with the web
  slides), which then wrote the delivered files itself: `Mont Haus
  Master/Advertising/Full Bleed InDesign/` holds the seven `.idml`
  (InDesign's own export) and `.indd` and the `Links` folder. The first
  `do script` waits on macOS's Automation prompt until she allows it.
  Cormorant Garamond is on her Mac through Adobe Fonts, Jost as installed
  files. **InDesign quirk:** an IDML whose page is 50 px high reopens with a
  Document Setup height of 15552 pt (its own export does too) while the
  pages stay 320 x 50; the .indd is right.
- **Editing in the tool (2026-11-28, Nikki: "I'd love to be able to do all my
  editing in our system").** The photo picker is three kinds under folding
  headers (`drawTiles()` in inc/ads_body.php): the listing's own (open),
  Your photos (open once one is on a slide or just added) and the stock
  library by area (every area shut); `openGroups` remembers what she opened
  across a redraw. A drop zone under the grid adds her own (the Instagram
  tools' uploads: `social_upload.php` / `social_delete.php` with
  `?preview=admin`); a new one goes on the slide in hand, and
  `loadPhotos(true)` redraws without resetting any slide. **Gradient behind
  the words** (Full Bleed only): Size and Strength sliders, `scrim_size` 40
  to 160 and `scrim_strength` 0 to 150 (both 100 = as designed), for the
  whole ad; in `ads_render_style()` size multiplies every stop's position
  and strength every stop's opacity (the logo's small scrim takes the
  strength only). Reset appears once either has moved. The InDesign export
  does not read them.
- **Classic's Photo size, every size (2026-11-28, Nikki: "control (or
  slide?) the size of the image on the Classic style regardless of ad size
  (i.e., Leaderboard)").** The Half / More photo / Most photo pills moved the
  marquee alone, so on any other size they did nothing. Now a slider under
  Photos: on one size it sets that size's photo, on All sizes it moves every
  size together; Reset puts back the design. The value is a per cent of the
  DESIGNED photo (100 = as designed, drawn to the designed pixels), one per
  ad size, posted as `psize[size]`; `ads_photo_pct()` turns it into the
  photo's share of the ad and keeps it within `ads_share_limits()` (per cent
  of the width; of the HEIGHT on the rectangle, whose panel is on top; each
  photo on the two-photo sizes), and `ads_geometry()` takes that share. The
  limits were checked at both ends with a two-line headline and a broker
  slide; widen one only after rendering it. `ads_shares()` and
  `ADS_SHARE_DEFAULT` remain as the marquee's designed 58 %. Full Bleed has
  no panel and no such slider.
  **The share is shown, with fractions to aim for (same day: "a way to see
  when I hit 50% or 33% of the width").** On one size the slider is in per
  cent of the AD (its limits are that size's), and the label reads the
  photo's share: "37.9% of the width", "1/3 of the width (33.3%)", "of the
  height" on the rectangle, "each photo" on the two-photo sizes. Marks for
  1/4, 1/3, 1/2 and 2/3 sit under it, only the ones the size has room for:
  a click sets the fraction exactly, the slider catches on one within 0.8,
  and the mark in use is filled. `psize` is posted to two decimals so a
  fraction lands on the pixel (half of 728 is 364). On All sizes the slider
  stays a per cent of the design, and a mark goes to every size with room
  for it.
- **Slide 3 is editable (2026-11-28, Nikki: "give me the option to edit the
  3rd slide with the headshots").** A block under the Slide 3 tick box
  (`.ad-pb` in inc/ads_body.php; the hidden `pb_form` says the block was
  posted): `pb_label` (the text above the name, default "Presented by") and
  `pb_site` (the website text, default "monthaus.com"), each blank = left
  out; `pb_name[1|2]` and `pb_phone[1|2]` (the name and phone as they read,
  blank = the chosen broker's, shown as the placeholder); `pb_heads` (show
  the headshots) and `pb_head_size` (50 to 140 per cent of the designed
  headshot). `ads_from_request()` builds the agents from the two slots and
  hands both renderers `$ad['pb']` = { label, site, heads, head_scale };
  with no `pb` an ad renders as designed (harnesses, the IDML export).
  A name or phone only changes how a CHOSEN broker reads; with None its
  boxes are off. (A name with no broker made a slide of its own for a few
  hours; she dropped it the same day: "that really isn't going to be a
  thing".) With the headshots off their room goes to the name, and on
  320 x 50 the photo stays.
  **The headshot stops growing where it would collide.** Classic:
  `$presRoom()` in `ads_render_frame()` works out the room the name, phone
  and website text have beside a headshot of a given size (less for a line
  level with a logo that sits lower right) and whether two rows fit the
  panel with air above and below; the size steps down until they do, never
  below the designed one, then phone and website text are fitted to their
  room. Full Bleed: capped to the ad's height less 7 per cent top and
  bottom (two brokers one above the other count the text above them and
  the gaps). The sizes that carry no text above the name or no website
  text by design still carry none. Checked on sheets of eight cases at all
  seven sizes in both layouts (own text + largest headshot, none + smallest,
  headshots off, team alone, team + broker, two at the largest, both as
  designed).
- **The page: a card a slide, its preview just above its text
  (2026-11-28, Nikki: "have the Text cards broken up by Slide with the
  preview just above, so as I'm editing and resizing the headshots etc I get
  a visual of what's happening without having to continuously scroll up and
  down").** inc/ads_body.php: the Layout and size pills, the Listing card
  (listing, prefix, seconds), then two columns. Left (`#adSlideCol`): one
  `.ad-slide` card a slide (Headline; Headline + price; Presented by, which
  now holds the two broker dropdowns too), each with its own
  `.ad-stages[data-slot]` above its fields, then Download. Right
  (`.ad-side`): the Photos card, which follows the page down (sticky, its
  own scroll); its "Photo for" pills (`#adSlides`) choose the slide the
  photo tools work on, and so does a click on a preview or working in a
  slide's card (`setActive()`). One size in view: each card shows its slide
  at that size, and the preview stays under the header while the card
  scrolls (`.ad-col.one .ad-stages` is sticky). All sizes: each card shows
  its slide at every size, at one scale, the wide sizes first
  (`orderAll()`, `scale()`); that is seven previews a card, so it is for
  looking over, and a click on one opens that size. The page opens on
  970 x 250, not All sizes, so a preview and its text share the screen.
  `update(kind)` redraws one slide's previews, `update()` all of them; each
  preview keeps its own request counter (`_seq`); `buildStages()` rebuilds
  a card's previews only when the size, the layout or the slide being on
  changes (`data-sig`). A card's chip says "Slide n" by the slides in use,
  or "Off".
- **Up to five slides, three kinds of content slide (2026-11-29, Nikki: "the
  option to add more slides, up to 5 total. I should be able to have just
  image slides with no text (but logo) and be able to keep the same format
  as the slides prior").** The form has five content SLOTS, c1 to c5
  (`ADS_SLOTS`), then Presented by, `ADS_MAX_SLIDES` (5) in all. Each
  content slide is a Headline, a Headline + price or Image only (`kind[slot]`,
  `use[slot]`); every field a slide has is `name[slot]` (headline, price,
  line1, line2, l1on, l2on, photo, zoom, fx, fy and the right-hand photo2 …),
  with `photo[agent]` … for Presented by. This replaces the three fixed
  slides posted by kind; `ads_from_request()` still reads a page opened
  before the change (no `kind` array = the old fields). On the page
  (inc/ads_body.php) the used slots are always c1..cn: "+ Add a slide"
  fills the next one (it starts as Image only), "Remove this slide" moves
  the later ones up (`copySlot()`), and c1 cannot be removed. The script
  speaks of slots (`on(slot)`, `kindOf(slot)`, `visible()`), never kinds.
  A fresh listing's photos go to c1, c2, Presented by, then c3 to c5, in
  feed order. A five-slide GIF fits: 649 KB at 970 x 250, 951 KB on the
  Impact (with compression), measured on the live feed.
  **Image only** (`kind` image): the photo across the whole ad with the
  logo, no text and no gradient but the small shade in the logo's corner.
  One drawing for both layouts (`ads_render_style()`); Classic hands it
  over with `_logo` = where Classic keeps its logo
  (`ads_classic_logo_spot()`), so the logo stays put from slide to slide.
  On Classic's two sizes with a photo either side (970 x 90, the Impact)
  the logo is in the middle of the ad, so on these slides it sits at the
  right instead and does move.
- **The text under a headline is hers (2026-11-29: "the ability to edit the
  lines below the headline").** Two boxes a slide: `line1` stands in for the
  address, `line2` for the beds, baths and square feet (on a price slide the
  second text is the price, which has its own box). **Each box holds what
  the listing gives, to edit** (the same day: "let me edit what is there by
  default (i.e., if I want to just spell out Street instead of st)"): the
  page fills them from the option's `data-addr` / `data-specs`
  (`ads_address_caps()`, `ads_specs_caps()`) whenever the listing changes.
  Left as it is = the listing's own text (the smallest sizes shorten the
  details in Text 2; the strips no longer drop the town, see below);
  edited = her text on every size that shows it; emptied = none; Reset (on a
  box she has changed) puts the listing's back. `ads_from_request()` tells
  "left as it is" by comparing the posted text with those two functions, so
  a frame carries `line1` / `line2` null = the listing's, '' = none, else
  her text (both renderers). The hidden `lines_form` is 2 for this form
  (1 = the few hours when the boxes started blank with a tick each).
- **Presented by with no photo (2026-11-29: "if there are two brokers, the
  headshot etc are way too small as-is. Without a photo they can be spaced
  horizontally not vertically").** A tick on that slide (`pb_nophoto`, a
  frame's `nophoto`): the slate with the ghosted texture across the whole
  ad and the brokers side by side, far larger. One drawing for both layouts,
  `ads_render_presenters()` in inc/ads_styles.php with its own per-size
  table `ads_presenter_sizes()` (row = headshot beside the name; cols =
  headshot above it, the rectangle; flush = headshots at full height, the
  320 x 50); the names are serif in Full Bleed, sans in Classic. Her text,
  headshot switch and headshot size apply; the headshot is capped by the
  ad's height and never squeezes a name below four fifths of its size. The
  texture dropdown shows for Full Bleed too while this is ticked.
- Also 2026-11-29: the headline boxes have no example text in them, and the
  prefix box is labeled "File name prefix".
- **Every slide is one plain form (2026-11-29, last word that day: "don't
  worry about explaining what is what and over managing the form. Let's keep
  it simple: option for Image only, option for logo or no logo, Headline,
  Text 1, Text 2").** This replaces the kind pills, the price box, the
  Reset links and every note on a slide's card described above. A content
  card has two ticks, `image[slot]` (Image only) and `logo[slot]` (Logo, on
  to begin with), and three boxes: `headline[slot]`, `line1[slot]` (Text 1)
  and `line2[slot]` (Text 2), both filled with what the listing gives.
  `kind[slot]` is now a HIDDEN field that says only whether Text 2 is the
  price: the second slot starts as `price` (its Text 2 starts as the list
  price, the option's `data-price`, and is drawn as the price), every other
  as `headline` (Text 2 starts as the beds, baths and square feet). The
  server makes a slide `image` when its tick is on. A blank headline still
  lets the address (or, on the price slide, Text 2) lead as the headline.
  **No logo**: a frame's `logo` false leaves the logo out, and in the
  full-photo drawings its corner shade too (all three drawings; Presented
  by has the tick as `logo[agent]`). Presented by is as plain: Use this
  slide, No photo, Logo, Headshots, Headshot size, the two brokers, Text
  above the name, Website text, and each broker's Name and Phone, whose
  boxes hold the profile's and start afresh when the broker changes. On a
  card, do not add explanatory notes or "blank = …" labels back.
  `lines_form` is 3 for this form; `ads_from_request()` still reads 2 and 1.
- **Name size on Presented by, each ad size its own (2026-11-29: "control
  over the font sizes ... for the Agent Names. I want these a little bigger
  but will need to be able to adjust depending on ad dimensions").** A
  slider beside Headshot size, 70 to 160 per cent of the designed name. It
  works on the ad size in view and is labeled with it ("Name size,
  Marquee"); on All sizes it moves every size. The form holds one hidden
  `pb_name_size[size]` a size; the ad carries `pb.name_scales[size]` and all
  three Presented by drawings read it through `ads_name_scale()`. A larger
  name still obeys the room: it is fitted to its width as before, never
  grows taller than the ad or the panel holds, and in Classic never pushes
  the phone into the logo. On the no-photo slide a larger name comes before
  the headshot, which gives way down to three quarters of its designed size
  (two brokers on the marquee: free to about 110 per cent, then the
  headshots shrink, and nothing more past about 125). Only the names: she
  asked for no other text size.
- **The exports start from masters (2026-11-29, Nikki: "the current export
  looks terrible ... max out the quality of the GIF with finer steps. Give me
  hi-res JPGs to download (no file size limit). The current 2X are still
  pixelated", then "build these at really high (almost print) resolution and
  then we can reduce from there when compressing and saving as GIF").**
  inc/ads_export.php. An export draws each slide LARGER than the ad, with
  the listing photos at the board's full 2048 px (`ads_for_export()`; the
  preview asks img.php for 1600): `ads_masters()`.
  **JPGs**: the masters at `ADS_SLIDE_SCALE` = 4 (3880 x 1000 for the
  marquee, 7680 x 1600 for the Impact), quality 95, no color subsampling,
  tagged 300 px an inch, in `{name}_slides-4x.zip`; about half a minute.
  A listing photo is 2048 px wide at most, so type, logo and headshots are
  sharp at 4x and the photo is as sharp as the board's file allows.
  **GIF**: masters at `ADS_GIF_SCALE` = 2 scaled down to the ad (4x gave
  the same GIF, measured, for four times the drawing), then each frame gets
  its OWN 256-color palette with error-diffusion dither from ffmpeg
  (`ads_quantize()`: palettegen stats_mode=single + paletteuse sierra2_4a),
  the frames are joined and packed without loss by gifsicle
  (`ads_join_gif()`), and only a file over the cap is put through
  gifsicle's lossy mode at the LIGHTEST level that fits, found to the single
  step by halving (`ads_gif_fit()`, 1 to 200); fewer colors only when no
  level fits. What was wrong before: Imagick reduced the colors in LINEAR
  RGB (`COLORSPACE_RGB`), which crushed the dark tones and left grain, and a
  marquee used 379 KB of its 1 MB. Measured against the true-color slide
  (PSNR, lightly blurred): 36 dB before, 44 dB now. With five slides every
  size but the Impact fits with NO compression (marquee 945 KB). The Impact
  needs compression 17 with three slides and 132 with five, which shows; she
  said to leave it ("I can always manually create the impact or just do a
  single slide"), and choosing fewer colors or another dither there measured
  no better. Imagick's old ladder (`ads_gif_steps()`, now in sRGB) is only
  the fallback for a box without ffmpeg or gifsicle. Her own GIFs on
  ad_compress.php use the same finest-step fit. Samples:
  `Mont Haus Master/Advertising/Export quality 2026-11-29/`.
- **GIF at 2x, and the 1 MB cap on or off (2026-11-29: the leaderboard "still
  fuzzy ... what if we removed that 1MB limit just for experimenting").** At
  the ad's own pixels the GIF already matched the true-color slide with no
  compression (leaderboard 154 KB), so the cap was not the limit: the
  softness is 728 x 90 pixels shown on a high-density screen. Two ticks in
  the Download card (the hidden `gif_form` says they were posted): "GIF at
  2x" (`gif_scale` 2: the GIF at twice the ad's pixels, drawn at 2x and
  kept, file name `…_728x90@2x.gif`; never the Impact, `ads_gif_scale()`)
  and "Keep under 1 MB" (`gif_cap`, on to begin with; off = 256 colors and
  no compression whatever it weighs). At 2x, measured: three slides fit
  untouched at every size but the marquee (leaderboard 527 KB; marquee
  1.98 MB, or compression 30 under the cap); five slides fit untouched at
  300 x 250, 728 x 90 and the two mobile sizes, 970 x 90 needs compression
  5, the marquee is 3.5 MB and not worth capping. Whether each paper's ad
  server takes a 2x file for a 1x slot is theirs to say: not yet asked.
  **2x UNDER 1 MB IS THE DEFAULT since 2026-11-30** ("Vail Daily and Aspen
  Daily have both confirmed they can accommodate 2x sizes. So, let's build
  this as the default. Of course, it still needs to stay under 1MB"). Vail's
  spec sheet lists the 2x files by their pixels (Marquee 1940x500, Big Box
  600x500, Leaderboard 1456x180, mobile 640x100; Sticky TBD), each exactly
  twice ours. Both ticks start ON; a post without `gif_form` is 2x under the
  cap (`ads_from_request()`); the Impact is still made at its own size. A
  saved ad from before (snapshot `v` 1) opens with both ticks at the
  default, whatever it was saved with (one of hers had the cap off from the
  experiments); `v` 2 keeps what was saved. Measured again at 2x under the
  cap, three to five slides, both layouts: every size is 256 colors with no
  compression, or a trace (970 x 90 at five slides: 5 to 13), except the
  Marquee, which takes compression 50 to 70 at three slides, 85 to 140 at
  four, and fewer colors at five (128 or 64). Looked at closely the type
  stays sharp and the grain shows only in dark areas, so there is no
  falling back to 1x. Five slides at 2x take about 10 s a size, the Marquee
  up to 70 s.
- **The GIF is sharpened as it is reduced (2026-11-29).** Aspen Daily News
  and Vail Daily take a GIF at the ad's ACTUAL dimensions only (Nikki: "old-
  school"), so 2x is no use for them (the tick stays, harmless; BOTH PAPERS
  SAID YES TO 2x on 2026-11-30, see the bullet above). At actual
  size ours measured as sharp as her InDesign leaderboard; what was left to
  gain is an unsharp mask after the reduction, as Photoshop's Bicubic
  Sharper: `ADS_SHARPEN` in inc/ads_export.php, applied by
  `ads_scale_down()`. She chose from four samples: MEDIUM on every slide
  but Presented by, which takes LIGHT ("the medium sharpening looks good on
  everything except the last slide ... the names are fuzzier"). Strong
  outlined the letters. It costs about 2 per cent in bytes: five slides
  still fit uncompressed at every size but the Impact (marquee 982 KB). Not
  applied to a 2x GIF (nothing is reduced) or to the JPG masters. Not yet
  done, offered: larger, bolder small text on the strips (ours is about
  10 px, her InDesign ads' 12).
- **The background behind the slate is hers to choose, and it keeps its place
  (2026-11-29).** The picture ghosted on the slate (Classic's panel, and the
  no-photo Presented by slide in either layout) was a dropdown of nine
  stock photos; now it is a slot of its own, `bg`, in the photo picker
  ("the option to choose the background behind the slate. This way I can
  choose which mountain we see quietly in the background"): a "Background"
  pill beside the slides' in "Photo for" (shown while a slate is in the ad,
  `bgOn()`), then any tile (stock, her own, the listing's), zoom and drag
  as for a slide, and "No background". Posted as `photo[bg]`, `zoom[bg]`,
  `fx[bg]`, `fy[bg]` ('none' = the plain slate); the ad carries
  `texture_url`, `texture_file`, `texture_fit` and both renderers draw it
  through `ads_texture()` in inc/ads_render.php. An ad without them (a
  harness, the IDML export) still names one of `ads_textures()`. A tile in
  use as the background is badged BG. Another listing keeps the background
  unless it was that listing's own photo.
  **On Classic's no-photo slide the picture sits in the panel's own box**
  (`_panel`, handed over by `ads_render_frame()`), exactly where and at the
  scale the other slides have it, with the plain slate behind the brokers
  ("so there's no weird jump ... it can be solid behind them"). Where that
  box stops short of the ad's edge (the sizes with a photo either side, the
  rectangle's top band) it fades into the slate. Full Bleed's no-photo
  slide keeps the picture across the whole ad: it has no panel to match.
- **The background's own gradient (2026-11-29: "a slider to control the
  background gradient size and strength. This could change depending on the
  photo selected").** Two sliders shown with the Background pill, as Full
  Bleed has for its scrim: `bg_size` (40 to 160) and `bg_strength` (0 to
  150), the ad's `veil_size` and `veil_strength`, drawn by `ads_veil()` in
  inc/ads_render.php (Classic's panel and both no-photo slides): size moves
  the veil's stops along, strength multiplies how much slate covers the
  picture (0 = the picture at its own faintness, no veil). Under 100 the
  no-photo slide also fades the picture in at the panel's left, where the
  brokers' plain slate begins. Same day: Classic's slider reads "Photo size:
  all slides" (", all sizes" on All sizes) and is hidden while the
  Background is in hand.
- **Sharpening is OFF again (2026-11-29, evening).** After a few hours of
  medium she found the text no better at actual size ("I'm still not happy
  with the way the text is rendering on the gif. 2X looks great ... let's
  remove that sharpening or lessen it for now. I don't think it's working"):
  `ADS_SHARPEN_USE` in inc/ads_export.php is '' for both kinds of slide (the
  strengths stay in `ADS_SHARPEN`). Tested the same evening and ruled out:
  Chromium's font hinting and subpixel positioning flags, and drawing at 1x
  instead of reducing from 2x; all six came out alike at 728 x 90. What does
  read crisper at actual size is HEAVIER TYPE (Classic's strip headline is
  Jost 300, strokes under a pixel wide): samples of four weights are in
  `Advertising/Export quality 2026-11-29/Type weight test 728x90/`. She has
  asked both papers whether they take a 2x GIF and expects a no.
- **Classic's small sizes carry heavier type (2026-11-29, her pick, "Option
  3").** Every size but the marquee and the Impact (`ads_is_small()` in
  inc/ads_render.php): the strips' headline is Jost 400 (was 300); the
  capitals under it, the price and the phone are 600 (were 500,
  `ads_small_weight()`) and a pixel larger; the brokers' names a step
  heavier (the numbers are in `ads_sizes()`; the no-photo slide's are in
  `ads_render_presenters()`, Classic only). The marquee and the Impact keep
  the thin type: they have the pixels for it. Full Bleed is untouched (its
  small sizes were already a 600 serif). Checked at all five sizes on every
  kind of slide, a long address included.
- **Saved ads (2026-11-29: "saving an ad for editing later. That would help
  me out a lot").** As the Video tool's saved videos: one JSON file an ad in
  the person's own folder, `CREATIVES_DIR/ads/admin-{user id}/saved/{id}.json`
  (id, name, saved, data), NO TABLE; `ads_saved_*()` in inc/ads.php, the
  endpoint `ad_saved.php` (list, read, save, delete; super admin). `data` is
  the FORM as the page holds it, written and read back by the page alone
  (`snapshot()` and `restore()` in inc/ads_body.php): every named field and
  tick, the layout and the size in view, the touched flags, and `own`, the
  boxes whose text was still the listing's or the broker's profile's own, so
  on opening those take TODAY'S (a new price, a new phone) and what she typed
  stays as typed. Nothing saved is trusted: the ad is still made from the
  posted form through `ads_from_request()`. On the page: a Name box with
  Save (over the ad in hand) and Save as new in the "Save and download"
  card; a "Saved ads" card at the top (hidden when there are none) with
  Open and Delete on each; an ad whose listing has left the feed is listed
  but cannot be opened. A new field on the form is saved by itself as long
  as it has a name; one that needs a default refreshed on opening goes into
  `ownDefaults()` and `restore()`. Nothing is saved automatically.
  **On the Digital + Print page too (the same day: "Show me my saved ads
  here on the landing page"):** the Digital Ads card on digital_print.php
  lists them under "Saved ads" (her own, newest first, `ads_saved_list()`),
  each a link to `template_ad.php?open={id}`, which opens the tool with that
  ad in it (`openSaved()` in inc/ads_body.php; the id then leaves the
  address, so a reload is a new ad). With a saved ad the card is a box of
  links, not one link. Deleting stays in the tool.
- **Text 2 reads the same on every slide (2026-11-29: "make the 3rd lines
  match across the slides. I like the white of the price on the second slide
  but it doesn't carry over to my newly created 3rd slide").** Text 2 is
  drawn white in the price's style whether it holds the price or the beds
  and baths, on every slide, in both layouts (Classic: the specs rows take
  the `price` class in `ads_render_frame()`, and that size is now fitted to
  the column like the capitals; Full Bleed: `$last` is always class `p` in
  `ads_content()`). Text 1 stays the quieter capitals. A slide she adds is
  still kind `headline` underneath (only the second slot's Text 2 STARTS as
  the list price); the look no longer depends on that. On the Marquee and
  the Impact (logo at the bottom right, text from the top) a long Text 2
  under a two-line headline comes down beside the logo and, in the larger
  type, ran into it: a row that reaches the logo's band is fitted to the
  room left of it (2026-11-30, `ads_render_frame()` after `$clearW`).
- **Text 1 shows as it reads in its box, on every size (2026-11-29: "why
  won't my address line actually show the city?").** The strips and the
  rectangle used to show an untouched address WITHOUT its town (`addr0` in
  Classic's `lines`, `rows0` in Full Bleed), and an address retyped in other
  capitals still counted as untouched (the comparison in
  `ads_from_request()` ignores case), so she could not get the city to show.
  Now every size that shows Text 1 shows the address with its town, as the
  box has it; to leave the town out she deletes it from the box. One
  exception stays: with a BLANK headline the address leads as the headline
  and an untouched Text 1 reads "ASPEN, COLORADO". In Classic a Text 1 too
  long for its column at the smallest type (a long address and town on the
  rectangle) breaks into two lines (`$capsWrap`) so it cannot reach the
  logo; the heavy capitals' width estimate was raised to .70 em with it.
- **The brokers' names are the headline's weight (2026-11-29: "the Names on
  the final slide look too bold now. Can you have that weight match the
  headline of the other slides?").** Classic, every size, with a photo or
  without: `ads_render_frame()` sets the name's weight from that size's
  `hl.weight` (400 on the strips, the rectangle and 320 x 100; 500 on
  320 x 50; 300 on the marquee and the Impact), overriding `nweight` in
  `ads_sizes()`; `ads_render_presenters()` does the same. This takes back
  the names' share of "Option 3" (they had gone to 500); the phone and the
  small text stay heavier. Full Bleed's names were already its headline's.
- **Listing Info (2026-11-29: "a Listing Info button that opens a modal with
  the details I can reference and copy as needed").** A button in the
  Listing card opens a window (`<dialog id="adInfo">`) with the address, the
  beds / baths / SF and the full description, each with a Copy button.
  `ad_listing_info.php?listing=` (super admin) returns them from
  `ads_listing_info()`: the description is the site's public remarks (the
  listings feed's photos scope), paragraphs kept.
- **What a listing starts with (2026-11-28).** The brokers
  (`ads_agents_for_listing()` in inc/ads.php, on each listing option as
  `data-agent` / `data-agent2`): a listing in a team's name starts with the
  team's first two members in the team's own order (Nikki: "for Weber Boxer
  Group the default should be Jonathan Boxer and Scott Weber"; the teams
  are the site's `MH_TEAMS`, read through `mk_site_teams()`, so a team's
  member order on the site decides who leads its ads). Any other listing:
  its list agent, then its co-list agent, each found by the board id on the
  listing (`ads_board_brokers()` reads agent_mls_ids, so "Emma K Casson" is
  Emma Casson), then any roster broker its agent text names. The file name
  prefix (`ads_prefix_for_listing()`, `data-prefix`): an Aspen MLS listing
  = ADN, a Vail MLS listing = VD, any other board = blank, and a blank
  prefix leaves the file name without one (Nikki: "any Aspen MLS listing =
  ADN; any Vail MLS listing = VD; other = blank"). By the listing's board,
  never its town. A broker or a prefix she set by hand stays when the
  listing changes (`agentTouched`, `prefixTouched`).
- Not built yet (the plan, if Nikki goes on): the RoS agents ad, the
  corporate single-image JPG ads with saved taglines, saved ad sets,
  attaching an export to the agent's placement on the Advertising tab, the
  parallax units (left in InDesign), and the mountain texture from the
  InDesign files (not in the repo; a stock photo stands in). Nikki has
  design decisions pending now that she can see every size.


## Content Library (2026-12-22)

Nikki, 2026-12-22: "a content library for myself and for the agents ... any
photos they upload on any template ... logos ... they can also upload more
things to this library from the content library page"; then "Share by
account. But also, this content library should include Video and yes should
be available on MH Send for emails and blogs (not necessary for B2Bs)."

- **One store, `inc/library.php`**: CREATIVES_DIR/library/{owner}/{photos |
  logos | video}/. **The owner is an ACCOUNT**, `a{marketing_intakes.id}`
  (an agent or a team), shared by everyone who works as it (the agent, a
  coordinator) and, for a team, by its members; or `u{users.id}`, an
  admin's own (an admin has no account; also an admin in a preview and on
  the admin side, so an admin previewing an agent never files into that
  agent's library, the 2026-10-18 rule). `lib_owners($ctx)` is what a
  person reads (their own first, then each team's); `lib_owner($ctx)` is
  where an upload goes (their own, or `lib_to=` one of theirs);
  `lib_find()` looks a thing up by its id across them. An admin opens an
  account's library with `?lib=a{id}` (`lib_asked()`, admins only).
- Ids are 16 hex characters and unchanged, so `upload:{id}` in a saved
  design still finds its photo. Each thing has `{id}.json`: name, by, at.
- **Every upload in every template is a library upload**, and since
  2026-12-23 the library has its own tab in every chooser, Content Library,
  the fourth (until then the Upload Your Own tab was the library):
  `social_store_upload()`, `social_uploads()`, `social_upload_file()`
  (inc/social.php) all read and write it, so every template shows the whole
  library (up to `LIB_PHOTOS_MAX` tiles). A new template with an upload uses those
  functions and nothing of its own.
- **Logos**: `ownlogos($ctx)` (inc/own_logo.php). Wherever a template has
  Add a logo, every logo in the library is a choice (radios `{prefix}_id`,
  kept in a saved design); Add another adds to the library.
- **Video**: the Video tool's clips (inc/video.php `video_clip*()`), kept
  until removed (they were deleted after 30 days before), `LIB_VIDEO_QUOTA`
  (5 GB) per library.
- **The page**: `portal/library.php` (Tools > Content Library; coordinators
  too) and, for admins, `library.php` (Admin Home > Content Library: her
  own, or an agent's or team's from the Library picker). One body,
  `inc/library_body.php`: Photos / Logos / Video tabs, Add, a name (click
  it), Move to (between a person's own and a team's), Remove. Remove first
  asks `portal/library_do.php` how many saved designs and videos use the
  thing (`lib_used()`) and says so before removing. Video goes up and plays
  through `portal/library_video.php`.
  A photo or logo clicked opens large over the page (`#lbBox` in the body,
  `.lb-box` in social.css; Nikki, 2026-12-22: "a lightbox ... rather than a
  new tab"), with arrows and the arrow keys through the ones on the tab.
- **MH Send** (Client Emails and Blog, one editor; not B2Bs):
  `api/library.php` (Bearer SEND_ROSTER_TOKEN; `?key=` the person's web
  address, and for a Send admin `&admin=` their email, read first): the
  list, a photo at 400 / 2000 / print, a logo, and `add=photo`. MH Send's
  inc/library.php lists the photos on the editor's Content Library tab, copies the
  one chosen into its own image store and sends each photo uploaded there
  to the library. MH Send keeps no library of its own. **A change to this
  feed is made in both projects.**
- `cron/library_migrate.php` (run once at the deploy; dry run unless
  `--apply`; safe to run again) hard-links what people had (uploads, the
  one logo, clips) into the library. The old folders are left as they were
  and are read by nothing.
- Not done: the stopgap team logos of Presented by (video/team-logos/) are
  still their own store; a blog cannot show a library video (its Video
  block takes YouTube and Vimeo links); no download buttons on the page.


## Approvals (2026-11-29)

Nikki: creative (a GIF ad, a print PDF, a brochure, anything) uploaded for an
agent, sent for approval by email, answered Approved or Not Approved with
notes on the agent's portal, and the answer emailed back.

- **Tables** `approvals`, `approval_files`, `approval_events`
  (sql/approvals_v1.sql). Rules and both emails: `inc/approvals.php`. Admin
  side: `approvals.php` (a card on Admin Home with what is waiting and what
  came back, and an Approvals link in the agent page's tab bar: a `.tab-link`,
  not a `.tab-btn`, so the tab script leaves it alone). Agent side:
  `portal/approvals.php`. Files are in CREATIVES_DIR, served by
  `creative.php?approval_file=` and `portal/asset.php?approval_file=`.
- **An item is for one account.** On a team the sender TICKS which members
  get the email (Nikki: "let me tick who gets the email"; none are ticked to
  begin with); every member sees it on their portal.
- **Everyone it was sent to signs off** (Nikki, 2026-11-29: "I need everyone
  to sign off and the comments all to be logged"). Each ticked person answers
  once per sending with their own notes: an `approval_events` row each, read
  by `ap_signoffs()` (an answer belongs to the person whose sign-in gave it,
  `users.intake_id`; no new table). The item is Approved only when all have
  approved; one Not Approved makes it Changes requested at once, and the
  others can still add their answer until the next version is started. A
  member who was not ticked sees the item and the answers, with no buttons.
  `ap_decide()` locks the item's row, so nobody answers twice. The sender is
  emailed every answer, with where everyone stands; Send again goes only to
  those who have not answered; a take back and resend asks everyone afresh.
  The item's own `decided_*` columns hold the Not Approved, or the names of
  all who approved (the lists read them).
- **The Files field adds** (Nikki, 2026-11-29): each pick is added to the
  files already chosen, listed with Remove, and the button reads "Add more
  files" (a script at the foot of approvals.php keeps them in the one
  `files[]` field; a plain file field replaces its selection on every pick).
- **Record an answer** (Nikki, 2026-11-29: agents "will email or call me to
  discuss and then give me a verbal approval"; then "so I can override a
  previous not approved and so that I can mark something not approved"): on
  approvals.php every person has Notes with Mark approved and Mark not
  approved (`ap_record()`), open for someone still waiting and under "Change
  this answer" for someone who has answered. A recorded answer is that
  person's answer from then on, in place of anything said before (the LAST
  recorded one stands; earlier answers stay in the History), kept with
  `approval_events.for_intake_id` (sql/approvals_v2.sql, run 2026-11-29) and
  "Recorded by {admin}", which both sides show. It may reopen an Approved
  item; it is closed once a new version is started. No email is sent for
  it. Hidden without the column (`ap_can_record()`).
- **The email comes from the sender, by name, with their own phone and
  address** (Nikki: "this needs to come directly from me so that the agents
  don't feel like they're being automated"). The one exception to "agent copy
  says the marketing team". The sender is whoever is signed in; the phone is
  the mobile on their own roster row, matched by sign-in address
  (`ap_sender()`). The email and the page both say to call or email them any
  time. The answer is emailed to whoever sent it, from portal@monthaus.com
  with Reply-To the agent.
- **An attached animated GIF gets "For best viewing, open in browser >"**
  after the attached text (`ap_is_animated_gif()`, Nikki 2026-11-29: an
  email program often shows it standing still). One such file: the link is
  the file on the portal (portal/asset.php?approval_file=); several: the
  Approvals page. The admin's email preview points it at creative.php.
- **Files are attached when together they are 7 MB or less**
  (`AP_ATTACH_MAX_BYTES`), else the email has the link only. The picture in
  the email is the thumbnail embedded in the message (the portal's copy needs
  a sign-in).
- **Versions.** A Not Approved is followed by "Upload a new version" on the
  SAME item: the files are carried over as new rows naming the same stored
  files (a stored file is removed only when no row names it), she swaps in
  the new ones and sends. Earlier versions and both sides' notes stay under
  the item. Not Approved needs notes; Approved does not.
- **An agent never sees a draft** (`ap_visible_round()`): not the item, not
  its files. While a new version is being prepared they see the last one
  sent. The sender's "See their page" is the portal with `?preview=`, which
  shows the draft marked as one, with the buttons off; "See the email" and
  "Email me a test" show the email before it goes.
- **Approvals is in every agent's My Marketing menu**, sent anything or not
  (Nikki, 2026-12-20: a spot to go and see if anything is waiting; the page
  says so when nothing is); Home leads with a row per item waiting for an
  answer.
- **The item's name is a label, not a headline** (Nikki: "it doesn't need to
  be that huge title size"): `.pt-ap-title` on its page, small on the Home
  row and the list cards, 17px in both emails.
- Deployed 2026-11-29 with the tables run. Nothing shows on an agent's portal
  until something is sent to them.
- No reminders are sent by themselves: "Send again" on a waiting item.
- Tests: the APPROVALS block of tests/render_portal.php (who sees what, who
  can answer, the files). Five older assertions in that file were already
  failing before this (home, the menu, Brand Tools, yard signs, profile).

## What's New (2026-11-14)

Nikki: "B2B has a What's New notification system. I'd like to create
something similar for the Client Emails and for the Marketing Portal as a
whole", typed in "an area in my Admin portal", with the portal one pulling
"from the B2B and Client Email notifications so I don't have to type them
twice".

- **One list, kept here.** `inc/whats_new.php`, store
  CREATIVES_DIR/whats_new/whats_new.json (the Link in Bio pattern: no table,
  changed under a lock; `{ next_id, items }`). Each notice has an AREA:
  `portal` (every agent, in the portal), `b2b` (Aspen and Vail agents: MH
  Send's B2B pages and their portal), `emails` (agents with Client Emails:
  Client Emails in MH Send and their portal).
- **Ids only go up and are never reused**: a person's "seen" marker is the
  highest id they have seen. They continue from MH Send's old table (1 and
  14074 are the seed, `wn_seed()`; the first id made here is 14075).
- **The editor** is `whats_new.php` (super admin only), reached from the
  bell beside the gear in the admin header (`inc/_nav.php`): post, change
  (never re-announces), hide, delete.
- **The agent portal** (`portal_header()`): the bell in the bar on every
  page, and EVERY notice the person has not seen in one banner at the top
  of the page, newest first, one close for all (since 2026-11-15; at most
  `WN_BANNER_MAX`, the rest named as "N more under the bell"). It shows its own notices plus the B2B and Client Emails ones
  the agent's MENU gives them: `portal_send_access()` is the one test for
  the MH Send menu and for `wn_portal_areas()`, so Client Emails notices
  reach the portal when `MH_SEND_CLIENT_EMAILS` goes on. Those carry a tag
  and an "Open B2Bs / Open Client Emails" link.
- **Seen** = `users.last_seen_announcement_id` (on the table since the hub;
  nothing else uses it). `portal/whats_new_seen.php` records it when the
  bell's list is opened or the banner is SHOWN (on screen in a tab being
  looked at; since 2026-11-29 the banner shows on one page only, closed or
  not). Notices that existed before
  the portal had its bell never show as new there (`WN_PORTAL_BASELINE`). In
  an admin's preview the marker read is the agent's and nothing is recorded.
  The state is worked out in `portal_context()` (`$ctx['whats_new']`), while
  the connection is open.
- **To MH Send:** `api/whats_new.php` (Bearer `SEND_ROSTER_TOKEN`), the b2b
  and emails notices that are showing. Send caches it five minutes, so a
  change is on the portal at once and on MH Send within about five minutes.
- Never delete CREATIVES_DIR/whats_new/ in a deploy or cleanup.

## Upcoming projects (not started)

- **Retire the frozen Spark-era roster views.** `office_roster` / `mh_brokers`
  stopped updating 2026-10-01 (Spark syncs retired). Still reading them:
  `agents.php`'s first UNION arm and Onboard action, `roster.php` (whole page,
  incl. an UPDATE), and `sync_anyprop_roster.php` (read-only, to link a new
  agent to an old row). Plan: roster rows from `marketing_intakes` only, then
  drop `roster.php` and the tables (the dead crons went 2026-10-19). `intake.php` no longer
  writes office_roster or calls Spark (2026-10-01).

- **Agent portal**: `docs/AGENT_PORTAL_PLAN.md` (revised 2026-10-01 with Nikki's
  decisions: dummy-proof cards, creative shown on the portal, spend without
  invoiced/paid, a marketing menu, Weber Boxer Group as one account).
- **Client Hot Sheets (Phase 2, proposed 2026-10-07):** an agent sends a
  client only the listings matching filters that work like the website
  search, with an unsubscribe link. The site runs it (matcher, sender,
  unsubscribe, API); this portal is the agent's form. Plan:
  site.monthaus.com/docs/HANDOFF-client-hot-sheets.md. Supersedes the
  "Custom Hot Sheets" note below.
- **Custom Hot Sheets with filters**: agents' own Hot Sheets searching ALL
  listings, not just Mont Haus's. Deliberately separate from the portal and
  big: needs a market-wide listings source, saved searches, and each board's
  rules on emailing other brokers' listings. See the end of the portal plan.
- Leadership page + staff: `docs/HANDOFF-leadership-and-staff.md`.

## Marketing tool structure

- `agents.php` — agent roster. `office_roster` UNION ALL intake-only agents so newly
  added agents appear before they exist in the roster.
- `agent.php` — the primary editing surface. All adding/editing happens here and in its
  tabs: Overview | Tasks | Collateral | Advertising | Assets & Docs | Notes.
- `intake.php` — legacy form, largely superseded by `agent.php`.
- `order_split.php` — one vendor invoice, several agents. Writes the landed cost into
  each agent's collateral order. See "Splitting one invoice across several agents".
- `_onboarding.php` — seeds the onboarding checklist task tree for a new agent. Safe to
  call repeatedly; skips if tasks already exist.
- `office_roster` is the master agent table; `marketing_intakes.roster_id` links to it.
  Saving an intake does find-or-create against `office_roster` by name.


### Limited rollout: ACCESS_ALLOWLIST

`inc/config.php` defines `ACCESS_ALLOWLIST`, a comma-separated list of emails.
`require_login()` enforces it via `require_allowlisted()`, so it covers every
protected page and both sign-in paths. Someone outside the list authenticates
successfully and then gets a 403 explaining the tool is not open yet.

It is deliberately **independent of `users.role`**. Promoting someone to admin
does not grant access while the list is set — both have to agree. That is the
point: a role change can't silently widen access during the build.

**To open the site up:** set it to an empty string, or delete the line. Empty
or undefined disables the restriction and access falls back to role checks
alone.

Currently: nikki.boxer, jonathan.boxer, jm.drai, mary.lappe, and the portal
pilot (2026-10-06): scott.weber, sara.perkowski, bryan.cournoyer, jackson.horn.

### Offboarding

Deactivate, do not delete. `UPDATE users SET is_active = 0, password = NULL,
entra_object_id = NULL, role = 'agent'` — see
`sql/offboard_bonnie_scott.sql` for the full form and why.

`is_active` is checked by both `login.php` and `oauth_callback.php` before any
session is created, so clearing it blocks every route in. Keeping the row
preserves `last_login`, which is the record of who had access and when.

No table has a foreign key to `users`, but `marketing_intakes.created_by` and
`marketing_notes.created_by` are soft references — check them before any hard
delete.

And the database is not the real revocation: **disable the person in Entra.**
While their Microsoft account is live they can still authenticate; this app
only stops them at the door afterwards.

### require_role() returns 403 — it must never redirect

`require_role()` in `inc/auth.php` fails with `http_response_code(403)` and a
short page. It does **not** redirect, and nothing that guards a page should.

The hub's version sent the browser to `/index.php`, which was safe there
because `/index.php` was the hub's landing page. Here the marketing app *is*
the docroot and `index.php` line 11 calls `require_role('admin')` — so the
redirect pointed straight back at the check that had just failed. Infinite
loop, no error in any log, just `ERR_TOO_MANY_REDIRECTS` in the browser and a
column of 302s in `marketing_access.log`.

It only fires for a user below `admin`, which is why it survived every test
until a real sign-in with an empty `role` column hit it.

Two things follow:

- An unrecognised or empty `users.role` gives `$user_level = -1`, below every
  threshold. A blank role locks that user out of every page. Check the column
  before debugging anything else when a user reports being unable to get in.
- The 403 page prints the signed-in email and the role it saw. That is
  deliberate — it makes this class of problem diagnose itself instead of
  looking like a session bug.

### Session guards: always empty(), never isset()

`require_login()` in `inc/auth.php` tests `empty($_SESSION['user_id'])`.
Anything else that asks "is this user signed in?" must test the same way.

An `isset()` check somewhere else produced an infinite redirect on the first
real deployment: `login.php` said "signed in, go to /index.php" while
`index.php` said "not signed in, go to /login.php", because a falsy `user_id`
satisfies `isset()` but not `!empty()`. The browser shows only
ERR_TOO_MANY_REDIRECTS; curl, carrying no cookie, follows the chain once and
looks perfectly healthy — so reproduce this class of bug **with a session**,
not with curl.

Current guards, all consistent:

```
inc/auth.php:33     if (empty($_SESSION['user_id']))
login.php:21        if (!empty($_SESSION['user_id']))
oauth_start.php:22  if (!empty($_SESSION['user_id']))
```

## Directory layout

The docroot holds **only pages** — files that correspond to a URL. Everything
else lives in a subdirectory that both `.htaccess` and the vhost deny:

```
inc/     include-only PHP. db.php and sso_config.php live here, holding the
         database password and the Entra client secret.
sql/     migrations       tests/   the sign-in test suite
cron/    CLI-only         vendor/  PHPMailer
deploy/  vhost + samples  docs/    markdown
import/  bulk-profile inputs (bios, headshots, profiles.csv)
```

Two consequences worth remembering:

- Pages include with `__DIR__ . '/inc/x.php'`; files inside `inc/` include
  their siblings bare, as `__DIR__ . '/x.php'`.
- `RECEIPTS_DIR` in `inc/config.php` is `__DIR__ . '/../../receipts/'` —
  **two** levels up, because config.php sits one deeper than the docroot.
  One level would put receipt uploads inside the web root.

If you add a new include-only file, put it in `inc/`. If you add a page, it
goes at the docroot and is reachable — check whether it should be.

## Specialties on the agent profile (2026-12-12)

The website has three property collections (monthaus.com/commercial,
/equestrian, /ranch), each with a go-to agent shown as its specialist. An
admin ticks them on the agent profile: the Specialties card in agent.php
(`update_specialties`), stored in `marketing_intakes.specialties` as a JSON
list of keys (sql/agent_specialties.sql). **Admin only: agents cannot choose
their own (Nikki, 2026-12-12), so nothing about it goes on the agent
portal.** `api/roster.php` sends each agent's list as `specialties` (the key
is absent before the migration, which the site reads as "keep ours"). The
keys are `MK_SPECIALTIES` in inc/specialties.php and must match the site's
`MH_COLLECTIONS` (site webroot/_collections.php): a collection is added in
both.

## Follow Up Boss on the agent profile (2026-10-06)

**2026-10-16 (Nikki): the card shows only the standing pill (Active / Invited
/ Not a FUB user / Unknown), the "In the FUB lead rotation" box and the
service-area boxes.** The explanations (which email FUB was matched on, when
the website last checked, what opting in does, how the town list works) are
gone from the page; this section is where that knowledge lives now.

The public site is the only system that talks to Follow Up Boss (its key,
its sync, its lead push). This portal holds no FUB key and no FUB ids. The
"Follow Up Boss" card on the Profile tab (agent.php, action `update_fub`) has:

- **In the FUB lead rotation** (`marketing_intakes.in_fub`), moved out of the
  Website form. Opted out = inquiries on their listings reach them by email
  and FUB never sees them.
- **FUB account**, read-only, from the site's `api/fub_users.php` through
  `inc/fub.php` (live, 6 s; falls back to `/var/log/mh-marketing/fub_users.json`,
  which cron/sync_anyprop_roster.php refreshes hourly, since Apache cannot
  write that folder): Active / Invited (not accepted) / Not a FUB user, with
  the email the site matched and when it last checked. The site matches FUB
  users to agents by the profile email, then the MLS email; an agent is only
  usable for leads when ticked AND Active. FUB bills per user, so only agents
  who work website leads are added there (Nikki).
- **Service areas** (`marketing_intakes.fub_areas`, JSON list of town keys,
  sql/agent_fub_areas.sql). **Since 2026-10-28 its own card on the Profile
  tab (action `update_areas`), above Follow Up Boss, and a "Towns you serve"
  grid under Service areas on the agent portal profile (portal/profile.php,
  action `towns`); since 2026-12-07 the areas fill whole rows of four, the two shortest
  neighbors sharing a cell (Lake County under Gunnison Valley): Nikki, after finding only the 9 FUB-ticked agents showed
  under "Agents Who Know" on the website's community pages. The ticks are
  the ONE record of where an agent works: the website lists every agent who
  ticked a town on that town's page (an area page, anyone who ticked one of
  its towns), and routing reads the same ticks for agents in the rotation.
  The 15 agents with no ticks were seeded from their free-text Service area
  (sql/agent_fub_areas_seed_20261028.sql, a whole area for "Aspen and the
  Roaring Fork Valley", one town for "Colorado Springs" or "Denver Metro",
  the board's towns for a blank text); Nikki adjusts individuals.**
  Before that: the website's Communities list, which the site
  publishes as `areas` in the same api/boards.php this portal already caches
  (inc/boards.php: `mk_areas()`, `mk_area_keys()`; MK_AREAS_FALLBACK only
  until the first fetch). An area header ticks all its towns. The roster feed
  (api/roster.php) sends `fub_areas` once the column exists; the site gives a
  lead on another brokerage's listing to an opted-in, Active agent who ticked
  its town, and a town the list does not name to agents with the whole area
  ticked. The free-text Service area field stays for the public regional
  pages and office address; it no longer routes leads. Edit the town list on
  the site (its `_communities.php`), never here.

### Add to placement, tagged links and ad clicks (2026-11-29)

Nikki: "I'd love to see how these ads are really performing", then: make the
ad, pick the agent and "Add to existing" or "Add to new" placement, and have
the Advertising editor open with the ad and its link in place.

- **Add to placement** (the block under the downloads on template_ad.php,
  `inc/ads_body.php`; endpoint `ad_place.php`, super admin): Agent (follows
  the ad's Broker until she picks; the team accounts lead the list,
  `ads_place_teams()`, since a team has placements of its own), Placement (that agent's digital
  placements, or New placement with Outlet and Name), then Add all sizes or
  Add this size. The server makes each GIF as a download does, stores it as
  a creative on the placement (`mk_store_creative_from_path()`, so the
  agent's portal shows it), labels it with its size, writes its tagged link
  and mirrors it to a shared placement's other copies. The page opens the
  placement in a new tab (`agent.php?…&edit_camp=N#camp-N`), opened on the
  click and pointed there when the work is done: a tab opened later is
  blocked. The boxes carry NO name attribute, so a saved ad does not keep
  them and the downloads do not post them.
- **A new placement is saved with outlet and name only**: Planned, no
  dates, no budget, so nothing reaches Financials until she types the buy.
  It shows on the agent's portal from that moment, as a Duplicate does.
- **The link** (`inc/ad_clicks.php`, `mk_ad_tagged_url()`): the listing's
  page on monthaus.com (`hs_listing_state.url`) with her tags as they
  already ran in the papers: `utm_source` = the outlet (`mk_ad_source()`:
  vaildaily, adn), `utm_medium` = web, `utm_campaign` = the size,
  `utm_content` = the address (`mk_ad_content()`), plus `mh_ad` = the
  creative's own id (written after the row exists). Target URL stays where
  it always was, on the creative; she can still paste or build one by hand.
- **The placement's UTM boxes are the tags on its ads** (Nikki, same day:
  "The UTMs didn't save my Leaderboard which I had put instead of
  728x90"; until then the boxes in the placement's Edit form were stored
  and used by nothing). On every save of a placement (agent.php,
  `update_campaign`) a box with something in it is written onto every link
  the tool made there (`mk_ad_link_is_ours()`: it has `mh_ad`;
  `mk_ad_retag()`), mirrored to a shared placement's copies, and
  ad_place.php puts a filled box on an ad added later. An EMPTY box leaves
  that tag as each ad has it (its size, its address). A link she pasted or
  tagged by hand is never rewritten. A link with `mh_ad` also counts the
  clicks that came in with that id, so a retagged ad keeps its counts.
- **The counts.** The website records every tagged landing and ties a lead
  to its click (site `webroot/_ads.php`); `mk_ad_clicks()` reads the site's
  `api/ad_clicks.php` (Bearer AGENT_SYNC_TOKEN, beside boards.php), one row
  per link per day, cached fifteen minutes in CREATIVES_DIR/ads/ad_clicks.json
  (a page writes it; Apache cannot write /var/log/mh-marketing). agent.php
  shows "N clicks · M leads" on a placement's Target URL, on each creative
  that has a link of its own, and beside the Creatives heading (every link
  on the placement, each once). **A link is matched by its four tags**
  (since 2026-12-04; letter case aside), and one that has `mh_ad` also by
  that id; a click is counted once however many of the links it fits.
  **Counted inside the placement's run**
  (start to end date; no dates = everything): RoS August and RoS September
  share a link and each shows its own month. Nothing is shown for a link
  with no tags, or while the site's table does not exist (`ready` false).
- A change to the tags or to the feed's shape is made on the site too.
- Tests: `ad_place.php` was run on the server inside a transaction that was
  rolled back (the method in "Testing marketing admin pages from the CLI");
  the helpers have no suite of their own yet.

## Colours: the website's scheme (2026-10-28)

The portal, the admin side and the template renderers follow the website's
scheme **Slate, deeper buttons** (site repo, branch design/colors,
webroot/_palettes.php key `slate-deep`; Nikki chose it over Black and White +
Ink Wash blue on 2026-10-28). The warm paper and gold are gone everywhere
except the Hot Sheet and alert emails (inc/hs_template.php, inc/hs_helpers.php,
inc/roster_alerts.php), which were left for a separate pass. The tones:

- Page #F6F7F9, panels #FFFFFF, second panel #ECEFF3, hairlines #DFE3E8,
  second rule #C9D0D9; text #1F242C, labels #434B57, captions #5C6574,
  secondary #6B7A8F, placeholders #9AA2AD, muted captions #848D99.
- Accent #55637A (eyebrows, rules, the admin's old Able Pro blue #0184BB),
  hover #3F4B5E, links #4A5569, buttons and badges #4A5566 (hover #353E4B).
- Dark bars (portal header, admin header, dark template ground) #2B3038,
  with #4A5160 lines, #3B414C rules, #C2C8D1 text and #AEBBCC for the
  accent on them (nav underline, hover); the template's dark ground is
  #1F242C and its accent on a photo #D6DEE8 (the scheme's hero-accent).
- Tokens: portal.css `:root` (--ink is the dark bar, --slate the accent,
  --slate-deep links and small headings (named --gold and --gold-deep
  until 2026-12-21; market.css `--mr-slate` likewise), --btn /
  --btn-hover, --on-dark, --panel, --line-2, --text-2), mh-theme.css `--mh-*` (--mh-slate is the
  button tone, --mh-slate-dk the link tone; --mh-gold and --mh-gold-dk
  until 2026-12-21), inc/admin_tool_shell.php mirrors portal.css's tokens for the admin
  template pages. The admin pages' inline styles were recoloured by one
  map (warm hexes, gold, #0184BB/#01679A/#1A5276, the teal #75BDB6 and
  rgba(117,189,182) of the nav); status greens, reds and ambers were left.
- Templates: social_render.php and market_card_render.php carry the two
  looks' palettes (`$c`): dark = white type, #D6DEE8 accent, #4A5566 badge
  with white text, #1F242C ground and fades in rgba(31,36,44) /
  rgba(20,24,30); light = #F6F7F9 ground, #1F242C type, #55637A accent,
  the black logo and M mark (MH_vert-stack_brown.svg and M-mark_brown.svg
  are no longer used). The flyer's banner palette keeps its keys: `bronze`
  is now the slate #55637A and `gold` the deeper #4A5566, named Slate and
  Slate, deep by `flyer_banner_color_label()`.
- Checked by rendering the post and story in both looks, the snapshot card
  in both, and the portal home, Instagram page, admin roster and admin
  Templates page under a simulated admin session.
