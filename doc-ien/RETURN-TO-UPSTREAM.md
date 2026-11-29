# Switching between this fork and upstream

This document describes what happens when a node switches
between this fork (okinjp/friendica) and the upstream Friendica
release it is based on. It is not a list of issues; it is the
record of a supported, verified operation.

## From this fork back to upstream

Switching a node from this fork back to the upstream release it
is based on is supported for that base version (verified live in
a test environment on 2026-11-28 with upstream 2026.08-rc):

- No fork change alters the database structure
  (DB_UPDATE_VERSION is unchanged) and no fork data needs
  migration, so the code can simply be replaced with the
  upstream release.
- Emoji reactions stored by the fork remain in the database as
  ordinary reaction items; stock Friendica shows them without
  the reaction UI, aggregated as favourites.
- The fork's nodeinfo no longer advertises emoji reaction
  support, and behaviour returns fully to stock.
- Tables created by the fork's companion addons (custom_emojis,
  moderation_suite) remain in the database but are unused by
  stock Friendica and do not affect its operation.

## From upstream to this fork

- Replace the code with the fork build of the same base version
  and run the normal Friendica update; no extra migration step
  is needed.
- If the companion addons were used before, toggle each of them
  off and on once after the switch: an addon can show as enabled
  while some of its hooks are not registered (registry data is
  not affected). See the known issues index,
  `KNOWN_ISSUES-ien.md`.

## Deployment note: private addresses

Upstream 2026.08-rc refuses to fetch private IP addresses by
default (AddressPinningMiddleware). A node that federates with
instances on private addresses (for example a private test network) needs
`system.allowed_internal_hosts` set accordingly, or remote
follows and post resolution fail silently while delivery to
already-known contacts keeps working.
