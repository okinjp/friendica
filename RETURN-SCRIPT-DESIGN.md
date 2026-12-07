# Design: a switch script for RETURN-TO-UPSTREAM

Status: design only (2026-11-29). No implementation yet.
Decision points in §9 were settled the same day (see there):
the recommendations were adopted as-is.
Subject: `RETURN-TO-UPSTREAM.md` describes switching a node
between this fork and upstream as "the code can simply be
replaced". That is true about the data, but the operation has
enough sharp edges — site-owned files inside the code tree, the
addon hook state (addons repo issue #1), caches, and build
detection — that a script should carry the procedure. This
document designs that script.

## 1. What the script does

One script, both directions:

```
switch-build.sh --site /path/to/site --to upstream|fork \
                --source /path/to/target-tree-or-tarball \
                [--dry-run] [--yes] [--php /path/to/php]
```

Shared skeleton (about 80% of the work is direction-neutral):

1. Preflight and build detection
2. Snapshot of the pre-switch state
3. Maintenance mode on
4. Companion addons disabled (fork → upstream) 
5. Code replacement with a preserve list
6. Database structure update + postupdate
7. Cache clear
8. Companion addon restore + hook verification (upstream → fork)
9. Verification suite
10. Maintenance mode off, summary; rollback on failure

## 1.5 Scope of the supported switch-back

To be finalised when the next upstream version becomes stable
(maintainer's note, 2026-11-29). The fork's base moves from
2026.08-rc to that stable, and the supported switch-back range
— which base versions the procedure and this script cover —
is fixed at that point, against the stable base. Until then the
design assumes the same-base rule of §2 and nothing wider.

## 2. Preflight and build detection

The script must know what is running before it touches anything.

- Fork markers in the current tree: the presence of
  `src/Module/Api/Mastodon/Statuses/EmojiReactionedBy.php`
  (fork-only file) and `DB_UPDATE_VERSION` in
  `static/dbstructure.config.php`.
- Base-version match is the supported condition in
  RETURN-TO-UPSTREAM, so the script enforces it: the `VERSION`
  file and the upstream base of the target tree must match the
  current tree's base. A mismatch aborts before any change;
  cross-version switches stay a manual, upstream-documented
  upgrade.
- Refuse to run when the site is already on the target build.
- `--dry-run` stops after preflight and prints the full plan,
  including the preserve list and the expected dbstructure
  outcome.

## 3. The preserve list (the main footgun)

"Simply replace the code" is only simple if site-owned paths
inside the tree survive. The script replaces the tree from the
target source while always preserving:

- `config/local.config.php` and any other `config/*.config.php`
  the site added (database credentials, storage backend)
- `config/addon.config.php` if present
- `.htaccess` and web-server files the site added at the root
- Local storage, when the filesystem backend is used
  (the configured storage path, read from the site config)
- `cache/`, logs, and other runtime directories are *not*
  preserved as content — they are recreated — but their
  existence and writability are re-checked after the swap

The exact list is printed in dry-run and in the run log, so an
operator can spot a site-specific path the defaults missed
before confirming.

## 4. State snapshot (drives verification and rollback)

Before changing anything, the script records a small state file
next to the backup:

- Current build (fork/upstream), base version, DB_UPDATE_VERSION
  in code and the stored database version
- For each companion addon (custom_emojis, moderation_suite,
  and the ien-private predecessor name where present): enabled
  or not, registered hook count from the `hook` table
- Row counts of the companion addons' own tables
- A full code backup (tarball of the tree) and a database dump

Rollback is the same script with `--rollback <state file>`:
restore the code backup with the same preserve list, restore
addon enabled states, clear caches, run the verification suite
in "back to start" mode. A database restore is *not* part of a
normal rollback — neither direction migrates data (see §6) —
and the script says so explicitly instead of implying one
happened.

## 5. Companion addons

Fork → upstream:

- Disable each companion addon through the console before the
  code swap, and leave its files in place. Disabled + present is
  reversible by re-enabling; deleting directories is not part of
  a switch. (Decision point A: confirm this default.)
- The addons' tables stay in the database untouched; the
  verification suite compares their row counts with the
  snapshot to prove it.

Upstream → fork (the known-issues #1 case):

- After the swap and the database update, do not just toggle
  blindly. First *count* the addon's registered hooks in the
  `hook` table and compare with the number of `Hook::register`
  calls in the addon source. Only when hooks are missing does
  the script disable + re-enable the addon, then count again.
  Still missing after one toggle = hard failure in the summary,
  with the counts shown. This turns a silent failure mode
  ("enabled but three of four hooks missing, emojis silently
  absent from the API") into a checked one.

## 6. Database expectations

- Same base version both ways: `dbstructure update` is expected
  to be a no-op or near no-op, and the script runs `dryrun`
  first and shows the operator any proposed statement before
  applying it.
- Forward-looking caveat (applies once the notification work —
  production core v2.19 — is ported to this fork): the fork then
  carries one additive column, `subscription.emoji_reaction`,
  and DB_UPDATE_VERSION one step above upstream. Returning to
  upstream leaves the column in place, unused; upstream's stored
  version being *ahead* of its code is accepted silently. Two
  consequences for the script:
  - It must treat "stored db version > target code version" as
    a known, reported state, not an error.
  - It must check the upstream `dryrun` output: if upstream ever
    proposes *dropping* the column, that is functionally safe
    (the push-alert flag disappears with the fork) but must be a
    conscious operator decision, so the script stops and asks
    instead of applying silently.
  - RETURN-TO-UPSTREAM.md's line "No fork change alters the
    database structure (DB_UPDATE_VERSION is unchanged)" stops
    being accurate at that port and needs rewording then.

## 7. Verification suite (scripted, both directions)

All checks are read-only API/console probes; the suite prints
pass/fail per item and the script exits non-zero on any failure
while maintenance mode is still on.

Common:
- Site answers HTTP 200; `dbstructure dryrun` shows no pending
  changes beyond any operator-approved exception from §6
- Companion addon tables' row counts match the snapshot

Fork → upstream:
- nodeinfo `features` no longer contains `emoji_reaction`;
  `/api/v1/instance` has no `emoji_reaction` in
  `fedibird_capabilities` and no `configuration.emoji_reactions`
- `GET /api/v1/statuses/{id}/emoji_reactioned_by` for a status
  known to carry reactions answers 404 again (route gone)
- A stored EMOJIREACT notification converts to `favourite`
  again (server-side factory probe, as used during development)

Upstream → fork:
- nodeinfo/instance advertise `emoji_reaction` as before
- The reactioned-by route answers JSON
- Hook counts verified per §5
- A registry emoji appears in `/api/v1/custom_emojis`

## 8. Operational fit

- The script runs on the server, in bash, with the PHP binary
  configurable (`--php`, since shared hosts expose versioned
  binaries such as `php85cli`). No systemd or root assumptions;
  the worker-restart step is optional and skipped where workers
  run from cron.
- Every run writes a timestamped log. On ien the run is wrapped
  in the usual recorded-session procedure and the log is stored
  with the other command logs.
- Steps check current state before acting, so re-running after
  a partial failure resumes instead of compounding.

## 9. Decision points for the maintainer

Settled on 2026-11-29 — the recommendations were adopted:

- A. Companion addons on return: **disable + keep files**
  (not directory removal).
- B. **One script with `--to`**, not two one-direction scripts
  — the skeleton is shared and a single rollback path is
  easier to keep honest.
- C. It ships in a **`scripts-ien/` directory in this
  repository**, next to RETURN-TO-UPSTREAM.md's audience. The
  hook verification reads whichever addons are installed, so it
  does not need to live in the addons repository.
- D. A full rehearsal against a cloned database is **deferred**
  — not part of the first implementation.
