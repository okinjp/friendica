# Fork changelog

This file lists only the changes made in this fork
(okinjp/friendica, an unofficial fork of Friendica maintained for
the ien instance). Upstream changes are listed in `CHANGELOG`.
Entries follow the upstream format and are grouped by the upstream
version they are based on.

Version 2026.08-rc (based on upstream 2026.08-rc, 371ac31)

  Emoji reactions
    Added emoji reactions across federation: Unicode and custom
      emoji reactions are received, stored and delivered
      (ActivityPub EmojiReact) instead of degrading to plain
      likes [okinjp]
    Added ride-along (ainori) reactions: a local user can react
      with a remote server's custom emoji, which is delivered to
      the emoji's home server in the form it accepts [okinjp]
    Added Mastodon API endpoints for emoji reactions and
      unreactions, Pleroma/Akkoma style reaction endpoints, and
      Fedibird style routes, capabilities and status aggregates,
      so clients such as kmyblue can show and send reactions
      [okinjp]
    Added broadcasting of emoji reactions to the post author's
      followers for public and unlisted posts, with the admin
      toggle `emoji_reaction_broadcast` (default on) [okinjp]
    Fixed custom emoji reactions not registering on
      Fedibird-family servers because the delivered Emoji tag
      lacked the `id` field [okinjp]
    Declared emoji reaction support in the nodeinfo metadata
      features, so remote servers can detect it [okinjp]
    Aligned the instance and account API surface with the
      kmyblue branch: instance configuration.emoji_reactions,
      account server_features and
      other_settings.emoji_reaction_policy [okinjp]
    Added GET /api/v1/statuses/{id}/emoji_reactioned_by, listing
      who reacted with which emoji (Fedibird shape) [okinjp]
    Added emoji_reactions_count and per-emoji account_ids to
      the Mastodon API Status [okinjp]
    Added width and height to custom emoji reaction entries in
      the Mastodon API Status, and the kmyblue POST write forms
      for reacting and unreacting [okinjp]
    Added a status edit history endpoint,
      GET /api/v1/statuses/{id}/history [okinjp]
    Added emoji reaction notifications (type emoji_reaction,
      kmyblue shape) to the API, the web UI and mail, with a
      per-subscription push alert toggle; this adds the
      subscription.emoji_reaction column (DB version 1601)
      [okinjp]
    Added a reaction button slot to the post vote row: an addon
      can provide a React button that replaces the dislike
      button (the custom_emojis addon uses it for its palette)
      [okinjp]
    Clamped the advertised media size limits to the int32
      range so strict clients can parse the instance response
      [okinjp]

  Custom emojis
    Fixed colon-wrapped custom emoji shortcodes glued directly to
      other text (for example Japanese) not rendering in post
      bodies; classic emoticons keep the old boundary rule [okinjp]
    Filled the Mastodon API Account `emojis` field from custom
      emoji shortcodes used in display names, resolved from the
      local registry or the account's home instance [okinjp]
    Consolidated core access to the custom emoji registry (the
      custom_emojis addon) into a single helper,
      Friendica\Util\CustomEmojiRegistry; core treats a disabled
      or missing addon as an empty registry and never errors
      [okinjp]

  Documentation
    Pointed the installation and update documentation at this
      fork's core and addon repositories [okinjp]
