# Known issues of this fork

This file is an index of the known limitations of the changes
made in this fork (okinjp/friendica). Each entry is only a title
and a link: the details live in the linked GitHub issue, whose
open/closed state shows whether the issue is still current.
Entries are removed from this file once their issue is closed
and a release notes the fix in `CHANGELOG-ien.md`.

Switching between this fork and upstream is not an issue; it is
documented in `RETURN-TO-UPSTREAM.md`.

## Emoji reactions

- [Mastodon API: Unicode emoji reaction counts can differ from the web UI](https://github.com/okinjp/friendica/issues/1)
- [Reactions: only single-codepoint Unicode emojis are supported](https://github.com/okinjp/friendica/issues/2)
- [Reactions: no pleroma:emoji_reaction notifications](https://github.com/okinjp/friendica/issues/3)

## Custom emojis

- [Display names: auxiliary text lines still show raw custom emoji shortcodes](https://github.com/okinjp/friendica/issues/4)
- custom_emojis: hooks can be missing after switching from stock upstream to the fork (issue to be filed on okinjp/friendica-addons; the registry data itself is intact and toggling the addon off and on restores the hooks)

## Notes

- Core resolves display-name and registry custom emojis only
  when the companion `custom_emojis` addon (in the companion
  addons repository, okinjp/friendica-addons) is installed and
  enabled. Without the addon, core behaves exactly like stock
  Friendica.
