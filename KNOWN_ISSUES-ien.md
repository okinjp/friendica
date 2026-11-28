# Known issues of this fork

This file lists the known limitations of the changes made in this
fork (okinjp/friendica). It covers only the fork's own changes;
upstream Friendica issues are tracked upstream.

## Emoji reactions

- Unicode emoji reaction counts returned through the Mastodon API
  can differ from the counts shown in the web UI in some cases
  (observed in a federation test lab: the web UI counts were
  correct while the API aggregates were partly wrong). The cause
  has not been isolated yet.

- Only single-codepoint Unicode emojis are supported as reactions.
  Multi-codepoint sequences (ZWJ sequences, skin tone modifiers,
  flags and similar) are not accepted as a single reaction.

- Inbound reactions in the `pleroma:emoji_reaction` notification
  form are not turned into notifications.

## Custom emojis

- Core resolves display-name and registry custom emojis only when
  the companion `custom_emojis` addon (in the companion addons
  repository, okinjp/friendica-addons) is installed and enabled.
  Without the addon, core behaves exactly like stock Friendica.

- Auxiliary text lines that repeat a contact name (for example
  "in reply to :name:" lines, reply placeholders and page titles)
  still show custom emoji shortcodes in display names as raw text;
  only name links, headers and the Mastodon API output resolve
  them.

## Custom emojis addon: hook registration after a version switch

- After switching a node from stock upstream back to this fork,
  the custom_emojis addon can show as enabled while some of its
  hooks are not registered (observed in the federation lab: 3 of
  4 hooks missing, and registered emojis silently disappeared
  from the API output, 42 -> 35 visible, while the registry data
  itself was intact). Toggling the addon off and on again
  (disable -> enable) restores the hooks; a plain re-enable does
  not. If emojis seem missing after a version switch, toggle the
  addon once.

## Returning to upstream

- Switching a node from this fork back to the upstream release it
  is based on is supported for that base version: no fork change
  alters the database structure (DB_UPDATE_VERSION is unchanged),
  and no fork data needs migration. Emoji reactions stored by the
  fork remain in the database as ordinary reaction items; stock
  Friendica shows them without the reaction UI, and custom emoji
  reactions may appear as plain likes there.
